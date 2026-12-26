<?php

namespace Tests\Unit;

use App\Models\Advance;
use App\Models\GstRate;
use App\Services\AdvanceService;
use App\Services\ZohoBooksService;
use App\Support\IndianMoney;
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

    public function test_indian_money_to_words_and_interstate_and_upi_qr(): void
    {
        $this->assertSame('Rupees Zero Only', IndianMoney::toWords(0.0));
        $this->assertSame('Rupees One Lakh Twenty Three Thousand Four Hundred Fifty Six and Seventy Five Paise Only', IndianMoney::toWords(123456.75));
        $this->assertSame('Rupees One Crore Only', IndianMoney::toWords(10000000.0));

        $this->assertFalse(IndianMoney::isInterState('32ABCDE1234F1Z5'));
        $this->assertFalse(IndianMoney::isInterState(null));
        $this->assertFalse(IndianMoney::isInterState(''));
        $this->assertTrue(IndianMoney::isInterState('29ABCDE1234F1Z5'));
        $this->assertTrue(IndianMoney::isInterState('27ABCDE1234F1Z5'));

        $qr = IndianMoney::upiQrDataUri('resort@upi', 'Dream Land Hill Residency', 2100.00, 'INV-2612-0001');
        $this->assertNotNull($qr);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $qr);
        $this->assertNull(IndianMoney::upiQrDataUri('', 'Resort', 100.0));
        $this->assertNull(IndianMoney::upiQrDataUri('resort@upi', 'Resort', 0.0));
    }
}
