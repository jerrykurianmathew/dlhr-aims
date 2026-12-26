<?php

namespace Tests\Feature;

use App\Mcp\Servers\AimsServer;
use App\Mcp\Tools\CreateAdvancesTool;
use App\Mcp\Tools\UpdateInvoicesTool;
use App\Mcp\Tools\UpdateInvoiceTool;
use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\GstRate;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdvanceService;
use App\Services\BookingOverlapService;
use App\Services\InvoiceService;
use App\Services\ReportService;
use App\Services\ZohoBooksService;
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
}
