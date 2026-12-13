<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddInvoicePaymentTool;
use App\Mcp\Tools\CreateAdvanceTool;
use App\Mcp\Tools\CreateClientTool;
use App\Mcp\Tools\CreateExpenseTool;
use App\Mcp\Tools\CreateInvoiceTool;
use App\Mcp\Tools\GetInvoiceTool;
use App\Mcp\Tools\GetReferenceDataTool;
use App\Mcp\Tools\GetReportSummaryTool;
use App\Mcp\Tools\ListExpensesTool;
use App\Mcp\Tools\ListInvoicesTool;
use App\Mcp\Tools\ListUnconsumedAdvancesTool;
use App\Mcp\Tools\SearchClientsTool;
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
    - Before creating an invoice, advance, or expense, call `get_reference_data` to look up exact IDs for rooms (and their default base rates), GST rates, payment accounts, and expense categories.
    - When billing a returning client, call `search_clients` first to obtain their `client_id`; otherwise pass `client_name` for a quick one-time guest invoice.
    - Before creating an invoice for a room, optionally check `list_unconsumed_advances` if the guest paid an advance beforehand.
    - For invoices with an initial payment, `payment_date` defaults to `invoice_date` unless the user specifies a different payment date.
    - Always confirm critical details (client/guest, room, nights, rate, GST, payment amount/method, or expense category/amount) if the user's request is ambiguous before invoking write tools.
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
        ListUnconsumedAdvancesTool::class,
        ListInvoicesTool::class,
        GetInvoiceTool::class,
        ListExpensesTool::class,
        GetReportSummaryTool::class,
        CreateInvoiceTool::class,
        AddInvoicePaymentTool::class,
        CreateAdvanceTool::class,
        CreateExpenseTool::class,
        CreateClientTool::class,
    ];
}
