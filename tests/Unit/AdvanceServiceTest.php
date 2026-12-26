<?php

namespace Tests\Unit;

use App\Models\Advance;
use App\Models\GstRate;
use App\Services\AdvanceService;
use App\Services\ZohoBooksService;
use PHPUnit\Framework\TestCase;

class AdvanceServiceTest extends TestCase
{
    public function test_compute_gst_breakdown_for_5_percent_inclusive_amounts(): void
    {
        $service = new AdvanceService($this->createMock(ZohoBooksService::class));
        $gst5 = new GstRate(['name' => 'GST 5%', 'rate_percentage' => 5]);

        $exact = $service->computeGstBreakdown(1050.00, $gst5);
        $this->assertSame(1000.00, $exact['taxable_amount']);
        $this->assertSame(50.00, $exact['gst_amount']);

        $roundFiveK = $service->computeGstBreakdown(5000.00, $gst5);
        $this->assertSame(4761.90, $roundFiveK['taxable_amount']);
        $this->assertSame(238.10, $roundFiveK['gst_amount']);
    }

    public function test_compute_gst_breakdown_for_exempt_or_null_rate(): void
    {
        $service = new AdvanceService($this->createMock(ZohoBooksService::class));

        $nullRate = $service->computeGstBreakdown(1000.00, null);
        $this->assertSame(1000.00, $nullRate['taxable_amount']);
        $this->assertSame(0.0, $nullRate['gst_amount']);

        $zeroRate = $service->computeGstBreakdown(2500.50, new GstRate(['name' => 'Exempt', 'rate_percentage' => 0]));
        $this->assertSame(2500.50, $zeroRate['taxable_amount']);
        $this->assertSame(0.0, $zeroRate['gst_amount']);
    }

    public function test_whatsapp_phone_formats_indian_mobile_numbers(): void
    {
        $tenDigit = new Advance(['guest_phone' => '98765 43210']);
        $this->assertSame('919876543210', $tenDigit->whatsappPhone());

        $withCountry = new Advance(['guest_phone' => '+91 98765-43210']);
        $this->assertSame('919876543210', $withCountry->whatsappPhone());

        $empty = new Advance(['guest_phone' => '']);
        $empty->setRelation('client', null);
        $this->assertNull($empty->whatsappPhone());
    }
}
