<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Client;
use App\Models\EventLog;
use App\Models\GstRate;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Room;
use App\Support\IndianMoney;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceService
{
    protected PeriodLockService $periodLockService;

    public function __construct(
        protected ZohoBooksService $zohoBooksService,
        ?PeriodLockService $periodLockService = null,
    ) {
        $this->periodLockService = $periodLockService ?? new PeriodLockService();
    }

    /**
     * Generate the next unique invoice number in INV-YYMM-NNNN format using the max sequence for that month.
     */
    public function generateNextInvoiceNumber(?string $invoiceDate = null): string
    {
        $ym = $invoiceDate ? Carbon::parse($invoiceDate)->format('ym') : date('ym');
        $prefix = 'INV-' . $ym . '-';

        $maxSeq = 0;
        $existingNumbers = Invoice::where('invoice_number', 'like', $prefix . '%')->pluck('invoice_number');
        $prefixLen = strlen($prefix);

        foreach ($existingNumbers as $number) {
            $suffix = substr((string) $number, $prefixLen);
            if ($suffix !== '' && ctype_digit($suffix)) {
                $seq = (int) $suffix;
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $nextSeq = $maxSeq + 1;

        do {
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = Invoice::where('invoice_number', $candidate)->exists();
            $nextSeq++;
        } while ($exists);

        return $candidate;
    }

    /**
     * Assert that total advances + payments do not exceed the invoice total (with ₹0.01 rounding tolerance).
     *
     * @throws InvalidArgumentException
     */
    private function assertNotOverpaid(
        float $totalAmount,
        float $advancePaid,
        float $paymentAmount,
        float $splitPaymentAmount,
        float $subsequentPayments = 0.0,
        ?string $invoiceNumber = null,
    ): void {
        $totalPayments = round($paymentAmount + $splitPaymentAmount + $subsequentPayments, 2);
        $totalCollected = round($advancePaid + $totalPayments, 2);

        if ($totalCollected > round($totalAmount + 0.01, 2)) {
            $excess = round($totalCollected - $totalAmount, 2);

            throw new InvalidArgumentException(sprintf(
                'Total advances (₹%s) + payments (₹%s) = ₹%s exceeds%s total of ₹%s by ₹%s. Adjust the room rent/charges or reduce the payment amount to prevent overpayment.',
                number_format($advancePaid, 2),
                number_format($totalPayments, 2),
                number_format($totalCollected, 2),
                $invoiceNumber ? " invoice {$invoiceNumber}" : ' invoice',
                number_format($totalAmount, 2),
                number_format($excess, 2),
            ));
        }
    }

    /**
     * Build normalized invoice line item attributes supporting both rooms and non-room add-on charges.
     *
     * @return array<string, mixed>
     */
    private function buildLineItemAttributes(array $itemData, bool $isInterState): array
    {
        $rawType = strtolower(trim((string) ($itemData['item_type'] ?? '')));
        $hasRoom = !empty($itemData['room_id']);
        $isAddon = $rawType === 'addon' || (!$hasRoom && trim((string) ($itemData['description'] ?? '')) !== '');

        if ($isAddon) {
            $description = trim((string) ($itemData['description'] ?? ''));
            if ($description === '') {
                throw new InvalidArgumentException('Add-on charge items require a description (e.g. Extra Bed, Campfire, Breakfast).');
            }
            if (!array_key_exists('base_rate', $itemData) || $itemData['base_rate'] === null || $itemData['base_rate'] === '') {
                throw new InvalidArgumentException("Add-on charge '{$description}' requires a rate/amount.");
            }
            $roomId = null;
            $baseRate = (float) $itemData['base_rate'];
            $sacCode = trim((string) ($itemData['sac_code'] ?? '996311')) ?: '996311';
        } else {
            if (!$hasRoom) {
                throw new InvalidArgumentException('Room line items require a valid room.');
            }
            $room = Room::findOrFail($itemData['room_id']);
            $roomId = $room->id;
            $description = null;
            $sacCode = trim((string) ($itemData['sac_code'] ?? '996311')) ?: '996311';
            $baseRate = array_key_exists('base_rate', $itemData) && $itemData['base_rate'] !== null && $itemData['base_rate'] !== ''
                ? (float) $itemData['base_rate']
                : (float) $room->base_rate;
        }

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

        return [
            'item_type' => $isAddon ? 'addon' : 'room',
            'room_id' => $roomId,
            'description' => $description,
            'sac_code' => $sacCode,
            'nights' => $nights,
            'base_rate' => $baseRate,
            'gst_rate_id' => $gstRate->id,
            'discount_type' => $discountType ?: null,
            'discount_value' => ($discountType && array_key_exists('discount_value', $itemData)) ? $itemData['discount_value'] : null,
            'amount' => $taxableAmount,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => $igst,
            'total' => round($taxableAmount + $gstAmount, 2),
        ];
    }

    /**
     * Create an invoice with line items, GST, optional advances, and optional initial/split payments.
     */
    public function createInvoice(array $data, bool $autoSyncZoho = true): Invoice
    {
        $this->periodLockService->assertNotLocked($data['invoice_date'] ?? null, 'create invoice');

        $invoice = DB::transaction(function () use ($data): Invoice {
            $appliedAdvanceIds = array_values(array_unique(array_map('intval', $data['applied_advance_ids'] ?? [])));
            $appliedAdvances = collect();

            if ($appliedAdvanceIds !== []) {
                $appliedAdvances = Advance::whereIn('id', $appliedAdvanceIds)
                    ->where('is_consumed', false)
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
                    })
                    ->get();

                if ($appliedAdvances->count() !== count($appliedAdvanceIds)) {
                    throw new InvalidArgumentException('One or more selected advances do not exist, have been cancelled, or have already been consumed.');
                }

                $advancePaid = (float) $appliedAdvances->sum('amount');
            } else {
                $advancePaid = (float) ($data['advance_paid'] ?? 0);
            }

            $clientId = !empty($data['client_id']) ? (int) $data['client_id'] : null;
            $client = $clientId ? Client::find($clientId) : null;
            $isInterState = IndianMoney::isInterState($client?->gst_number);

            $source = isset($data['source']) && trim((string) $data['source']) !== ''
                ? trim((string) $data['source'])
                : ($appliedAdvances
                    ->pluck('source')
                    ->map(fn ($s) => trim((string) $s))
                    ->first(fn (string $s) => $s !== '') ?? 'Direct');

            $invoice = Invoice::create([
                'invoice_number' => $data['invoice_number'] ?? $this->generateNextInvoiceNumber($data['invoice_date'] ?? null),
                'invoice_date' => $data['invoice_date'],
                'check_in_date' => $data['check_in_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'client_id' => $clientId,
                'client_name' => $clientId ? null : ($data['client_name'] ?? null),
                'customer_notes' => $data['customer_notes'] ?? null,
                'source' => $source,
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
                $attrs = $this->buildLineItemAttributes($itemData, $isInterState);
                $totalTaxable += $attrs['amount'];
                $totalGst += round($attrs['cgst'] + $attrs['sgst'] + $attrs['igst'], 2);
                $totalIgst += $attrs['igst'];

                InvoiceItem::create(array_merge(['invoice_id' => $invoice->id], $attrs));
            }

            $totalTaxable = round($totalTaxable, 2);
            $totalGst = round($totalGst, 2);
            $totalIgst = round($totalIgst, 2);
            $adjustment = (float) ($data['adjustment'] ?? 0);
            $totalAmount = round($totalTaxable + $totalGst + $adjustment, 2);

            $paymentAmount = (float) ($data['payment_amount'] ?? 0);
            $splitPaymentAmount = (float) ($data['split_payment_amount'] ?? 0);
            $this->assertNotOverpaid($totalAmount, $advancePaid, $paymentAmount, $splitPaymentAmount, 0.0, $invoice->invoice_number);
            $balanceDue = round(max(0.0, $totalAmount - $advancePaid - $paymentAmount - $splitPaymentAmount), 2);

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

        return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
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
            $synced[] = $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
        }

        return $synced;
    }

    /**
     * Update an existing invoice, preserving any fields, line items, payments, or advances omitted from $data.
     */
    public function updateInvoice(Invoice $invoice, array $data, bool $autoSyncZoho = true): Invoice
    {
        $updated = DB::transaction(function () use ($invoice, $data): Invoice {
            $invoice->load(['client', 'items.gstRate', 'payments', 'advances']);

            if ($invoice->isCancelled()) {
                throw new InvalidArgumentException("Cannot edit cancelled invoice {$invoice->invoice_number}.");
            }

            $this->periodLockService->assertNotLocked($invoice->invoice_date, 'edit invoice ' . $invoice->invoice_number);

            $wasInterState = IndianMoney::isInterState($invoice->client?->gst_number);

            $clientId = $invoice->client_id;
            $clientName = $invoice->client_name;
            if (!empty($data['client_id'])) {
                $clientId = (int) $data['client_id'];
                $clientName = null;
            } elseif (array_key_exists('client_name', $data) && trim((string) $data['client_name']) !== '') {
                $clientId = null;
                $clientName = trim((string) $data['client_name']);
            }

            $clientObj = $clientId ? Client::find($clientId) : null;
            $isInterState = IndianMoney::isInterState($clientObj?->gst_number);

            $invoiceDate = (array_key_exists('invoice_date', $data) && !empty($data['invoice_date']))
                ? $data['invoice_date']
                : $invoice->invoice_date;
            $this->periodLockService->assertNotLocked($invoiceDate, 'move invoice ' . $invoice->invoice_number);
            $checkInDate = array_key_exists('check_in_date', $data)
                ? ($data['check_in_date'] ?: null)
                : $invoice->check_in_date;
            $checkOutDate = array_key_exists('check_out_date', $data)
                ? ($data['check_out_date'] ?: null)
                : $invoice->check_out_date;

            if ($checkInDate && $checkOutDate && $checkOutDate < $checkInDate) {
                throw new InvalidArgumentException('check_out_date must be on or after check_in_date.');
            }

            $customerNotes = array_key_exists('customer_notes', $data)
                ? $data['customer_notes']
                : $invoice->customer_notes;
            $source = array_key_exists('source', $data)
                ? (trim((string) ($data['source'] ?? '')) !== '' ? trim((string) $data['source']) : null)
                : $invoice->source;

            if (array_key_exists('applied_advance_ids', $data)) {
                $newAdvanceIds = array_values(array_unique(array_map('intval', $data['applied_advance_ids'] ?? [])));

                $validAdvances = $newAdvanceIds === []
                    ? collect()
                    : Advance::whereIn('id', $newAdvanceIds)
                        ->where(function ($query) use ($invoice) {
                            $query->where('invoice_id', $invoice->id)
                                ->orWhere(function ($q) {
                                    $q->where('is_consumed', false)
                                        ->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', '!=', 'cancelled'));
                                });
                        })
                        ->get();

                if ($validAdvances->count() !== count($newAdvanceIds)) {
                    throw new InvalidArgumentException('One or more selected advances do not exist, have been cancelled, or are already consumed by another invoice.');
                }

                // Track any already-synced Zoho advances removed from this invoice for audit visibility
                foreach ($invoice->advances as $prevAdv) {
                    if (!empty($prevAdv->zoho_applied_at) && !in_array((int) $prevAdv->id, $newAdvanceIds, true)) {
                        EventLog::record(
                            'zoho',
                            'warning',
                            'zoho.advance.unlinked_after_apply',
                            sprintf(
                                'Advance %s was unlinked from invoice %s after already being applied in Zoho Books. Verify Zoho manually.',
                                $prevAdv->receipt_number ?: "#{$prevAdv->id}",
                                $invoice->invoice_number
                            ),
                            'invoice',
                            $invoice->id,
                            $invoice->invoice_number,
                            ['advance_id' => $prevAdv->id, 'zoho_payment_id' => $prevAdv->zoho_payment_id]
                        );
                    }
                }

                Advance::where('invoice_id', $invoice->id)
                    ->update([
                        'is_consumed' => false,
                        'status' => 'active',
                        'invoice_id' => null,
                    ]);

                if ($newAdvanceIds !== []) {
                    Advance::whereIn('id', $newAdvanceIds)
                        ->update([
                            'is_consumed' => true,
                            'status' => 'consumed',
                            'invoice_id' => $invoice->id,
                        ]);
                }

                if ($newAdvanceIds !== []) {
                    $advancePaid = round((float) $validAdvances->sum('amount'), 2);
                } elseif ($invoice->advances->isNotEmpty()) {
                    $advancePaid = 0.0;
                } else {
                    $advancePaid = (array_key_exists('advance_paid', $data) && $data['advance_paid'] !== null && $data['advance_paid'] !== '')
                        ? round((float) $data['advance_paid'], 2)
                        : 0.0;
                }
            } else {
                $advancePaid = (array_key_exists('advance_paid', $data) && $data['advance_paid'] !== null && $data['advance_paid'] !== '')
                    ? (float) $data['advance_paid']
                    : (float) ($invoice->advance_paid ?? 0);
            }

            if (array_key_exists('items', $data) && is_array($data['items'])) {
                if (count($data['items']) < 1) {
                    throw new InvalidArgumentException('Invoice must have at least one line item.');
                }

                $invoice->items()->delete();

                $totalTaxable = 0.0;
                $totalGst = 0.0;
                $totalIgst = 0.0;

                foreach ($data['items'] as $itemData) {
                    $attrs = $this->buildLineItemAttributes($itemData, $isInterState);
                    $totalTaxable += $attrs['amount'];
                    $totalGst += round($attrs['cgst'] + $attrs['sgst'] + $attrs['igst'], 2);
                    $totalIgst += $attrs['igst'];

                    InvoiceItem::create(array_merge(['invoice_id' => $invoice->id], $attrs));
                }

                $totalTaxable = round($totalTaxable, 2);
                $totalGst = round($totalGst, 2);
                $totalIgst = round($totalIgst, 2);
            } elseif ($wasInterState !== $isInterState && $invoice->items->isNotEmpty()) {
                $totalTaxable = 0.0;
                $totalGst = 0.0;
                $totalIgst = 0.0;

                foreach ($invoice->items as $existingItem) {
                    $taxableAmount = round((float) $existingItem->amount, 2);
                    $gstPercentage = $existingItem->gstRate ? (float) $existingItem->gstRate->rate_percentage : 0.0;

                    if ($isInterState) {
                        $cgst = 0.0;
                        $sgst = 0.0;
                        $igst = round($taxableAmount * ($gstPercentage / 100), 2);
                        $gstAmount = $igst;
                    } else {
                        $halfPercentage = $gstPercentage / 2;
                        $cgst = round($taxableAmount * ($halfPercentage / 100), 2);
                        $sgst = round($taxableAmount * ($halfPercentage / 100), 2);
                        $igst = 0.0;
                        $gstAmount = round($cgst + $sgst, 2);
                    }

                    $existingItem->update([
                        'cgst' => $cgst,
                        'sgst' => $sgst,
                        'igst' => $igst,
                        'total' => round($taxableAmount + $gstAmount, 2),
                    ]);

                    $totalTaxable += $taxableAmount;
                    $totalGst += $gstAmount;
                    $totalIgst += $igst;
                }

                $totalTaxable = round($totalTaxable, 2);
                $totalGst = round($totalGst, 2);
                $totalIgst = round($totalIgst, 2);
            } elseif ($invoice->items->isNotEmpty()) {
                $totalTaxable = round((float) $invoice->items->sum('amount'), 2);
                $totalGst = round((float) $invoice->items->sum(fn ($i) => (float) $i->cgst + (float) $i->sgst + (float) ($i->igst ?? 0)), 2);
                $totalIgst = round((float) $invoice->items->sum('igst'), 2);
            } else {
                $totalTaxable = round((float) $invoice->taxable_amount, 2);
                $totalGst = round((float) $invoice->gst_amount, 2);
                $totalIgst = round((float) ($invoice->igst_amount ?? 0), 2);
            }

            $adjustment = array_key_exists('adjustment', $data)
                ? (float) ($data['adjustment'] ?? 0)
                : (float) ($invoice->adjustment ?? 0);
            $paymentAmount = array_key_exists('payment_amount', $data)
                ? (float) ($data['payment_amount'] ?? 0)
                : (float) ($invoice->payment_amount ?? 0);
            $paymentMethodId = array_key_exists('payment_method_id', $data)
                ? $data['payment_method_id']
                : $invoice->payment_method_id;
            $splitPaymentAmount = array_key_exists('split_payment_amount', $data)
                ? (!empty($data['split_payment_amount']) ? (float) $data['split_payment_amount'] : null)
                : $invoice->split_payment_amount;
            $splitPaymentMethodId = array_key_exists('split_payment_method_id', $data)
                ? $data['split_payment_method_id']
                : $invoice->split_payment_method_id;

            if ($paymentAmount > 0 || (float) ($splitPaymentAmount ?? 0) > 0) {
                $paymentDate = array_key_exists('payment_date', $data)
                    ? (!empty($data['payment_date']) ? $data['payment_date'] : $invoiceDate)
                    : ($invoice->payment_date ?: $invoiceDate);
            } else {
                $paymentDate = null;
            }

            $totalAmount = round($totalTaxable + $totalGst + $adjustment, 2);
            $totalSubsequentPayments = round((float) $invoice->payments()->sum('amount'), 2);
            $this->assertNotOverpaid($totalAmount, $advancePaid, $paymentAmount, (float) ($splitPaymentAmount ?? 0), $totalSubsequentPayments, $invoice->invoice_number);
            $balanceDue = round(max(0.0, $totalAmount - $advancePaid - $paymentAmount - (float) ($splitPaymentAmount ?? 0) - $totalSubsequentPayments), 2);

            $invoice->update([
                'invoice_date' => $invoiceDate,
                'check_in_date' => $checkInDate,
                'check_out_date' => $checkOutDate,
                'client_id' => $clientId,
                'client_name' => $clientName,
                'customer_notes' => $customerNotes,
                'source' => $source,
                'advance_paid' => $advancePaid,
                'payment_method_id' => $paymentMethodId,
                'payment_amount' => $paymentAmount,
                'payment_date' => $paymentDate,
                'split_payment_amount' => $splitPaymentAmount,
                'split_payment_method_id' => $splitPaymentMethodId,
                'adjustment' => $adjustment,
                'taxable_amount' => $totalTaxable,
                'gst_amount' => $totalGst,
                'igst_amount' => $totalIgst,
                'total_amount' => $totalAmount,
                'balance_due' => $balanceDue,
            ]);

            return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
        });

        if ($autoSyncZoho && !empty($updated->zoho_invoice_id)) {
            $this->zohoBooksService->tryAutoSyncInvoiceUpdate($updated);
            $updated = $updated->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
        }

        return $updated;
    }

    /**
     * Atomically update multiple invoices in a single transaction, then optionally push Zoho updates per synced invoice.
     *
     * @param  array<int, array{invoice: Invoice, data: array<string, mixed>}>  $updates
     * @return array<int, Invoice>
     */
    public function updateInvoicesBatch(array $updates, bool $autoSyncZoho = true): array
    {
        $updated = DB::transaction(function () use ($updates): array {
            $results = [];
            foreach ($updates as $entry) {
                $results[] = $this->updateInvoice($entry['invoice'], $entry['data'], false);
            }

            return $results;
        });

        if (!$autoSyncZoho) {
            return $updated;
        }

        $synced = [];
        foreach ($updated as $inv) {
            if (!empty($inv->zoho_invoice_id)) {
                $this->zohoBooksService->tryAutoSyncInvoiceUpdate($inv);
                $synced[] = $inv->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
            } else {
                $synced[] = $inv;
            }
        }

        return $synced;
    }

    /**
     * Record a subsequent payment against an existing invoice and reduce its balance_due.
     */
    public function addPayment(Invoice $invoice, array $data): InvoicePayment
    {
        $payment = DB::transaction(function () use ($invoice, $data): InvoicePayment {
            $invoice->refresh();

            if ($invoice->isCancelled()) {
                throw new InvalidArgumentException("Cannot record payment on cancelled invoice {$invoice->invoice_number}.");
            }

            $this->periodLockService->assertNotLocked($data['payment_date'] ?? null, 'record payment on invoice ' . $invoice->invoice_number);

            $existingCollected = round(
                (float) ($invoice->advance_paid ?? 0)
                + (float) ($invoice->payment_amount ?? 0)
                + (float) ($invoice->split_payment_amount ?? 0)
                + (float) $invoice->payments()->sum('amount'),
                2
            );
            $remaining = round(max(0.0, (float) $invoice->total_amount - $existingCollected), 2);
            $newAmount = round((float) $data['amount'], 2);

            if ($newAmount > round($remaining + 0.01, 2)) {
                throw new InvalidArgumentException(sprintf(
                    'Payment of ₹%s exceeds remaining balance due of ₹%s on invoice %s. Adjust the invoice total first or record up to ₹%s.',
                    number_format($newAmount, 2),
                    number_format($remaining, 2),
                    $invoice->invoice_number,
                    number_format($remaining, 2),
                ));
            }

            $payment = $invoice->payments()->create([
                'amount' => $newAmount,
                'payment_date' => $data['payment_date'],
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $invoice->update([
                'balance_due' => round(max(0.0, $remaining - $newAmount), 2),
            ]);

            return $payment;
        });

        $this->zohoBooksService->tryAutoSyncPayment($invoice, $payment);

        return $payment->fresh('account');
    }

    /**
     * Cancel/void an invoice while preserving its serial number for GSTR-1 Table 13 and releasing linked advances.
     */
    public function cancelInvoice(Invoice $invoice, ?string $reason = null, bool $voidInZoho = false): Invoice
    {
        $invoice->load(['advances', 'payments']);

        if ($invoice->isCancelled()) {
            throw new InvalidArgumentException("Invoice {$invoice->invoice_number} is already cancelled.");
        }

        $this->periodLockService->assertNotLocked($invoice->invoice_date, 'cancel invoice ' . $invoice->invoice_number);

        $zohoId = (string) ($invoice->zoho_invoice_id ?? '');
        if ($voidInZoho && $zohoId !== '') {
            $this->zohoBooksService->voidInvoice($zohoId);
        }

        return DB::transaction(function () use ($invoice, $reason, $voidInZoho, $zohoId): Invoice {
            foreach ($invoice->advances as $adv) {
                if (!empty($adv->zoho_applied_at)) {
                    EventLog::record(
                        'zoho',
                        'warning',
                        'zoho.advance.released_by_cancel',
                        sprintf(
                            'Advance %s was released when invoice %s was cancelled. Verify its status in Zoho Books if needed.',
                            $adv->receipt_number ?: "#{$adv->id}",
                            $invoice->invoice_number
                        ),
                        'invoice',
                        $invoice->id,
                        $invoice->invoice_number,
                        ['advance_id' => $adv->id, 'zoho_payment_id' => $adv->zoho_payment_id]
                    );
                }
            }

            $releasedCount = $invoice->advances->count();
            if ($releasedCount > 0) {
                Advance::where('invoice_id', $invoice->id)->update([
                    'is_consumed' => false,
                    'status' => 'active',
                    'invoice_id' => null,
                ]);
            }

            $cleanReason = trim((string) ($reason ?? ''));
            $invoice->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancel_reason' => $cleanReason !== '' ? $cleanReason : null,
                'balance_due' => 0,
            ]);

            $voided = $voidInZoho && $zohoId !== '';
            EventLog::record(
                'system',
                ($zohoId !== '' && !$voided) ? 'warning' : 'info',
                'invoice.cancelled',
                sprintf(
                    'Cancelled invoice %s%s.%s',
                    $invoice->invoice_number,
                    $releasedCount > 0 ? " (released {$releasedCount} advance(s))" : '',
                    ($zohoId !== '' && !$voided) ? ' Remember to void this invoice in Zoho Books.' : ''
                ),
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                [
                    'reason' => $cleanReason !== '' ? $cleanReason : null,
                    'released_advances' => $releasedCount,
                    'voided_in_zoho' => $voided,
                    'zoho_invoice_id' => $zohoId !== '' ? $zohoId : null,
                ]
            );

            return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
        });
    }
}
