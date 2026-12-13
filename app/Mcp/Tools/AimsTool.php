<?php

namespace App\Mcp\Tools;

use App\Models\Invoice;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

abstract class AimsTool extends Tool
{
    /**
     * Resolve the authenticated DLHR AIMS user from the MCP request.
     */
    protected function resolveUser(Request $request): ?User
    {
        $user = $request->user('api') ?? $request->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * Ensure the caller is authenticated as an application User.
     */
    protected function requireUser(Request $request): User|Response
    {
        $user = $this->resolveUser($request);

        if (!$user) {
            return Response::error('Unauthenticated.');
        }

        return $user;
    }

    /**
     * Ensure the caller is authenticated and permitted to create/modify operational records.
     */
    protected function requireWritableUser(Request $request): User|Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (!$user->canWriteOperations()) {
            return Response::error('Forbidden: your role is read-only and cannot create or modify records.');
        }

        return $user;
    }

    /**
     * Ensure the caller is authenticated and permitted to view financial reports/totals.
     */
    protected function requireReportsUser(Request $request): User|Response
    {
        $user = $this->requireUser($request);
        if ($user instanceof Response) {
            return $user;
        }

        if (!$user->canViewReports()) {
            return Response::error('Forbidden: only Admin and CA users can access financial reports.');
        }

        return $user;
    }

    /**
     * Return structured JSON as a formatted text response for LLM consumption.
     */
    protected function jsonResponse(array $payload): Response
    {
        return Response::text((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Serialize an Invoice model consistently for MCP responses.
     */
    protected function serializeInvoice(Invoice $invoice, bool $includeLineDetails = true): array
    {
        $data = [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'invoice_date' => $invoice->invoice_date,
            'check_in_date' => $invoice->check_in_date,
            'check_out_date' => $invoice->check_out_date,
            'client_id' => $invoice->client_id,
            'client_name' => $invoice->client_display_name,
            'taxable_amount' => round((float) $invoice->taxable_amount, 2),
            'gst_amount' => round((float) $invoice->gst_amount, 2),
            'adjustment' => round((float) ($invoice->adjustment ?? 0), 2),
            'total_amount' => round((float) $invoice->total_amount, 2),
            'advance_paid' => round((float) ($invoice->advance_paid ?? 0), 2),
            'payment_amount' => round((float) ($invoice->payment_amount ?? 0), 2),
            'payment_method_id' => $invoice->payment_method_id,
            'payment_date' => $invoice->payment_date,
            'split_payment_amount' => $invoice->split_payment_amount !== null ? round((float) $invoice->split_payment_amount, 2) : null,
            'split_payment_method_id' => $invoice->split_payment_method_id,
            'balance_due' => round((float) $invoice->balance_due, 2),
            'status' => ((float) $invoice->balance_due) <= 0.009 ? 'paid' : 'unpaid',
            'view_url' => route('invoices.show', $invoice),
            'pdf_url' => route('invoices.download', $invoice),
        ];

        if ($includeLineDetails) {
            $data['customer_notes'] = $invoice->customer_notes;
            $data['items'] = $invoice->items->map(fn ($item) => [
                'id' => $item->id,
                'room_id' => $item->room_id,
                'room_number' => $item->room?->room_number,
                'room_type' => $item->room?->room_type,
                'nights' => (int) $item->nights,
                'base_rate' => round((float) $item->base_rate, 2),
                'discount_type' => $item->discount_type,
                'discount_value' => $item->discount_value !== null ? round((float) $item->discount_value, 2) : null,
                'gst_rate_id' => $item->gst_rate_id,
                'gst_rate_percentage' => $item->gstRate ? (float) $item->gstRate->rate_percentage : null,
                'taxable_amount' => round((float) $item->amount, 2),
                'cgst' => round((float) $item->cgst, 2),
                'sgst' => round((float) $item->sgst, 2),
                'total' => round((float) $item->total, 2),
            ])->values()->all();

            $data['subsequent_payments'] = $invoice->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => round((float) $payment->amount, 2),
                'payment_date' => $payment->payment_date,
                'payment_method_id' => $payment->payment_method_id,
                'payment_method' => $payment->account?->name,
                'notes' => $payment->notes,
                'receipt_url' => route('invoices.payments.receipt', [$invoice, $payment]),
            ])->values()->all();
        }

        return $data;
    }
}
