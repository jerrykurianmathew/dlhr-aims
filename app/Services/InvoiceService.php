<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Client;
use App\Models\GstRate;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Room;
use App\Support\IndianMoney;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
    ) {}

    /**
     * Generate the next unique invoice number in INV-YYMM-NNNN format.
     */
    public function generateNextInvoiceNumber(): string
    {
        $latestInvoice = Invoice::latest('id')->first();
        $nextId = $latestInvoice ? $latestInvoice->id + 1 : 1;

        do {
            $candidate = 'INV-' . date('ym') . '-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $exists = Invoice::where('invoice_number', $candidate)->exists();
            $nextId++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Create an invoice with line items, GST, optional advances, and optional initial/split payments.
     */
    public function createInvoice(array $data, bool $autoSyncZoho = true): Invoice
    {
        $invoice = DB::transaction(function () use ($data): Invoice {
            $appliedAdvanceIds = array_values(array_unique(array_map('intval', $data['applied_advance_ids'] ?? [])));

            if ($appliedAdvanceIds !== []) {
                $advances = Advance::whereIn('id', $appliedAdvanceIds)
                    ->where('is_consumed', false)
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
                    })
                    ->get();

                if ($advances->count() !== count($appliedAdvanceIds)) {
                    throw new InvalidArgumentException('One or more selected advances do not exist, have been cancelled, or have already been consumed.');
                }

                $advancePaid = (float) $advances->sum('amount');
            } else {
                $advancePaid = (float) ($data['advance_paid'] ?? 0);
            }

            $clientId = !empty($data['client_id']) ? (int) $data['client_id'] : null;
            $client = $clientId ? Client::find($clientId) : null;
            $isInterState = IndianMoney::isInterState($client?->gst_number);

            $invoice = Invoice::create([
                'invoice_number' => $data['invoice_number'] ?? $this->generateNextInvoiceNumber(),
                'invoice_date' => $data['invoice_date'],
                'check_in_date' => $data['check_in_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'client_id' => $clientId,
                'client_name' => $clientId ? null : ($data['client_name'] ?? null),
                'customer_notes' => $data['customer_notes'] ?? null,
                'source' => isset($data['source']) && trim((string) $data['source']) !== '' ? trim((string) $data['source']) : null,
                'advance_paid' => $advancePaid,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'split_payment_amount' => !empty($data['split_payment_amount']) ? (float) $data['split_payment_amount'] : null,
                'split_payment_method_id' => $data['split_payment_method_id'] ?? null,
                'adjustment' => (float) ($data['adjustment'] ?? 0),
            ]);

            $totalTaxable = 0.0;
            $totalGst = 0.0;
            $totalIgst = 0.0;

            foreach ($data['items'] as $itemData) {
                $room = Room::findOrFail($itemData['room_id']);
                $baseRate = array_key_exists('base_rate', $itemData) && $itemData['base_rate'] !== null && $itemData['base_rate'] !== ''
                    ? (float) $itemData['base_rate']
                    : (float) $room->base_rate;

                $nights = (int) $itemData['nights'];
                $baseAmount = $nights * $baseRate;
                $discountType = $itemData['discount_type'] ?? null;
                $discountValue = isset($itemData['discount_value']) ? (float) $itemData['discount_value'] : 0.0;
                $discountAmount = 0.0;

                if ($discountType && $discountValue > 0) {
                    $discountAmount = $discountType === 'percentage'
                        ? $baseAmount * ($discountValue / 100)
                        : $discountValue;
                }

                $taxableAmount = round(max(0.0, $baseAmount - $discountAmount), 2);
                $gstRate = GstRate::findOrFail($itemData['gst_rate_id']);
                $gstPercentage = (float) $gstRate->rate_percentage;

                if ($isInterState) {
                    $cgst = 0.0;
                    $sgst = 0.0;
                    $igst = round($taxableAmount * ($gstPercentage / 100), 2);
                    $gstAmount = $igst;
                } else {
                    $halfPercentage = $gstPercentage / 2;
                    // Round CGST and SGST per line identically to Zoho Books India tax_group rounding
                    $cgst = round($taxableAmount * ($halfPercentage / 100), 2);
                    $sgst = round($taxableAmount * ($halfPercentage / 100), 2);
                    $igst = 0.0;
                    $gstAmount = round($cgst + $sgst, 2);
                }
                $totalItemAmount = round($taxableAmount + $gstAmount, 2);

                $totalTaxable += $taxableAmount;
                $totalGst += $gstAmount;
                $totalIgst += $igst;

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'room_id' => $room->id,
                    'nights' => $nights,
                    'base_rate' => $baseRate,
                    'gst_rate_id' => $gstRate->id,
                    'discount_type' => $discountType ?: null,
                    'discount_value' => ($discountType && array_key_exists('discount_value', $itemData)) ? $itemData['discount_value'] : null,
                    'amount' => $taxableAmount,
                    'cgst' => $cgst,
                    'sgst' => $sgst,
                    'igst' => $igst,
                    'total' => $totalItemAmount,
                ]);
            }

            $adjustment = (float) ($data['adjustment'] ?? 0);
            $totalAmount = $totalTaxable + $totalGst + $adjustment;

            $paymentAmount = (float) ($data['payment_amount'] ?? 0);
            $splitPaymentAmount = (float) ($data['split_payment_amount'] ?? 0);
            $balanceDue = max(0.0, $totalAmount - $advancePaid - $paymentAmount - $splitPaymentAmount);

            $invoice->update([
                'taxable_amount' => $totalTaxable,
                'gst_amount' => $totalGst,
                'igst_amount' => $totalIgst,
                'total_amount' => $totalAmount,
                'balance_due' => $balanceDue,
                'payment_amount' => $paymentAmount,
                'payment_date' => ($paymentAmount > 0 || $splitPaymentAmount > 0)
                    ? (!empty($data['payment_date']) ? $data['payment_date'] : $data['invoice_date'])
                    : null,
            ]);

            if ($appliedAdvanceIds !== []) {
                Advance::whereIn('id', $appliedAdvanceIds)->update([
                    'is_consumed' => true,
                    'status' => 'consumed',
                    'invoice_id' => $invoice->id,
                ]);
            }

            return $invoice;
        });

        if ($autoSyncZoho) {
            $this->zohoBooksService->tryAutoSyncInvoice($invoice);
        }

        return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account']);
    }

    /**
     * Atomically create multiple invoices in a single transaction, then trigger Zoho auto-sync per invoice.
     *
     * @param  array<int, array<string, mixed>>  $invoicesData
     * @return array<int, Invoice>
     */
    public function createInvoicesBatch(array $invoicesData): array
    {
        $invoices = DB::transaction(function () use ($invoicesData): array {
            $created = [];
            foreach ($invoicesData as $invoiceData) {
                $created[] = $this->createInvoice($invoiceData, false);
            }

            return $created;
        });

        $synced = [];
        foreach ($invoices as $invoice) {
            $this->zohoBooksService->tryAutoSyncInvoice($invoice);
            $synced[] = $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account']);
        }

        return $synced;
    }

    /**
     * Record a subsequent payment against an existing invoice and reduce its balance_due.
     */
    public function addPayment(Invoice $invoice, array $data): InvoicePayment
    {
        $payment = DB::transaction(function () use ($invoice, $data): InvoicePayment {
            $payment = $invoice->payments()->create([
                'amount' => (float) $data['amount'],
                'payment_date' => $data['payment_date'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->update([
                'balance_due' => max(0.0, (float) $invoice->balance_due - (float) $payment->amount),
            ]);

            return $payment;
        });

        $this->zohoBooksService->tryAutoSyncPayment($invoice, $payment);

        return $payment->fresh('account');
    }
}
