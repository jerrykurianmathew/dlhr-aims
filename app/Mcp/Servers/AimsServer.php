<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddInvoicePaymentTool;
use App\Mcp\Tools\CancelAdvanceTool;
use App\Mcp\Tools\CreateAdvancesTool;
use App\Mcp\Tools\CreateAdvanceTool;
use App\Mcp\Tools\CreateClientTool;
use App\Mcp\Tools\CreateExpenseTool;
use App\Mcp\Tools\CreateExpensesTool;
use App\Mcp\Tools\CreateInvoiceTool;
use App\Mcp\Tools\CreateInvoicesTool;
use App\Mcp\Tools\GetBookingCalendarTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\GetReferenceDataTool;
use App\Mcp\Tools\GetReportSummaryTool;
use App\Mcp\Tools\ListExpensesTool;
use App\Mcp\Tools\ListInvoicesTool;
use App\Mcp\Tools\ListUnconsumedAdvancesTool;
use App\Mcp\Tools\ReconcileZohoTool;
use App\Mcp\Tools\SearchClientsTool;
use App\Mcp\Tools\UpdateAdvancesTool;
use App\Mcp\Tools\UpdateAdvanceTool;
use App\Mcp\Tools\UpdateInvoicesTool;
use App\Mcp\Tools\UpdateInvoiceTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('DLHR AIMS')]
#[Version('1.0.0')]
#[Instructions(<<<'MARKDOWN'
    You are connected to DLHR AIMS (Dream Land Hill Residency Accounting & Invoice Management System).
    - All monetary amounts are in Indian Rupees (INR, ₹).
    - All dates must be formatted as YYYY-MM-DD.
    - To minimize confirmation prompts for the user, call `create_invoice`, `create_invoices`, `add_invoice_payment`, `create_advance`, `create_advances`, `create_expense`, and `create_expenses` DIRECTLY using human-friendly names (`room_number` / `room_numbers`, `gst_percentage`, `payment_method`, `category_name`) whenever the user already provides those details — do NOT call `get_reference_data` first just to look up IDs.
    - When recording 2 or more expenses in one request, ALWAYS use a single `create_expenses` call instead of making multiple `create_expense` calls.
    - When recording 2 or more advances in one request, ALWAYS use a single `create_advances` call instead of making multiple `create_advance` calls.
    - When creating 2 or more invoices in one request, ALWAYS use a single `create_invoices` call instead of making multiple `create_invoice` calls.
    - `update_advance` and `update_advances` support partial updates (e.g. changing only `booking_date`, `check_out_date`, `notes`, `room_numbers`, or `amount` without touching omitted fields or rooms). Unapplied synced advances automatically push edits to Zoho Books when Zoho auto-sync is enabled. When updating 2 or more advances in one request, ALWAYS use a single `update_advances` call instead of making multiple `update_advance` calls.
    - `update_invoice` and `update_invoices` support partial updates (e.g. changing only `adjustment` or `customer_notes` without touching omitted line items, payments, or applied advances). Edits to already-synced invoices automatically push to Zoho Books when Zoho auto-sync is enabled. When updating 2 or more invoices in one request, ALWAYS use a single `update_invoices` call instead of making multiple `update_invoice` calls.
    - Only call `get_reference_data` (which returns rooms, GST rates, accounts, expense categories, unconsumed advances, and clients in a single call) when you need to discover available options or look up an existing client/advance.
    - When billing a returning client whose `client_id` is known, pass `client_id`; otherwise pass `client_name` for a quick one-time guest invoice.
    - For invoices with an initial payment, `payment_date` defaults to `invoice_date` unless the user specifies a different payment date.
    - Confirm critical details (client/guest, room, nights, rate, GST, payment amount/method, or expense category/amount) if the user's request is ambiguous before invoking write tools.
MARKDOWN)]
class AimsServer extends Server
{
    /**
     * The tools registered with this MCP server.
     *
     * @var array<int, class-string<\Laravel\Mcp\Server\Tool>>
     */
    protected array $tools = [
        GetReferenceDataTool::class,
        SearchClientsTool::class,
        GetBookingCalendarTool::class,
        ListUnconsumedAdvancesTool::class,
        ListInvoicesTool::class,
        GetInvoiceTool::class,
        ListExpensesTool::class,
        GetReportSummaryTool::class,
        ReconcileZohoTool::class,
        CreateInvoiceTool::class,
        CreateInvoicesTool::class,
        UpdateInvoiceTool::class,
        UpdateInvoicesTool::class,
        AddInvoicePaymentTool::class,
        CreateAdvanceTool::class,
        CreateAdvancesTool::class,
        UpdateAdvanceTool::class,
        UpdateAdvancesTool::class,
        CancelAdvanceTool::class,
        CreateExpenseTool::class,
        CreateExpensesTool::class,
        CreateClientTool::class,
    ];
}
