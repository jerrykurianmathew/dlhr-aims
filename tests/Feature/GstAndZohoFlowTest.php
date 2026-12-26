<?php

namespace Tests\Feature;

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
}
