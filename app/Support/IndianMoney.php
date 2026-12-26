<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

class IndianMoney
{
    public const BOOKING_SOURCES = [
        'Direct',
        'Walk-in',
        'Booking.com',
        'MakeMyTrip',
        'Agoda',
        'Goibibo',
        'Agent / Driver',
        'Other',
    ];

    private const ONES = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
        6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
        11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen',
        15 => 'Fifteen', 16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen',
        19 => 'Nineteen',
    ];

    private const TENS = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
    ];

    /**
     * Convert an INR amount to Indian English words (Crore / Lakh / Thousand / Hundred / Paise).
     */
    public static function toWords(float $amount): string
    {
        $amount = round(abs($amount), 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        if ($paise === 100) {
            $rupees++;
            $paise = 0;
        }

        if ($rupees === 0 && $paise === 0) {
            return 'Rupees Zero Only';
        }

        $parts = [];
        if ($rupees > 0) {
            $parts[] = 'Rupees ' . self::convertInteger($rupees);
        }
        if ($paise > 0) {
            $parts[] = ($rupees > 0 ? 'and ' : '') . self::convertInteger($paise) . ' Paise';
        }

        return trim(implode(' ', $parts)) . ' Only';
    }

    /**
     * Check whether a GSTIN represents an inter-state supply relative to Kerala (code 32).
     */
    public static function isInterState(?string $gstin, string $homeStateCode = '32'): bool
    {
        $trimmed = trim((string) $gstin);
        if (strlen($trimmed) < 2) {
            return false;
        }

        $code = substr($trimmed, 0, 2);

        return ctype_digit($code) && $code !== $homeStateCode;
    }

    /**
     * Generate a self-contained SVG data URI QR code for a UPI payment intent (no GD/Imagick or external HTTP).
     */
    public static function upiQrDataUri(string $upiId, string $payeeName, float $amount, string $note = ''): ?string
    {
        $upiId = trim($upiId);
        if ($upiId === '' || $amount <= 0) {
            return null;
        }

        $query = [
            'pa' => $upiId,
            'pn' => trim($payeeName) ?: 'Dream Land Hill Residency',
            'am' => number_format($amount, 2, '.', ''),
            'cu' => 'INR',
        ];
        if (trim($note) !== '') {
            $query['tn'] = substr(trim($note), 0, 50);
        }

        $upiUrl = 'upi://pay?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        try {
            $options = new QROptions([
                'outputInterface' => QRMarkupSVG::class,
                'outputBase64' => true,
                'eccLevel' => EccLevel::M,
                'addQuietzone' => true,
            ]);

            return (new QRCode($options))->render($upiUrl);
        } catch (Throwable) {
            return null;
        }
    }

    private static function convertInteger(int $num): string
    {
        $words = [];

        if ($num >= 10000000) {
            $crores = intdiv($num, 10000000);
            $words[] = self::convertInteger($crores) . ' Crore';
            $num %= 10000000;
        }

        if ($num >= 100000) {
            $lakhs = intdiv($num, 100000);
            $words[] = self::convertBelowThousand($lakhs) . ' Lakh';
            $num %= 100000;
        }

        if ($num >= 1000) {
            $thousands = intdiv($num, 1000);
            $words[] = self::convertBelowThousand($thousands) . ' Thousand';
            $num %= 1000;
        }

        if ($num > 0) {
            $words[] = self::convertBelowThousand($num);
        }

        return implode(' ', array_filter($words));
    }

    private static function convertBelowThousand(int $num): string
    {
        $words = [];

        if ($num >= 100) {
            $words[] = self::ONES[intdiv($num, 100)] . ' Hundred';
            $num %= 100;
        }

        if ($num >= 20) {
            $ten = self::TENS[intdiv($num, 10)];
            $one = self::ONES[$num % 10];
            $words[] = trim($ten . ' ' . $one);
        } elseif ($num > 0) {
            $words[] = self::ONES[$num];
        }

        return implode(' ', $words);
    }
}
