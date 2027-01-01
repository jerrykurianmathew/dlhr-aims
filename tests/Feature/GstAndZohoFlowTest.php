<?php

namespace Tests\Feature;

use App\Mcp\Servers\AimsServer;
use App\Mcp\Tools\AddInvoicePaymentTool;
use App\Mcp\Tools\CancelAdvanceTool;
use App\Mcp\Tools\CancelInvoiceTool;
use App\Mcp\Tools\CreateAdvancesTool;
use App\Mcp\Tools\CreateInvoiceTool;
use App\Mcp\Tools\GetReportSummaryTool;
use App\Mcp\Tools\UpdateAdvancesTool;
use App\Mcp\Tools\UpdateAdvanceTool;
use App\Mcp\Tools\UpdateExpensesTool;
use App\Mcp\Tools\UpdateExpenseTool;
use App\Mcp\Tools\UpdateInvoicesTool;
use App\Mcp\Tools\UpdateInvoiceTool;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Advance;
use App\Models\Client;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Invoice;
use App\Models\RecurringExpense;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\AccountLedgerService;
use App\Services\AdvanceService;
use App\Services\BookingOverlapService;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PeriodLockService;
use App\Services\ReportService;
use App\Services\ZohoBooksService;
use App\Support\IndianMoney;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class GstAndZohoFlowTest extends TestCase
{
    use RefreshDatabase;

    private GstRate $gst5;
    private Room $room;
    private Account $bankAccount;
    private Account $cashAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gst5 = GstRate::create([
            'name' => 'GST 5%',
            'rate_percentage' => 5,
            'zoho_tax_id' => 'TAX_GST5',
        ]);

        $this->room = Room::create([
            'room_number' => '101',
            'room_type' => 'Deluxe',
            'base_rate' => 2000,
            'status' => 'available',
        ]);

        $this->bankAccount = Account::create([
            'name' => 'South Indian Bank',
            'type' => 'payment_method',
            'zoho_account_id' => 'ZOHO_BANK_1',
            'zoho_payment_mode' => 'upi',
        ]);

        $this->cashAccount = Account::create([
            'name' => 'Cash',
            'type' => 'payment_method',
            'zoho_account_id' => 'ZOHO_CASH_1',
            'zoho_payment_mode' => 'cash',
        ]);

        Setting::set('zoho_client_id', 'test-client');
        Setting::set('zoho_client_secret', 'test-secret');
        Setting::set('zoho_organization_id', '886139512');
        Setting::set('zoho_refresh_token', 'test-refresh');
        Setting::set('zoho_walkin_contact_id', 'ZOHO_WALKIN');
        Setting::set('zoho_auto_sync', '0');
        Cache::put('zoho_books_access_token', 'fake-token', 3600);
    }

    public function test_cross_month_gst_11a_to_11b_and_cancelled_exclusion(): void
    {
        $advanceService = app(AdvanceService::class);
        $invoiceService = app(InvoiceService::class);
        $reportService = app(ReportService::class);

        // Dec 2026: ₹1,050 advance (₹1,000 taxable + ₹50 GST)
        $advance = $advanceService->createAdvance([
            'date' => '2026-12-20',
            'booking_date' => '2027-01-05',
            'check_out_date' => '2027-01-06',
            'customer_name' => 'Test Guest',
            'guest_phone' => '9876543210',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        // Dec 2026: Cancelled advance should NOT count in Table 11A or totalAdvances
        $cancelled = $advanceService->createAdvance([
            'date' => '2026-12-22',
            'booking_date' => '2027-01-10',
            'customer_name' => 'Cancelled Guest',
            'amount' => 2100.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $advanceService->cancelAdvance($cancelled, 'No show');

        $decSummary = $reportService->getSummary('monthly', '2026-12-15');
        $this->assertSame(1050.0, $decSummary['totalAdvances']);
        $this->assertSame(50.0, $decSummary['advanceGstReceived']);
        $this->assertSame(0.0, $decSummary['advanceGstAdjusted']);
        $this->assertSame(50.0, $decSummary['gstLiability']);

        // Cannot apply cancelled advance to an invoice
        $this->expectException(InvalidArgumentException::class);
        try {
            $invoiceService->createInvoice([
                'invoice_date' => '2027-01-06',
                'client_name' => 'Cancelled Guest',
                'applied_advance_ids' => [$cancelled->id],
                'items' => [[
                    'room_id' => $this->room->id,
                    'nights' => 1,
                    'base_rate' => 2000,
                    'gst_rate_id' => $this->gst5->id,
                ]],
            ], false);
        } catch (InvalidArgumentException $e) {
            // Continue testing valid invoice creation
            $invoice = $invoiceService->createInvoice([
                'invoice_date' => '2027-01-06',
                'client_name' => 'Test Guest',
                'applied_advance_ids' => [$advance->id],
                'items' => [[
                    'room_id' => $this->room->id,
                    'nights' => 1,
                    'base_rate' => 2000,
                    'gst_rate_id' => $this->gst5->id,
                ]],
            ], false);

            $this->assertSame(2100.0, (float) $invoice->total_amount);
            $this->assertSame(1050.0, (float) $invoice->advance_paid);
            $this->assertSame(1050.0, (float) $invoice->balance_due);
            $this->assertSame('consumed', $advance->fresh()->status);

            $janSummary = $reportService->getSummary('monthly', '2027-01-15');
            $this->assertSame(100.0, $janSummary['invoiceGstLiability']);
            $this->assertSame(50.0, $janSummary['advanceGstAdjusted']);
            $this->assertSame(50.0, $janSummary['gstLiability']);

            throw $e;
        }
    }

    public function test_zoho_sync_sends_capitalized_upi_and_applies_advance_credits(): void
    {
        $recordedRequests = [];
        Http::fake(function ($request) use (&$recordedRequests) {
            $recordedRequests[] = [
                'method' => $request->method(),
                'url' => $request->url(),
                'body' => $request->data(),
            ];

            if (str_contains($request->url(), '/invoices/') && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/status/sent')) {
                return Http::response(['code' => 0, 'message' => 'sent']);
            }
            if (str_contains($request->url(), '/invoices/') && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/credits')) {
                return Http::response(['code' => 0, 'message' => 'credits applied']);
            }
            if ($request->method() === 'POST' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/invoices')) {
                return Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_1', 'total' => 2100.00]]);
            }
            if ($request->method() === 'POST' && str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/customerpayments')) {
                return Http::response(['code' => 0, 'payment' => ['payment_id' => 'Z_PAY_' . count($recordedRequests), 'payment_mode' => $request->data()['payment_mode'] ?? '']]);
            }

            return Http::response(['code' => 0]);
        });

        $advance = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-20',
            'booking_date' => '2026-12-25',
            'customer_name' => 'Walkin Test',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-26',
            'client_name' => 'Walkin Test',
            'applied_advance_ids' => [$advance->id],
            'payment_amount' => 1050.00,
            'payment_method_id' => $this->cashAccount->id,
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        app(ZohoBooksService::class)->syncInvoice($invoice);

        $advanceReq = collect($recordedRequests)->first(fn ($r) => $r['method'] === 'POST' && str_contains($r['url'], '/customerpayments') && !empty($r['body']['is_advance_payment']));
        $this->assertNotNull($advanceReq);
        $this->assertSame('UPI', $advanceReq['body']['payment_mode']);
        $this->assertSame('TAX_GST5', $advanceReq['body']['tax_id']);
        $this->assertSame('KL', $advanceReq['body']['place_of_supply']);

        $creditReq = collect($recordedRequests)->first(fn ($r) => $r['method'] === 'POST' && str_contains($r['url'], '/credits'));
        $this->assertNotNull($creditReq);
        $this->assertSame(1050.0, (float) $creditReq['body']['invoice_payments'][0]['amount_applied']);

        $cashPayReq = collect($recordedRequests)->first(fn ($r) => $r['method'] === 'POST' && str_contains($r['url'], '/customerpayments') && empty($r['body']['is_advance_payment']));
        $this->assertNotNull($cashPayReq);
        $this->assertSame('Cash', $cashPayReq['body']['payment_mode']);

        $this->assertNotNull($advance->fresh()->zoho_applied_at);
    }

    public function test_zoho_sync_blocks_walkin_advance_on_b2b_client_invoice(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            '*invoices*' => Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_2', 'total' => 2100.00]]),
            '*status/sent*' => Http::response(['code' => 0]),
        ]);

        $client = Client::create([
            'name' => 'Acme Corp',
            'gst_number' => '32ABCDE1234F1Z5',
            'zoho_contact_id' => 'ZOHO_ACME',
        ]);

        $advance = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-20',
            'booking_date' => '2026-12-25',
            'customer_name' => 'Walk-in Bob',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-26',
            'client_id' => $client->id,
            'applied_advance_ids' => [$advance->id],
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Match the client');
        app(ZohoBooksService::class)->syncInvoice($invoice);
    }

    public function test_interstate_igst_source_and_booking_overlap_detection(): void
    {
        $kaClient = Client::create([
            'name' => 'Bangalore Corp',
            'gst_number' => '29ABCDE1234F1Z5',
        ]);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-26',
            'client_id' => $kaClient->id,
            'source' => 'Booking.com',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $item = $invoice->items()->first();
        $this->assertSame('Booking.com', $invoice->source);
        $this->assertSame(100.0, (float) $invoice->igst_amount);
        $this->assertSame(100.0, (float) $invoice->gst_amount);
        $this->assertSame(100.0, (float) $item->igst);
        $this->assertSame(0.0, (float) $item->cgst);
        $this->assertSame(0.0, (float) $item->sgst);

        $advService = app(AdvanceService::class);
        $active = $advService->createAdvance([
            'date' => '2026-12-20',
            'booking_date' => '2026-12-28',
            'check_out_date' => '2026-12-30',
            'customer_name' => 'First Guest',
            'source' => 'MakeMyTrip',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $this->assertSame('MakeMyTrip', $active->source);

        $overlapService = app(BookingOverlapService::class);
        $conflicts = $overlapService->findOverlaps([$this->room->id], '2026-12-29', '2026-12-31');
        $this->assertCount(1, $conflicts);

        // Same-day checkout -> next check-in must NOT conflict
        $turnover = $overlapService->findOverlaps([$this->room->id], '2026-12-30', '2027-01-01');
        $this->assertCount(0, $turnover);

        // Excluding the advance itself must NOT conflict
        $selfExcluded = $overlapService->findOverlaps([$this->room->id], '2026-12-28', '2026-12-30', $active->id);
        $this->assertCount(0, $selfExcluded);

        // Cancelled advance must NOT conflict
        $advService->cancelAdvance($active, 'Test cancel');
        $afterCancel = $overlapService->findOverlaps([$this->room->id], '2026-12-28', '2026-12-30');
        $this->assertCount(0, $afterCancel);
    }

    public function test_admin_backup_excludes_secrets_and_passwords(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $response = $this->actingAs($admin)->get(route('settings.backup'));

        $response->assertOk();
        $json = $response->streamedContent();
        $data = json_decode($json, true);

        $this->assertIsArray($data);
        $settingKeys = collect($data['settings'])->pluck('key')->all();
        $this->assertNotContains('zoho_client_secret', $settingKeys);
        $this->assertNotContains('zoho_refresh_token', $settingKeys);
        $this->assertArrayNotHasKey('password', $data['users'][0]);
        $this->assertArrayNotHasKey('remember_token', $data['users'][0]);
    }

    public function test_dashboard_and_core_pages_render_without_errors(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $advance = app(AdvanceService::class)->createAdvance([
            'date' => date('Y-m-d'),
            'booking_date' => date('Y-m-d'),
            'check_out_date' => date('Y-m-d', strtotime('+1 day')),
            'customer_name' => 'Dashboard Guest',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => date('Y-m-d'),
            'check_in_date' => date('Y-m-d'),
            'check_out_date' => date('Y-m-d'),
            'client_name' => 'Walkin Page Test',
            'payment_amount' => 1050.00,
            'payment_method_id' => $this->bankAccount->id,
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        foreach ([
            '/dashboard',
            '/invoices',
            '/invoices/create',
            "/invoices/{$invoice->id}",
            "/invoices/{$invoice->id}/edit",
            '/advances',
            '/advances/create',
            "/advances/{$advance->id}/edit",
            '/expenses',
            '/expenses/create',
            '/recurring-expenses',
            '/bookings/calendar',
            '/reports',
            '/zoho/reconcile',
            '/settings',
        ] as $path) {
            $this->actingAs($admin)->get($path)->assertOk();
        }
    }

    public function test_reconcile_month_fetches_advance_detail_for_gst_tax_check(): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_ends_with($path, '/invoices')) {
                return Http::response([
                    'code' => 0,
                    'invoices' => [],
                    'page_context' => ['has_more_page' => false],
                ]);
            }

            if (str_ends_with($path, '/customerpayments/Z_ADV_1')) {
                return Http::response([
                    'code' => 0,
                    'payment' => [
                        'payment_id' => 'Z_ADV_1',
                        'tax_id' => 'TAX_GST5',
                        'tax_name' => 'GST5',
                    ],
                ]);
            }

            if (str_ends_with($path, '/customerpayments/Z_ADV_2')) {
                return Http::response([
                    'code' => 0,
                    'payment' => [
                        'payment_id' => 'Z_ADV_2',
                        'tax_id' => '',
                        'tax_name' => '',
                    ],
                ]);
            }

            if (str_ends_with($path, '/customerpayments')) {
                return Http::response([
                    'code' => 0,
                    'customerpayments' => [
                        [
                            'payment_id' => 'Z_ADV_1',
                            'date' => '2026-12-20',
                            'is_advance_payment' => true,
                            'amount' => 1000,
                            'unused_amount' => 1000,
                            'payment_mode' => 'UPI',
                            'reference_number' => 'RV-1',
                        ],
                        [
                            'payment_id' => 'Z_ADV_2',
                            'date' => '2026-12-20',
                            'is_advance_payment' => true,
                            'amount' => 1000,
                            'unused_amount' => 1000,
                            'payment_mode' => 'UPI',
                            'reference_number' => 'RV-2',
                        ],
                    ],
                    'page_context' => ['has_more_page' => false],
                ]);
            }

            return Http::response(['code' => 0]);
        });

        $rec = app(ZohoBooksService::class)->reconcileMonth('2026-12-01', '2026-12-31');

        $this->assertCount(1, $rec['zoho_advances_missing_tax']);
        $this->assertSame('Z_ADV_2', $rec['zoho_advances_missing_tax'][0]['payment_id']);
    }

    public function test_update_invoice_partial_adjustment_preserves_items_payments_and_advances(): void
    {
        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-mcp@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $caUser = User::create([
            'name' => 'CA ReadOnly Test',
            'email' => 'ca-mcp@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_CA,
        ]);

        $advance = app(AdvanceService::class)->createAdvance([
            'customer_name' => 'Partial Edit Guest',
            'amount' => 1050.00,
            'date' => '2026-12-20',
            'booking_date' => '2026-12-25',
            'payment_method_id' => $this->bankAccount->id,
            'gst_rate_id' => $this->gst5->id,
            'room_ids' => [$this->room->id],
        ], false);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-25',
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-26',
            'client_name' => 'Partial Edit Guest',
            'applied_advance_ids' => [$advance->id],
            'payment_amount' => 500.00,
            'payment_method_id' => $this->cashAccount->id,
            'payment_date' => '2026-12-25',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2095.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $subsequentPayment = app(InvoiceService::class)->addPayment($invoice, [
            'amount' => 200.00,
            'payment_date' => '2026-12-26',
            'payment_method_id' => $this->bankAccount->id,
            'notes' => 'Follow-up UPI',
        ]);

        $originalItemId = $invoice->items->first()->id;
        $invoice->update(['zoho_invoice_id' => 'Z_INV_999']);

        // Read-only user must be blocked
        AimsServer::actingAs($caUser)
            ->tool(UpdateInvoiceTool::class, [
                'invoice_number' => $invoice->invoice_number,
                'adjustment' => 0.25,
            ])
            ->assertHasErrors();

        // Admin updates only adjustment
        $response = AimsServer::actingAs($admin)
            ->tool(UpdateInvoiceTool::class, [
                'invoice_number' => $invoice->invoice_number,
                'adjustment' => 0.25,
            ]);

        $response->assertOk()
            ->assertSee('Z_INV_999')
            ->assertSee('2200');

        $invoice->refresh()->load(['items', 'payments', 'advances']);
        $this->assertEquals(0.25, (float) $invoice->adjustment);
        $this->assertEquals(2095.00, (float) $invoice->taxable_amount);
        $this->assertEquals(104.76, (float) $invoice->gst_amount);
        $this->assertEquals(2200.01, (float) $invoice->total_amount);
        // Balance due = 2200.01 - 1050.00 (advance) - 500.00 (initial) - 200.00 (subsequent) = 450.01
        $this->assertEquals(450.01, (float) $invoice->balance_due);
        $this->assertCount(1, $invoice->items);
        $this->assertSame($originalItemId, $invoice->items->first()->id);
        $this->assertEquals(500.00, (float) $invoice->payment_amount);
        $this->assertSame($this->cashAccount->id, (int) $invoice->payment_method_id);
        $this->assertSame('2026-12-25', $invoice->payment_date);
        $this->assertCount(1, $invoice->payments);
        $this->assertSame($subsequentPayment->id, $invoice->payments->first()->id);
        $this->assertCount(1, $invoice->advances);
        $this->assertSame($advance->id, $invoice->advances->first()->id);
        $this->assertTrue((bool) $invoice->advances->first()->is_consumed);

        // Zero adjustment must also apply (not ignored as falsy)
        AimsServer::actingAs($admin)
            ->tool(UpdateInvoiceTool::class, [
                'invoice_id' => $invoice->id,
                'adjustment' => 0,
            ])
            ->assertOk();

        $invoice->refresh();
        $this->assertEquals(0.0, (float) $invoice->adjustment);
        $this->assertEquals(2199.76, (float) $invoice->total_amount);
    }

    public function test_mcp_update_invoices_batch_updates_atomically_and_rolls_back_on_error(): void
    {
        $admin = User::create([
            'name' => 'Admin Batch',
            'email' => 'admin-batch@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $invoiceService = app(InvoiceService::class);

        $inv1 = $invoiceService->createInvoice([
            'invoice_date' => '2026-12-25',
            'client_name' => 'Batch Guest 1',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2095.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $inv2 = $invoiceService->createInvoice([
            'invoice_date' => '2026-12-25',
            'client_name' => 'Batch Guest 2',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 1000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        AimsServer::actingAs($admin)
            ->tool(UpdateInvoicesTool::class, [
                'invoices' => [
                    ['invoice_number' => $inv1->invoice_number, 'adjustment' => 0.24],
                    ['invoice_id' => $inv2->id, 'adjustment' => -0.50],
                ],
            ])
            ->assertOk()
            ->assertSee($inv1->invoice_number)
            ->assertSee($inv2->invoice_number);

        $inv1->refresh();
        $inv2->refresh();
        $this->assertEquals(0.24, (float) $inv1->adjustment);
        $this->assertEquals(2200.00, (float) $inv1->total_amount);
        $this->assertEquals(-0.50, (float) $inv2->adjustment);
        $this->assertEquals(1049.50, (float) $inv2->total_amount);

        // One invalid entry in the batch must abort without modifying the valid invoice
        AimsServer::actingAs($admin)
            ->tool(UpdateInvoicesTool::class, [
                'invoices' => [
                    ['invoice_number' => $inv1->invoice_number, 'adjustment' => 5.00],
                    ['invoice_number' => 'INV-DOES-NOT-EXIST', 'adjustment' => 1.00],
                ],
            ])
            ->assertHasErrors();

        $inv1->refresh();
        $this->assertEquals(0.24, (float) $inv1->adjustment);
        $this->assertEquals(2200.00, (float) $inv1->total_amount);
    }

    public function test_web_invoice_update_delegates_cleanly(): void
    {
        $admin = User::create([
            'name' => 'Admin Web Edit',
            'email' => 'admin-web-edit@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-25',
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-26',
            'client_name' => 'Web Edit Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $this->actingAs($admin)
            ->put("/invoices/{$invoice->id}", [
                'invoice_date' => '2026-12-25',
                'check_in_date' => '2026-12-25',
                'check_out_date' => '2026-12-26',
                'client_name' => 'Web Edit Guest',
                'customer_notes' => 'Updated via form',
                'adjustment' => 10.00,
                'payment_amount' => 500.00,
                'payment_method_id' => $this->cashAccount->id,
                'payment_date' => '2026-12-25',
                'items' => [[
                    'room_id' => $this->room->id,
                    'nights' => 1,
                    'base_rate' => 2000.00,
                    'gst_rate_id' => $this->gst5->id,
                ]],
            ])
            ->assertRedirect(route('invoices.index'));

        $invoice->refresh();
        $this->assertEquals(10.00, (float) $invoice->adjustment);
        $this->assertEquals(2110.00, (float) $invoice->total_amount);
        $this->assertEquals(1610.00, (float) $invoice->balance_due);
        $this->assertSame('Updated via form', $invoice->customer_notes);
    }

    public function test_update_invoice_auto_syncs_edit_to_zoho_books_when_enabled(): void
    {
        Setting::set('zoho_auto_sync', '1');

        $admin = User::create([
            'name' => 'Admin Zoho Edit',
            'email' => 'admin-zoho-edit@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-26',
            'check_in_date' => '2026-12-25',
            'check_out_date' => '2026-12-26',
            'client_name' => 'Zoho Edit Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $invoice->update(['zoho_invoice_id' => 'Z_INV_EDIT_1']);

        $capturedPutPayload = null;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$capturedPutPayload) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/invoices/Z_INV_EDIT_1')) {
                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_EDIT_1',
                        'line_items' => [
                            ['line_item_id' => 'Z_LINE_1', 'name' => 'Room 101 (Deluxe)'],
                        ],
                    ],
                ]);
            }

            if ($request->method() === 'PUT' && str_ends_with($path, '/invoices/Z_INV_EDIT_1')) {
                $capturedPutPayload = $request->data();

                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_EDIT_1',
                        'total' => 2099.50,
                        'adjustment' => -0.50,
                    ],
                ]);
            }

            return Http::response(['code' => 0]);
        });

        AimsServer::actingAs($admin)
            ->tool(UpdateInvoiceTool::class, [
                'invoice_number' => $invoice->invoice_number,
                'adjustment' => -0.50,
            ])
            ->assertOk()
            ->assertSee('Also updated in Zoho Books');

        $this->assertNotNull($capturedPutPayload);
        $this->assertEquals(-0.5, $capturedPutPayload['adjustment']);
        $this->assertSame('Updated in DLHR AIMS', $capturedPutPayload['reason']);
        $this->assertSame('Z_LINE_1', $capturedPutPayload['line_items'][0]['line_item_id']);

        $invoice->refresh();
        $this->assertEquals(-0.50, (float) $invoice->adjustment);
        $this->assertEquals(2099.50, (float) $invoice->total_amount);
        $this->assertNull($invoice->zoho_sync_error);
        $this->assertNotNull($invoice->zoho_synced_at);
    }

    public function test_mcp_create_advances_batch_creates_atomically_and_rolls_back_on_error(): void
    {
        $admin = User::create([
            'name' => 'Admin Advances Batch',
            'email' => 'admin-adv-batch@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $caUser = User::create([
            'name' => 'CA Advances Batch',
            'email' => 'ca-adv-batch@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_CA,
        ]);

        // Read-only CA user must be blocked
        AimsServer::actingAs($caUser)
            ->tool(CreateAdvancesTool::class, [
                'advances' => [
                    [
                        'customer_name' => 'Blocked Guest',
                        'amount' => 1050.00,
                        'room_numbers' => ['101'],
                    ],
                ],
            ])
            ->assertHasErrors();

        $this->assertSame(0, Advance::count());

        // Atomic batch creation using human-friendly names
        AimsServer::actingAs($admin)
            ->tool(CreateAdvancesTool::class, [
                'advances' => [
                    [
                        'customer_name' => 'Batch Advance Guest 1',
                        'amount' => 1050.00,
                        'gst_percentage' => 5,
                        'room_numbers' => ['101'],
                        'date' => '2026-12-26',
                        'booking_date' => '2026-12-28',
                        'check_out_date' => '2026-12-29',
                        'payment_method' => 'South Indian Bank',
                        'source' => 'Direct',
                    ],
                    [
                        'customer_name' => 'Batch Advance Guest 2',
                        'amount' => 2100.00,
                        'gst_percentage' => 5,
                        'room_numbers' => ['101'],
                        'booking_date' => '2026-12-30',
                        'check_out_date' => '2026-12-31',
                        'payment_method' => 'Cash',
                        'source' => 'Walk-in',
                    ],
                ],
            ])
            ->assertOk()
            ->assertSee('Batch Advance Guest 1')
            ->assertSee('Batch Advance Guest 2')
            ->assertSee('3,150.00');

        $advances = Advance::with('rooms')->orderBy('id')->get();
        $this->assertCount(2, $advances);
        $this->assertStringStartsWith('RV-', (string) $advances[0]->receipt_number);
        $this->assertStringStartsWith('RV-', (string) $advances[1]->receipt_number);
        $this->assertNotSame($advances[0]->receipt_number, $advances[1]->receipt_number);

        $this->assertEquals(1000.00, (float) $advances[0]->taxable_amount);
        $this->assertEquals(50.00, (float) $advances[0]->gst_amount);
        $this->assertSame($this->bankAccount->id, (int) $advances[0]->payment_method_id);
        $this->assertSame('Direct', $advances[0]->source);
        $this->assertCount(1, $advances[0]->rooms);
        $this->assertSame($this->room->id, $advances[0]->rooms->first()->id);

        $this->assertEquals(2000.00, (float) $advances[1]->taxable_amount);
        $this->assertEquals(100.00, (float) $advances[1]->gst_amount);
        $this->assertSame($this->cashAccount->id, (int) $advances[1]->payment_method_id);
        $this->assertSame('Walk-in', $advances[1]->source);
        $this->assertSame(date('Y-m-d'), $advances[1]->date);

        // One invalid entry must abort without creating the valid advance
        AimsServer::actingAs($admin)
            ->tool(CreateAdvancesTool::class, [
                'advances' => [
                    [
                        'customer_name' => 'Should Not Save',
                        'amount' => 1050.00,
                        'room_numbers' => ['101'],
                    ],
                    [
                        'customer_name' => 'Invalid Room Guest',
                        'amount' => 1050.00,
                        'room_numbers' => ['999'],
                    ],
                ],
            ])
            ->assertHasErrors();

        $this->assertSame(2, Advance::count());
    }

    public function test_overpayment_guards_block_create_update_add_payment_and_zoho_sync(): void
    {
        $admin = User::create([
            'name' => 'Admin Overpay',
            'email' => 'admin-overpay@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $invoiceService = app(InvoiceService::class);

        // 1. createInvoice blocks advance + payment > total
        try {
            $invoiceService->createInvoice([
                'invoice_date' => '2026-12-27',
                'client_name' => 'Overpay Create Guest',
                'payment_amount' => 2500.00,
                'payment_method_id' => $this->bankAccount->id,
                'items' => [[
                    'room_id' => $this->room->id,
                    'nights' => 1,
                    'base_rate' => 2000.00,
                    'gst_rate_id' => $this->gst5->id,
                ]],
            ], false);
            $this->fail('Expected InvalidArgumentException on createInvoice overpayment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds', $e->getMessage());
        }

        // Create valid invoice: ₹2,100 total, ₹1,000 paid -> ₹1,100 remaining
        $invoice = $invoiceService->createInvoice([
            'invoice_date' => '2026-12-27',
            'client_name' => 'Valid Guest',
            'payment_amount' => 1000.00,
            'payment_method_id' => $this->bankAccount->id,
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        // 2. updateInvoice blocks increasing payment beyond total
        try {
            $invoiceService->updateInvoice($invoice, ['payment_amount' => 2500.00], false);
            $this->fail('Expected InvalidArgumentException on updateInvoice overpayment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds', $e->getMessage());
        }

        // 3. addPayment & MCP add_invoice_payment block payment > remaining balance due
        try {
            $invoiceService->addPayment($invoice, [
                'amount' => 1200.00,
                'payment_date' => '2026-12-27',
                'payment_method_id' => $this->cashAccount->id,
            ]);
            $this->fail('Expected InvalidArgumentException on addPayment overpayment.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('exceeds remaining balance due', $e->getMessage());
        }

        AimsServer::actingAs($admin)
            ->tool(AddInvoicePaymentTool::class, [
                'invoice_number' => $invoice->invoice_number,
                'amount' => 1200.00,
                'payment_date' => '2026-12-27',
                'payment_method' => 'Cash',
            ])
            ->assertHasErrors();

        // 4. Zoho sync pre-flight blocks already-corrupted overpaid invoice
        $invoice->update(['payment_amount' => 2500.00]);
        Http::preventStrayRequests();
        Http::fake();
        try {
            app(ZohoBooksService::class)->syncInvoice($invoice);
            $this->fail('Expected RuntimeException on syncInvoice overpayment.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('exceeds invoice total', $e->getMessage());
        }
    }

    public function test_update_invoice_pushes_edits_linked_advance_and_payment_idempotently(): void
    {
        Setting::set('zoho_auto_sync', '1');

        $admin = User::create([
            'name' => 'Admin AutoSync All',
            'email' => 'admin-autosync-all@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $advance = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-25',
            'booking_date' => '2026-12-27',
            'customer_name' => 'Full Sync Guest',
            'amount' => 1000.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $advance->update(['zoho_payment_id' => 'Z_ADV_ALREADY_APPLIED']);

        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-27',
            'client_name' => 'Full Sync Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $invoice->update(['zoho_invoice_id' => 'Z_INV_FULL_1']);

        $calls = [];
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$calls) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $calls[] = $request->method() . ' ' . $path;

            if ($request->method() === 'GET' && str_ends_with($path, '/invoices/Z_INV_FULL_1')) {
                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_FULL_1',
                        'line_items' => [['line_item_id' => 'Z_LINE_FULL_1']],
                    ],
                ]);
            }
            if ($request->method() === 'PUT' && str_ends_with($path, '/invoices/Z_INV_FULL_1')) {
                return Http::response([
                    'code' => 0,
                    'invoice' => ['invoice_id' => 'Z_INV_FULL_1', 'total' => 2100.00],
                ]);
            }
            // Simulate advance already applied to Z_INV_FULL_1 in Zoho
            if ($request->method() === 'GET' && str_ends_with($path, '/customerpayments/Z_ADV_ALREADY_APPLIED')) {
                return Http::response([
                    'code' => 0,
                    'payment' => [
                        'payment_id' => 'Z_ADV_ALREADY_APPLIED',
                        'unused_amount' => 0.0,
                        'invoices' => [['invoice_id' => 'Z_INV_FULL_1', 'amount_applied' => 1000.0]],
                    ],
                ]);
            }
            if ($request->method() === 'POST' && str_ends_with($path, '/customerpayments')) {
                return Http::response([
                    'code' => 0,
                    'payment' => ['payment_id' => 'Z_PAY_CHECKOUT_1'],
                ]);
            }

            return Http::response(['code' => 0]);
        });

        AimsServer::actingAs($admin)
            ->tool(UpdateInvoiceTool::class, [
                'invoice_number' => $invoice->invoice_number,
                'applied_advance_ids' => [$advance->id],
                'payment_amount' => 1100.00,
                'payment_method' => 'Cash',
                'payment_date' => '2026-12-27',
            ])
            ->assertOk()
            ->assertSee('Also updated in Zoho Books');

        $invoice->refresh();
        $advance->refresh();

        $this->assertTrue(collect($calls)->contains(fn ($c) => str_starts_with($c, 'PUT ') && str_ends_with($c, '/invoices/Z_INV_FULL_1')));
        $this->assertFalse(collect($calls)->contains(fn ($c) => str_contains($c, '/credits')));
        $this->assertTrue(collect($calls)->contains(fn ($c) => str_starts_with($c, 'POST ') && str_ends_with($c, '/customerpayments')));
        $this->assertNotNull($advance->zoho_applied_at);
        $this->assertSame('Z_PAY_CHECKOUT_1', $invoice->zoho_payment_id);
        $this->assertEquals(0.0, (float) $invoice->balance_due);
    }

    public function test_sync_pending_batch_catches_linked_invoice_with_unsynced_payment(): void
    {
        $invoice = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-27',
            'client_name' => 'Pending Payment Guest',
            'payment_amount' => 2100.00,
            'payment_method_id' => $this->cashAccount->id,
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $invoice->update(['zoho_invoice_id' => 'Z_INV_PEND_1', 'zoho_payment_id' => null]);

        $putCalled = false;
        $payCalled = false;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$putCalled, &$payCalled) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'GET' && str_ends_with($path, '/invoices/Z_INV_PEND_1')) {
                return Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_PEND_1', 'line_items' => [['line_item_id' => 'Z_L1']]]]);
            }
            if ($request->method() === 'PUT' && str_ends_with($path, '/invoices/Z_INV_PEND_1')) {
                $putCalled = true;

                return Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_PEND_1', 'total' => 2100.00]]);
            }
            if ($request->method() === 'POST' && str_ends_with($path, '/customerpayments')) {
                $payCalled = true;

                return Http::response(['code' => 0, 'payment' => ['payment_id' => 'Z_PAY_PEND_1']]);
            }

            return Http::response(['code' => 0]);
        });

        $result = app(ZohoBooksService::class)->syncPendingBatch(25, '2026-12-01', '2026-12-31');

        $this->assertSame(1, $result['invoices_synced']);
        $this->assertSame([], $result['errors']);
        $this->assertTrue($putCalled);
        $this->assertTrue($payCalled);
        $this->assertSame('Z_PAY_PEND_1', $invoice->fresh()->zoho_payment_id);
    }

    public function test_reconcile_flags_cancelled_advance_still_in_zoho_and_cancel_defaults_delete(): void
    {
        $admin = User::create([
            'name' => 'Admin Adv Lifecycle',
            'email' => 'admin-adv-life@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        // Advance cancelled in AIMS while still retaining Zoho payment ID (e.g. delete_in_zoho=false)
        $cancelledAdv = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-26',
            'booking_date' => '2026-12-28',
            'customer_name' => 'Cancelled Zoho Guest',
            'amount' => 1000.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $cancelledAdv->update(['zoho_payment_id' => 'Z_ORPHAN_CANCELLED']);
        app(AdvanceService::class)->cancelAdvance($cancelledAdv, 'Replaced by cash', false);

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            if ($request->method() === 'GET' && str_ends_with($path, '/invoices')) {
                return Http::response(['code' => 0, 'invoices' => [], 'page_context' => ['has_more_page' => false]]);
            }
            if ($request->method() === 'GET' && str_ends_with($path, '/customerpayments')) {
                return Http::response([
                    'code' => 0,
                    'customerpayments' => [[
                        'payment_id' => 'Z_ORPHAN_CANCELLED',
                        'date' => '2026-12-26',
                        'is_advance_payment' => true,
                        'amount' => 1000.0,
                        'unused_amount' => 1000.0,
                        'payment_mode' => 'UPI',
                        'reference_number' => 'RV-CANCELLED',
                        'tax_id' => 'TAX_GST5',
                    ]],
                    'page_context' => ['has_more_page' => false],
                ]);
            }
            if ($request->method() === 'DELETE' && str_ends_with($path, '/customerpayments/Z_DEL_DEFAULT')) {
                return Http::response(['code' => 0, 'message' => 'deleted']);
            }
            if ($request->method() === 'PUT' && str_ends_with($path, '/customerpayments/Z_UPD_ADV')) {
                return Http::response(['code' => 0, 'payment' => ['payment_id' => 'Z_UPD_ADV']]);
            }

            return Http::response(['code' => 0]);
        });

        $rec = app(ZohoBooksService::class)->reconcileMonth('2026-12-01', '2026-12-31');
        $this->assertCount(1, $rec['orphan_zoho_advances']);
        $this->assertSame('Z_ORPHAN_CANCELLED', $rec['orphan_zoho_advances'][0]['payment_id']);

        // CancelAdvanceTool defaults delete_in_zoho to true
        $advToCancel = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-27',
            'booking_date' => '2026-12-29',
            'customer_name' => 'Default Delete Guest',
            'amount' => 1000.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $advToCancel->update(['zoho_payment_id' => 'Z_DEL_DEFAULT']);

        AimsServer::actingAs($admin)
            ->tool(CancelAdvanceTool::class, [
                'advance_id' => $advToCancel->id,
                'reason' => 'Guest cancelled',
            ])
            ->assertOk();

        $advToCancel->refresh();
        $this->assertSame('cancelled', $advToCancel->status);
        $this->assertNull($advToCancel->zoho_payment_id);

        // AdvanceService::updateAdvance pushes edits to Zoho when unapplied and auto-sync is enabled
        Setting::set('zoho_auto_sync', '1');
        $advToEdit = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-27',
            'booking_date' => '2026-12-30',
            'customer_name' => 'Edit Adv Guest',
            'amount' => 1000.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $advToEdit->update(['zoho_payment_id' => 'Z_UPD_ADV']);

        app(AdvanceService::class)->updateAdvance($advToEdit, [
            'date' => '2026-12-27',
            'booking_date' => '2026-12-30',
            'customer_name' => 'Edit Adv Guest Updated',
            'amount' => 1500.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ]);

        Http::assertSent(fn ($req) => $req->method() === 'DELETE' && str_contains($req->url(), '/customerpayments/Z_DEL_DEFAULT'));
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_contains($req->url(), '/customerpayments/Z_UPD_ADV') && ($req->data()['amount'] ?? null) == 1500.0);
    }

    public function test_zoho_update_clears_removed_discounts_and_reconciles_already_paid_historical_invoices(): void
    {
        $invoiceService = app(InvoiceService::class);

        // 1. Partially paid invoice whose discount was removed in AIMS: PUT must send discount=0 and preserve Zoho customer_id
        $invDiscount = $invoiceService->createInvoice([
            'invoice_date' => '2026-12-27',
            'client_name' => 'Discount Removed Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $invDiscount->update(['zoho_invoice_id' => 'Z_INV_DISC_1']);

        // 2. Historical already-paid Zoho invoice missing local zoho_payment_id: must reconcile without PUT or duplicate POST
        $invPaid = $invoiceService->createInvoice([
            'invoice_date' => '2026-12-05',
            'client_name' => 'Historical Paid Guest',
            'payment_amount' => 2100.00,
            'payment_method_id' => $this->cashAccount->id,
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $invPaid->update([
            'zoho_invoice_id' => 'Z_INV_HIST_PAID',
            'zoho_payment_id' => null,
            'zoho_sync_error' => 'The customer for this invoice cannot be changed because payments have been recorded for this invoice.',
        ]);

        $putPayload = null;
        $histPutCalled = false;
        $histPaymentPostCalled = false;

        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$putPayload, &$histPutCalled, &$histPaymentPostCalled) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->method() === 'GET' && str_ends_with($path, '/invoices/Z_INV_DISC_1')) {
                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_DISC_1',
                        'customer_id' => 'ZOHO_EXISTING_CUST',
                        'status' => 'partially_paid',
                        'payment_made' => 1000.0,
                        'balance' => 600.0,
                        'total' => 1600.0,
                        'line_items' => [['line_item_id' => 'Z_LINE_DISC_1']],
                    ],
                ]);
            }
            if ($request->method() === 'PUT' && str_ends_with($path, '/invoices/Z_INV_DISC_1')) {
                $putPayload = $request->data();

                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_DISC_1',
                        'customer_id' => 'ZOHO_EXISTING_CUST',
                        'status' => 'partially_paid',
                        'total' => 2100.0,
                        'balance' => 1100.0,
                    ],
                ]);
            }
            if ($request->method() === 'GET' && str_ends_with($path, '/invoices/Z_INV_HIST_PAID')) {
                return Http::response([
                    'code' => 0,
                    'invoice' => [
                        'invoice_id' => 'Z_INV_HIST_PAID',
                        'customer_id' => 'ZOHO_OLD_GUEST_CUST',
                        'status' => 'paid',
                        'payment_made' => 2100.0,
                        'balance' => 0.0,
                        'total' => 2100.0,
                        'line_items' => [['line_item_id' => 'Z_LINE_HIST_1']],
                    ],
                ]);
            }
            if ($request->method() === 'PUT' && str_ends_with($path, '/invoices/Z_INV_HIST_PAID')) {
                $histPutCalled = true;

                return Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_HIST_PAID']]);
            }
            if ($request->method() === 'POST' && str_ends_with($path, '/customerpayments')) {
                $histPaymentPostCalled = true;

                return Http::response(['code' => 0, 'payment' => ['payment_id' => 'SHOULD_NOT_HAPPEN']]);
            }

            return Http::response(['code' => 0]);
        });

        app(ZohoBooksService::class)->updateZohoInvoice($invDiscount);

        $this->assertNotNull($putPayload);
        $this->assertSame('ZOHO_EXISTING_CUST', $putPayload['customer_id']);
        $this->assertSame(0, $putPayload['line_items'][0]['discount']);

        $result = app(ZohoBooksService::class)->syncPendingBatch(25, '2026-12-01', '2026-12-31');

        $this->assertSame(1, $result['invoices_synced']);
        $this->assertSame([], $result['errors']);
        $this->assertFalse($histPutCalled);
        $this->assertFalse($histPaymentPostCalled);

        $invPaid->refresh();
        $this->assertSame('ZOHO_PAID', $invPaid->zoho_payment_id);
        $this->assertNull($invPaid->zoho_sync_error);
    }

    public function test_mcp_update_advance_partial_edit_zoho_sync_and_guards(): void
    {
        $admin = User::create([
            'name' => 'Admin Adv Edit',
            'email' => 'admin-adv-edit@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $caUser = User::create([
            'name' => 'CA Adv Edit',
            'email' => 'ca-adv-edit@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_CA,
        ]);

        $room2 = Room::create([
            'room_number' => '102',
            'room_type' => 'Suite',
            'base_rate' => 3000,
            'status' => 'available',
        ]);

        $advance = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-28',
            'booking_date' => '2026-12-30',
            'check_out_date' => '2026-12-31',
            'customer_name' => 'Partial Adv Guest',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        // Read-only CA user must be blocked
        AimsServer::actingAs($caUser)
            ->tool(UpdateAdvanceTool::class, [
                'receipt_number' => $advance->receipt_number,
                'notes' => 'Blocked note',
            ])
            ->assertHasErrors();

        // Partial update changes only dates/notes; amount, GST, payment method, and rooms stay intact
        AimsServer::actingAs($admin)
            ->tool(UpdateAdvanceTool::class, [
                'receipt_number' => $advance->receipt_number,
                'booking_date' => '2027-01-02',
                'check_out_date' => '2027-01-04',
                'notes' => 'Shifted stay dates',
            ])
            ->assertOk()
            ->assertSee('Shifted stay dates');

        $advance->refresh()->load('rooms');
        $this->assertSame('2027-01-02', $advance->booking_date);
        $this->assertSame('2027-01-04', $advance->check_out_date);
        $this->assertSame('Shifted stay dates', $advance->notes);
        $this->assertEquals(1050.00, (float) $advance->amount);
        $this->assertSame($this->gst5->id, (int) $advance->gst_rate_id);
        $this->assertSame($this->bankAccount->id, (int) $advance->payment_method_id);
        $this->assertSame([$this->room->id], $advance->rooms->pluck('id')->all());

        // Auto-sync pushes edits to Zoho when unapplied and zoho_auto_sync is enabled
        Setting::set('zoho_auto_sync', '1');
        $advance->update(['zoho_payment_id' => 'Z_ADV_PARTIAL_1']);

        Http::preventStrayRequests();
        Http::fake([
            '*customerpayments/Z_ADV_PARTIAL_1*' => Http::response([
                'code' => 0,
                'payment' => ['payment_id' => 'Z_ADV_PARTIAL_1'],
            ]),
        ]);

        AimsServer::actingAs($admin)
            ->tool(UpdateAdvanceTool::class, [
                'advance_id' => $advance->id,
                'amount' => 2100.00,
                'room_numbers' => ['102'],
            ])
            ->assertOk()
            ->assertSee('Also updated in Zoho Books');

        $advance->refresh()->load('rooms');
        $this->assertEquals(2100.00, (float) $advance->amount);
        $this->assertEquals(2000.00, (float) $advance->taxable_amount);
        $this->assertEquals(100.00, (float) $advance->gst_amount);
        $this->assertSame([$room2->id], $advance->rooms->pluck('id')->all());
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_contains($req->url(), '/customerpayments/Z_ADV_PARTIAL_1') && ($req->data()['amount'] ?? null) == 2100.0);

        // Consumed advance blocks financial mutations (amount) but allows notes update
        $advance->update(['is_consumed' => true, 'status' => 'consumed']);
        AimsServer::actingAs($admin)
            ->tool(UpdateAdvanceTool::class, [
                'advance_id' => $advance->id,
                'amount' => 3000.00,
            ])
            ->assertHasErrors();

        AimsServer::actingAs($admin)
            ->tool(UpdateAdvanceTool::class, [
                'advance_id' => $advance->id,
                'notes' => 'Metadata allowed after consume',
            ])
            ->assertOk()
            ->assertSee('already consumed/applied');

        $this->assertSame('Metadata allowed after consume', $advance->fresh()->notes);

        // Cancelled advance blocks editing completely
        $cancelled = app(AdvanceService::class)->createAdvance([
            'date' => '2026-12-28',
            'customer_name' => 'Cancelled Edit Guest',
            'amount' => 500.00,
            'room_ids' => [$this->room->id],
        ], false);
        app(AdvanceService::class)->cancelAdvance($cancelled, 'Refunded', false);

        AimsServer::actingAs($admin)
            ->tool(UpdateAdvanceTool::class, [
                'advance_id' => $cancelled->id,
                'notes' => 'Should fail',
            ])
            ->assertHasErrors();
    }

    public function test_mcp_update_advances_batch_updates_atomically_and_rolls_back_on_error(): void
    {
        $admin = User::create([
            'name' => 'Admin Adv Batch Edit',
            'email' => 'admin-adv-batch-edit@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $advService = app(AdvanceService::class);
        $adv1 = $advService->createAdvance([
            'date' => '2026-12-28',
            'customer_name' => 'Batch Edit Adv 1',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $adv2 = $advService->createAdvance([
            'date' => '2026-12-28',
            'customer_name' => 'Batch Edit Adv 2',
            'amount' => 2100.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->cashAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        AimsServer::actingAs($admin)
            ->tool(UpdateAdvancesTool::class, [
                'advances' => [
                    ['receipt_number' => $adv1->receipt_number, 'notes' => 'Batch note 1', 'amount' => 1575.00],
                    ['advance_id' => $adv2->id, 'booking_date' => '2027-01-05', 'notes' => 'Batch note 2'],
                ],
            ])
            ->assertOk()
            ->assertSee($adv1->receipt_number)
            ->assertSee($adv2->receipt_number);

        $adv1->refresh();
        $adv2->refresh();
        $this->assertEquals(1575.00, (float) $adv1->amount);
        $this->assertEquals(1500.00, (float) $adv1->taxable_amount);
        $this->assertEquals(75.00, (float) $adv1->gst_amount);
        $this->assertSame('Batch note 1', $adv1->notes);
        $this->assertSame('2027-01-05', $adv2->booking_date);
        $this->assertSame('Batch note 2', $adv2->notes);
        $this->assertEquals(2100.00, (float) $adv2->amount);

        // One invalid entry in the batch must abort without modifying the valid advance
        AimsServer::actingAs($admin)
            ->tool(UpdateAdvancesTool::class, [
                'advances' => [
                    ['advance_id' => $adv1->id, 'notes' => 'Should rollback'],
                    ['receipt_number' => 'RV-DOES-NOT-EXIST', 'notes' => 'Missing'],
                ],
            ])
            ->assertHasErrors();

        $this->assertSame('Batch note 1', $adv1->fresh()->notes);
    }

    public function test_ca_gst_reports_exports_and_zip_pack(): void
    {
        $caUser = User::create([
            'name' => 'CA Report User',
            'email' => 'ca-reports@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_CA,
        ]);

        $manager = User::create([
            'name' => 'Manager Report Block',
            'email' => 'manager-reports@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_MANAGER,
        ]);

        // Verify complete Indian GST state/UT code map
        $this->assertSame('38-Ladakh', IndianMoney::gstStateName('38ABCDE1234F1Z5'));
        $this->assertSame('11-Sikkim', IndianMoney::gstStateName('11ABCDE1234F1Z5'));
        $this->assertSame('26-Dadra & Nagar Haveli and Daman & Diu', IndianMoney::gstStateName('26ABCDE1234F1Z5'));
        $this->assertSame('32-Kerala', IndianMoney::gstStateName(''));

        $kaClient = Client::create([
            'name' => 'Karnataka Tech Pvt Ltd',
            'gst_number' => '29ABCDE1234F1Z5',
        ]);

        $advService = app(AdvanceService::class);
        $invService = app(InvoiceService::class);

        // Nov 2026 inter-state B2B advance (₹1,050 = ₹1,000 taxable + ₹50 IGST), adjusted in Dec 2026
        $novAdv = $advService->createAdvance([
            'date' => '2026-11-25',
            'booking_date' => '2026-12-10',
            'client_id' => $kaClient->id,
            'customer_name' => 'Karnataka Tech Pvt Ltd',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        // Dec 2026 B2B inter-state invoice consuming Nov advance (₹2,000 taxable + ₹100 IGST = ₹2,100)
        $invService->createInvoice([
            'invoice_number' => 'INV-2612-0001',
            'invoice_date' => '2026-12-10',
            'client_id' => $kaClient->id,
            'applied_advance_ids' => [$novAdv->id],
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        // Deliberate gap INV-2612-0002 to verify Table 13 sequence gap detection
        // Dec 2026 B2C intra-state invoice (₹2,000 taxable + ₹50 CGST + ₹50 SGST = ₹2,100)
        $invService->createInvoice([
            'invoice_number' => 'INV-2612-0003',
            'invoice_date' => '2026-12-15',
            'client_name' => 'Kerala Walkin Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        // Dec 2026 unadjusted advance (₹2,100 = ₹2,000 taxable + ₹100 GST)
        $advService->createAdvance([
            'date' => '2026-12-20',
            'booking_date' => '2027-01-05',
            'customer_name' => 'Jan Booking Guest',
            'amount' => 2100.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        // Dec 2026 cancelled advance (included in Table 13 cancelled count, excluded from 11A & Roll-Forward open)
        $cancelledAdv = $advService->createAdvance([
            'date' => '2026-12-22',
            'customer_name' => 'Cancelled Dec Guest',
            'amount' => 525.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->cashAccount->id,
            'room_ids' => [$this->room->id],
        ], false);
        $advService->cancelAdvance($cancelledAdv, 'No show', false);

        // Operational expense
        $cat = ExpenseCategory::create(['name' => 'Electricity', 'is_operational' => true]);
        Expense::create([
            'date' => '2026-12-18',
            'expense_category_id' => $cat->id,
            'amount' => 1500.00,
            'payment_method_id' => $this->bankAccount->id,
            'notes' => 'KSEB Bill',
        ]);

        // Manager cannot download CA pack
        $this->actingAs($manager)
            ->get('/reports/export-ca-pack?period=monthly&ref_date=2026-12-15')
            ->assertForbidden();

        // CA user renders reports page with all new sections
        $this->actingAs($caUser)
            ->get('/reports?period=monthly&ref_date=2026-12-15')
            ->assertOk()
            ->assertSee('GSTR-3B Table 3.1')
            ->assertSee('Documents Issued Summary (Table 13 of GSTR-1)')
            ->assertSee('Advance Roll-Forward')
            ->assertSee('INV-2612-0002')
            ->assertSee('Download CA GST Pack (ZIP)');

        // Verify CSV exports
        $csv3b = $this->actingAs($caUser)->get('/reports/export/gstr3b-summary?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('Net GSTR-3B Table 3.1(a) Output Tax Payable', $csv3b);
        $this->assertStringContainsString('5000.00', $csv3b); // 4000 inv + 2000 11A - 1000 11B
        $this->assertStringContainsString('250.00', $csv3b); // Net tax: 100 inv IGST + 100 inv CGST/SGST + 100 11A - 50 11B

        $csvHsn = $this->actingAs($caUser)->get('/reports/export/gstr1-hsn?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('Supply Type', $csvHsn);
        $this->assertStringContainsString('B2B,996311', $csvHsn);
        $this->assertStringContainsString('B2C,996311', $csvHsn);

        $csv11b = $this->actingAs($caUser)->get('/reports/export/gstr1-11b?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('Prior-Period Advance', $csv11b);
        $this->assertStringContainsString('29-Karnataka', $csv11b);
        $this->assertStringContainsString('50.00,0.00,0.00', $csv11b); // IGST 50, CGST 0, SGST 0

        $csvDocs = $this->actingAs($caUser)->get('/reports/export/gstr1-docs?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('INV-2612-0001,INV-2612-0003,2,0,2', $csvDocs);
        $this->assertStringContainsString('Missing serial(s): INV-2612-0002', $csvDocs);
        $this->assertStringContainsString('Sub-Range 1', $csvDocs);
        $this->assertStringContainsString('Sub-Range 2', $csvDocs);

        $csvSales = $this->actingAs($caUser)->get('/reports/export/sales-register?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('INV-2612-0001', $csvSales);
        $this->assertStringContainsString('INV-2612-0003', $csvSales);

        $csvRf = $this->actingAs($caUser)->get('/reports/export/advance-rollforward?period=monthly&ref_date=2026-12-15')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Opening Unadjusted Advances",1,1050.00', $csvRf);
        $this->assertStringContainsString('"Add: Advances Received in Period (11A)",1,2100.00', $csvRf);
        $this->assertStringContainsString('"Less: Advances Adjusted on Invoices (11B)",1,1050.00', $csvRf);
        $this->assertStringContainsString('"Closing Unadjusted Advances",1,2100.00', $csvRf);
        $this->assertStringContainsString('"Info: Same-Period Cancelled Advances (excl. above)",1,525.00', $csvRf);

        // Verify ZIP pack contains all 12 CSV files for CA user
        $zipResp = $this->actingAs($caUser)
            ->get('/reports/export-ca-pack?period=monthly&ref_date=2026-12-15')
            ->assertOk();

        $zipPath = $zipResp->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertSame(12, $zip->numFiles);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($zipPath);

        $this->assertContains('01_GSTR3B_Table_3_1_Summary_2026-12-01_to_2026-12-31.csv', $names);
        $this->assertContains('07_GSTR1_Table_13_Documents_Issued_2026-12-01_to_2026-12-31.csv', $names);
        $this->assertContains('08_Full_Sales_Register_2026-12-01_to_2026-12-31.csv', $names);
        $this->assertContains('09_Advance_Roll_Forward_2026-12-01_to_2026-12-31.csv', $names);
        $this->assertContains('11_Proprietor_Drawings_Ledger_2026-12-01_to_2026-12-31.csv', $names);
        $this->assertContains('12_GSTR3B_Table_4_Input_Tax_Credit_ITC_2026-12-01_to_2026-12-31.csv', $names);
    }

    public function test_sequential_numbering_has_no_gaps_after_rollback_and_source_inherits_or_defaults(): void
    {
        $invService = app(InvoiceService::class);
        $advService = app(AdvanceService::class);

        // Invoice #1 on 2027-01-01 -> INV-2701-0001, default source Direct
        $inv1 = $invService->createInvoice([
            'invoice_date' => '2027-01-01',
            'client_name' => 'Seq Guest 1',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $this->assertSame('INV-2701-0001', $inv1->invoice_number);
        $this->assertSame('Direct', $inv1->source);

        // Rolled-back overpayment must not advance the sequence
        try {
            $invService->createInvoice([
                'invoice_date' => '2027-01-01',
                'client_name' => 'Rollback Guest',
                'payment_amount' => 5000.00,
                'payment_method_id' => $this->cashAccount->id,
                'items' => [[
                    'room_id' => $this->room->id,
                    'nights' => 1,
                    'base_rate' => 2000.00,
                    'gst_rate_id' => $this->gst5->id,
                ]],
            ], false);
            $this->fail('Expected InvalidArgumentException on rolled-back overpayment.');
        } catch (InvalidArgumentException) {
            // Expected rollback
        }

        // Invoice #2 on 2027-01-01 -> INV-2701-0002 (no gap)
        $inv2 = $invService->createInvoice([
            'invoice_date' => '2027-01-01',
            'client_name' => 'Seq Guest 2',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $this->assertSame('INV-2701-0002', $inv2->invoice_number);
        $this->assertSame('Direct', $inv2->source);

        // Advance #1 with source Booking.com -> RV-2701-0001; invoice applying it inherits Booking.com
        $adv1 = $advService->createAdvance([
            'date' => '2027-01-01',
            'booking_date' => '2027-01-05',
            'customer_name' => 'OTA Guest',
            'source' => 'Booking.com',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $this->assertSame('RV-2701-0001', $adv1->receipt_number);
        $this->assertSame('Booking.com', $adv1->source);

        $inv3 = $invService->createInvoice([
            'invoice_date' => '2027-01-01',
            'client_name' => 'OTA Guest',
            'applied_advance_ids' => [$adv1->id],
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);

        $this->assertSame('INV-2701-0003', $inv3->invoice_number);
        $this->assertSame('Booking.com', $inv3->source);

        // Advance #2 without source -> RV-2701-0002, default source Direct
        $adv2 = $advService->createAdvance([
            'date' => '2027-01-01',
            'booking_date' => '2027-01-06',
            'customer_name' => 'Direct Guest',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->cashAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $this->assertSame('RV-2701-0002', $adv2->receipt_number);
        $this->assertSame('Direct', $adv2->source);
    }

    public function test_financial_year_period_hospitality_kpis_and_trend(): void
    {
        $caUser = User::create([
            'name' => 'CA FY User',
            'email' => 'ca-fy@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_CA,
        ]);

        // Add a second room so total rooms = 2
        Room::create([
            'room_number' => '102',
            'room_type' => 'Suite',
            'base_rate' => 3000,
            'status' => 'available',
        ]);

        $reportService = app(ReportService::class);
        $fy = $reportService->resolvePeriod('fy', '2027-01-15');
        $this->assertSame('2026-04-01', $fy['startDate']);
        $this->assertSame('2027-03-31', $fy['endDate']);
        $this->assertSame('FY 2026-27', $fy['label']);

        // Create invoice on 2026-12-10 with 2 room nights (₹4,000) + 1 add-on (₹500)
        app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2026-12-10',
            'client_name' => 'KPI Guest',
            'items' => [
                [
                    'item_type' => 'room',
                    'room_id' => $this->room->id,
                    'nights' => 2,
                    'base_rate' => 2000.00,
                    'gst_rate_id' => $this->gst5->id,
                ],
                [
                    'item_type' => 'addon',
                    'description' => 'Campfire',
                    'sac_code' => '996311',
                    'nights' => 1,
                    'base_rate' => 500.00,
                    'gst_rate_id' => $this->gst5->id,
                ],
            ],
        ], false);

        // Dec 2026: 2 rooms * 31 days = 62 available room-nights; 2 nights sold
        $kpis = $reportService->getHospitalityKpis('2026-12-01', '2026-12-31');
        $this->assertSame(2, $kpis['room_nights_sold']);
        $this->assertEquals(4000.00, $kpis['room_revenue']);
        $this->assertEquals(500.00, $kpis['addon_revenue']);
        $this->assertEquals(2000.00, $kpis['adr']);
        $this->assertEquals(round((2 / 62) * 100, 1), $kpis['occupancy_pct']);
        $this->assertEquals(round(4000 / 62, 2), $kpis['revpar']);

        $trend = $reportService->getMonthlyTrend('2026-12-31', 6);
        $this->assertCount(6, $trend);
        $this->assertEquals(4500.00, $trend[5]['revenue']);

        // Web report renders FY preset, KPIs, and trend chart
        $this->actingAs($caUser)
            ->get('/reports?period=fy&ref_date=2027-01-15')
            ->assertOk()
            ->assertSee('FY 2026-27')
            ->assertSee('Occupancy Rate')
            ->assertSee('6-Month Trend');

        // MCP get_report_summary supports period=fy and returns hospitality_kpis
        AimsServer::actingAs($caUser)
            ->tool(GetReportSummaryTool::class, [
                'period' => 'fy',
                'ref_date' => '2027-01-15',
            ])
            ->assertOk()
            ->assertSee('FY 2026-27')
            ->assertSee('hospitality_kpis');
    }

    public function test_period_lock_blocks_writes_before_or_on_lock_date_and_allows_after(): void
    {
        $admin = User::create([
            'name' => 'Admin Lock',
            'email' => 'admin-lock@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $cat = ExpenseCategory::create(['name' => 'Utilities', 'is_operational' => true]);
        $invService = app(InvoiceService::class);
        $advService = app(AdvanceService::class);
        $expService = app(ExpenseService::class);
        $lockService = app(PeriodLockService::class);
        $ledgerService = app(AccountLedgerService::class);

        // Create records on 2026-12-20 before locking
        $inv = $invService->createInvoice([
            'invoice_date' => '2026-12-20',
            'client_name' => 'Locked Period Guest',
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $adv = $advService->createAdvance([
            'date' => '2026-12-20',
            'customer_name' => 'Locked Adv Guest',
            'amount' => 1000.00,
            'room_ids' => [$this->room->id],
        ], false);
        $exp = $expService->createExpense([
            'date' => '2026-12-20',
            'expense_category_id' => $cat->id,
            'amount' => 500.00,
            'payment_method_id' => $this->cashAccount->id,
        ], $admin, false);

        // Lock books up to 2026-12-31 via web endpoint
        $this->actingAs($admin)
            ->post('/settings/period-lock', ['books_locked_until' => '2026-12-31'])
            ->assertRedirect();
        $this->assertSame('2026-12-31', $lockService->getLockDate());

        // Block create/edit/cancel on locked dates
        foreach ([
            fn () => $invService->createInvoice(['invoice_date' => '2026-12-31', 'client_name' => 'Blocked', 'items' => [['room_id' => $this->room->id, 'nights' => 1, 'base_rate' => 1000, 'gst_rate_id' => $this->gst5->id]]], false),
            fn () => $invService->updateInvoice($inv, ['customer_notes' => 'Blocked'], false),
            fn () => $invService->cancelInvoice($inv, 'Blocked', false),
            fn () => $advService->createAdvance(['date' => '2026-12-25', 'customer_name' => 'Blocked', 'amount' => 500, 'room_ids' => [$this->room->id]], false),
            fn () => $advService->updateAdvance($adv, ['notes' => 'Blocked'], false),
            fn () => $advService->cancelAdvance($adv, 'Blocked', false),
            fn () => $expService->createExpense(['date' => '2026-12-25', 'expense_category_id' => $cat->id, 'amount' => 100], $admin, false),
            fn () => $expService->updateExpense($exp, ['notes' => 'Blocked'], $admin, false),
            fn () => $ledgerService->createTransfer(['date' => '2026-12-25', 'from_account_id' => $this->cashAccount->id, 'to_account_id' => $this->bankAccount->id, 'amount' => 500], $admin),
        ] as $fn) {
            try {
                $fn();
                $this->fail('Expected period lock InvalidArgumentException.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('locked up to 2026-12-31', $e->getMessage());
            }
        }

        // Delete via web blocked
        $this->actingAs($admin)->delete("/invoices/{$inv->id}")->assertSessionHasErrors('invoice');
        $this->actingAs($admin)->delete("/advances/{$adv->id}")->assertSessionHasErrors('advance');
        $this->actingAs($admin)->delete("/expenses/{$exp->id}")->assertSessionHasErrors('expense');

        // Post-lock date (2027-01-01) payment on old invoice and new invoice are allowed
        $pay = $invService->addPayment($inv, [
            'amount' => 500.00,
            'payment_date' => '2027-01-01',
            'payment_method_id' => $this->bankAccount->id,
        ]);
        $this->assertEquals(500.00, (float) $pay->amount);

        $janInv = $invService->createInvoice([
            'invoice_date' => '2027-01-01',
            'client_name' => 'Open Period Guest',
            'items' => [['room_id' => $this->room->id, 'nights' => 1, 'base_rate' => 2000, 'gst_rate_id' => $this->gst5->id]],
        ], false);
        $this->assertSame('INV-2701-0001', $janInv->invoice_number);

        // Unlock allows editing Dec invoice again
        $this->actingAs($admin)
            ->post('/settings/period-lock', ['unlock' => 1])
            ->assertRedirect();
        $this->assertNull($lockService->getLockDate());

        $invService->updateInvoice($inv, ['customer_notes' => 'Unlocked edit'], false);
        $this->assertSame('Unlocked edit', $inv->fresh()->customer_notes);
    }

    public function test_cancel_invoice_releases_advances_voids_zoho_and_updates_table_13(): void
    {
        $admin = User::create([
            'name' => 'Admin Cancel Inv',
            'email' => 'admin-cancel-inv@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $adv = app(AdvanceService::class)->createAdvance([
            'date' => '2027-01-01',
            'booking_date' => '2027-01-02',
            'customer_name' => 'Cancel Guest',
            'amount' => 1050.00,
            'gst_rate_id' => $this->gst5->id,
            'payment_method_id' => $this->bankAccount->id,
            'room_ids' => [$this->room->id],
        ], false);

        $inv = app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2027-01-02',
            'client_name' => 'Cancel Guest',
            'applied_advance_ids' => [$adv->id],
            'items' => [[
                'room_id' => $this->room->id,
                'nights' => 1,
                'base_rate' => 2000.00,
                'gst_rate_id' => $this->gst5->id,
            ]],
        ], false);
        $inv->update(['zoho_invoice_id' => 'Z_INV_VOID_1']);

        Http::preventStrayRequests();
        Http::fake([
            '*invoices/Z_INV_VOID_1/status/void*' => Http::response(['code' => 0, 'message' => 'voided']),
        ]);

        AimsServer::actingAs($admin)
            ->tool(CancelInvoiceTool::class, [
                'invoice_number' => $inv->invoice_number,
                'reason' => 'Duplicate entry',
            ])
            ->assertOk()
            ->assertSee('voided');

        $inv->refresh();
        $adv->refresh();

        $this->assertTrue($inv->isCancelled());
        $this->assertSame('Duplicate entry', $inv->cancel_reason);
        $this->assertEquals(0.0, (float) $inv->balance_due);
        $this->assertFalse((bool) $adv->is_consumed);
        $this->assertSame('active', $adv->status);
        $this->assertNull($adv->invoice_id);
        Http::assertSent(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), '/invoices/Z_INV_VOID_1/status/void'));

        // Excluded from P&L, preserved in Table 13 cancelled count
        $summary = app(ReportService::class)->getSummary('monthly', '2027-01-15');
        $this->assertSame(0, $summary['invoiceCount']);
        $this->assertEquals(0.0, $summary['actualRevenue']);

        $gst = app(ReportService::class)->getGstFilingData('2027-01-01', '2027-01-31');
        $invDoc = $gst['gstr1Documents'][0];
        $this->assertSame(1, $invDoc->total_count);
        $this->assertSame(1, $invDoc->cancelled_count);
        $this->assertSame(0, $invDoc->net_issued);
        $this->assertSame(0, $gst['gstr1Advances11b']->count());
    }

    public function test_expense_input_gst_itc_gstr3b_table_4_and_mcp_update_expense_with_zoho_sync(): void
    {
        Setting::set('zoho_auto_sync', '1');
        $admin = User::create([
            'name' => 'Admin ITC',
            'email' => 'admin-itc@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $this->bankAccount->update(['zoho_account_id' => 'Z_BANK_1', 'zoho_payment_mode' => 'upi']);
        $cat = ExpenseCategory::create([
            'name' => 'Internet & WiFi',
            'is_operational' => true,
            'zoho_account_id' => 'Z_EXP_ACCT_1',
        ]);

        $expService = app(ExpenseService::class);
        // Intra-state Kerala bill: ₹1,180 gross incl. ₹180 GST (₹90 CGST + ₹90 SGST)
        $e1 = $expService->createExpense([
            'date' => '2027-01-05',
            'expense_category_id' => $cat->id,
            'vendor_name' => 'Kerala Fiber Ltd',
            'vendor_gstin' => '32ABCDE1234F1Z5',
            'invoice_reference' => 'KF-001',
            'amount' => 1180.00,
            'gst_amount' => 180.00,
            'payment_method_id' => $this->bankAccount->id,
        ], $admin, false);

        // Inter-state Karnataka bill: ₹2,360 gross incl. ₹360 IGST
        $e2 = $expService->createExpense([
            'date' => '2027-01-06',
            'expense_category_id' => $cat->id,
            'vendor_name' => 'OTA Cloud Pvt Ltd',
            'vendor_gstin' => '29ABCDE1234F1Z5',
            'invoice_reference' => 'OTA-99',
            'amount' => 2360.00,
            'gst_amount' => 360.00,
            'payment_method_id' => $this->bankAccount->id,
        ], $admin, false);

        // Verify GSTR-3B Table 4 ITC calculation & CSV
        $gst = app(ReportService::class)->getGstFilingData('2027-01-01', '2027-01-31');
        $this->assertEquals(540.00, $gst['itcSummary']['total_tax']);
        $this->assertEquals(360.00, $gst['itcSummary']['igst']);
        $this->assertEquals(90.00, $gst['itcSummary']['cgst']);
        $this->assertEquals(90.00, $gst['itcSummary']['sgst']);

        $csvItc = $this->actingAs($admin)
            ->get('/reports/export/gstr3b-itc?period=monthly&ref_date=2027-01-15')
            ->assertOk()
            ->streamedContent();
        $this->assertStringContainsString('Kerala Fiber Ltd', $csvItc);
        $this->assertStringContainsString('360.00,0.00,0.00,360.00', $csvItc);

        // Link e1 to Zoho and test MCP update_expense auto-sync PUT
        $e1->update(['zoho_expense_id' => 'Z_EXP_1', 'zoho_sync_type' => 'expense']);
        Http::preventStrayRequests();
        Http::fake([
            '*expenses/Z_EXP_1*' => Http::response(['code' => 0, 'expense' => ['expense_id' => 'Z_EXP_1']]),
            '*expenses' => Http::response(['code' => 0, 'expense' => ['expense_id' => 'Z_EXP_2']]),
        ]);

        AimsServer::actingAs($admin)
            ->tool(UpdateExpenseTool::class, [
                'expense_id' => $e1->id,
                'notes' => 'Updated WiFi bill',
                'amount' => 1298.00,
                'gst_amount' => 198.00,
            ])
            ->assertOk()
            ->assertSee('Also updated in Zoho Books');

        $this->assertEquals(1298.00, (float) $e1->fresh()->amount);
        $this->assertEquals(198.00, (float) $e1->fresh()->gst_amount);
        Http::assertSent(fn ($req) => $req->method() === 'PUT' && str_contains($req->url(), '/expenses/Z_EXP_1'));

        // Batch update atomic rollback check
        AimsServer::actingAs($admin)
            ->tool(UpdateExpensesTool::class, [
                'expenses' => [
                    ['expense_id' => $e2->id, 'notes' => 'Should rollback'],
                    ['expense_id' => 999999, 'notes' => 'Missing'],
                ],
            ])
            ->assertHasErrors();
        $this->assertNull($e2->fresh()->notes);
    }

    public function test_invoice_addon_charges_zoho_payload_and_hsn_sac_summary(): void
    {
        $admin = User::create([
            'name' => 'Admin Addon',
            'email' => 'admin-addon@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        AimsServer::actingAs($admin)
            ->tool(CreateInvoiceTool::class, [
                'client_name' => 'Addon Guest',
                'invoice_date' => '2027-01-10',
                'items' => [
                    [
                        'room_number' => '101',
                        'nights' => 1,
                        'base_rate' => 2000.00,
                        'gst_percentage' => 5,
                    ],
                    [
                        'item_type' => 'addon',
                        'description' => 'Breakfast Buffet',
                        'sac_code' => '996331',
                        'nights' => 2,
                        'base_rate' => 300.00,
                        'gst_percentage' => 5,
                    ],
                ],
            ])
            ->assertOk()
            ->assertSee('Breakfast Buffet')
            ->assertSee('996331');

        $inv = Invoice::with('items.room')->latest('id')->firstOrFail();
        $this->assertCount(2, $inv->items);
        $this->assertEquals(2600.00, (float) $inv->taxable_amount);
        $this->assertTrue($inv->items[1]->isAddon());
        $this->assertNull($inv->items[1]->room_id);

        // View & PDF render cleanly
        $this->actingAs($admin)->get("/invoices/{$inv->id}")->assertOk()->assertSee('Breakfast Buffet');
        $this->actingAs($admin)->get("/invoices/{$inv->id}/download")->assertOk();

        // Table 12 splits SAC 996311 and 996331
        $gst = app(ReportService::class)->getGstFilingData('2027-01-01', '2027-01-31');
        $sacs = $gst['gstr1Hsn']->pluck('sac_code')->all();
        $this->assertContains('996311', $sacs);
        $this->assertContains('996331', $sacs);

        // Zoho payload sends exact addon name and sac_code
        $capturedPayload = null;
        Http::preventStrayRequests();
        Http::fake(function ($request) use (&$capturedPayload) {
            if ($request->method() === 'POST' && str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/invoices')) {
                $capturedPayload = $request->data();

                return Http::response(['code' => 0, 'invoice' => ['invoice_id' => 'Z_INV_ADDON']]);
            }

            return Http::response(['code' => 0]);
        });
        Setting::set('zoho_walkin_contact_id', 'Z_WALKIN');
        app(ZohoBooksService::class)->syncInvoice($inv);
        $this->assertSame('Breakfast Buffet', $capturedPayload['line_items'][1]['name']);
        $this->assertSame('996331', $capturedPayload['line_items'][1]['hsn_or_sac']);
    }

    public function test_account_opening_balances_contra_transfers_and_dashboard_widgets(): void
    {
        $admin = User::create([
            'name' => 'Admin Transfers',
            'email' => 'admin-transfers@example.com',
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $this->cashAccount->update(['opening_balance' => 1000.00, 'opening_balance_date' => '2027-01-01']);
        $this->bankAccount->update(['opening_balance' => 5000.00, 'opening_balance_date' => '2027-01-01']);

        // Unpaid invoice (cash = 0, balance due = 2,100) + paid cash invoice (2,100)
        app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2027-01-02',
            'client_name' => 'Due Guest',
            'source' => 'Booking.com',
            'items' => [['room_id' => $this->room->id, 'nights' => 1, 'base_rate' => 2000.00, 'gst_rate_id' => $this->gst5->id]],
        ], false);
        app(InvoiceService::class)->createInvoice([
            'invoice_date' => '2027-01-02',
            'client_name' => 'Cash Paid Guest',
            'source' => 'Walk-in',
            'payment_amount' => 2100.00,
            'payment_method_id' => $this->cashAccount->id,
            'items' => [['room_id' => $this->room->id, 'nights' => 1, 'base_rate' => 2000.00, 'gst_rate_id' => $this->gst5->id]],
        ], false);

        // Contra transfer: move ₹1,500 Cash -> Bank
        $this->actingAs($admin)
            ->post('/account-transfers', [
                'date' => '2027-01-03',
                'from_account_id' => $this->cashAccount->id,
                'to_account_id' => $this->bankAccount->id,
                'amount' => 1500.00,
                'reference_number' => 'DEP-101',
            ])
            ->assertRedirect(route('account-transfers.index'));

        $balances = app(AccountLedgerService::class)->getAccountBalances()->keyBy(fn ($b) => $b->account->id);
        $this->assertEquals(1600.00, $balances[$this->cashAccount->id]->current_balance); // 1000 + 2100 - 1500
        $this->assertEquals(6500.00, $balances[$this->bankAccount->id]->current_balance); // 5000 + 1500
        $this->assertEquals(8100.00, $balances->sum('current_balance')); // Total cash+bank invariant

        // Recurring bill due + log-due endpoint
        $cat = ExpenseCategory::create(['name' => 'WiFi', 'is_operational' => true]);
        RecurringExpense::create([
            'name' => 'Monthly Fiber',
            'expense_category_id' => $cat->id,
            'amount' => 999.00,
            'payment_method_id' => $this->bankAccount->id,
            'day_of_month' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Open Receivables')
            ->assertSee('Due Guest')
            ->assertSee('Monthly Fiber');

        $this->actingAs($admin)->post('/recurring-expenses/log-due')->assertRedirect();
        $this->assertDatabaseHas('expenses', ['notes' => 'Monthly Fiber', 'amount' => 999.00]);

        // Date-aware next-number endpoint & source filter
        $this->actingAs($admin)
            ->get('/invoices/next-number?date=2026-12-15')
            ->assertOk()
            ->assertJson(['invoice_number' => 'INV-2612-0001']);

        $this->actingAs($admin)
            ->get('/invoices?source=Booking.com')
            ->assertOk()
            ->assertSee('Due Guest')
            ->assertDontSee('Cash Paid Guest');

        $this->actingAs($admin)
            ->get('/account-transfers')
            ->assertOk()
            ->assertSee('DEP-101');
    }
}
