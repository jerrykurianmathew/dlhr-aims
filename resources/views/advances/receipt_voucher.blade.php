<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Receipt Voucher - {{ $advance->receipt_number ?: 'ADV-' . $advance->id }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; margin: 0; padding: 20px; color: #333; font-size: 13px; }
        .header { text-align: center; margin-bottom: 30px; border-bottom: 2px solid #ddd; padding-bottom: 18px; }
        .header h1 { margin: 0; font-size: 24px; color: #222; }
        .header p { margin: 4px 0 0; color: #666; font-size: 12px; }
        .doc-title { margin-top: 10px; font-size: 15px; font-weight: bold; letter-spacing: 0.08em; text-transform: uppercase; color: #333; }

        .info-grid { width: 100%; margin-bottom: 28px; border-collapse: collapse; }
        .info-grid td { vertical-align: top; width: 50%; }
        .info-block { border: 1px solid #ddd; border-radius: 4px; padding: 14px; background: #fdfdfd; }
        .info-block h3 { margin: 0 0 8px 0; color: #555; font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; }

        .details-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
        .details-table th, .details-table td { padding: 10px 12px; border-bottom: 1px solid #eee; text-align: left; }
        .details-table th { background: #f5f5f5; font-weight: 600; color: #444; font-size: 12px; }
        .text-right { text-align: right !important; }

        .totals-table { width: 320px; float: right; border-collapse: collapse; margin-top: 8px; }
        .totals-table td { padding: 6px 10px; border-bottom: 1px solid #eee; }
        .totals-table .grand-total td { font-size: 15px; font-weight: bold; border-top: 2px solid #333; border-bottom: 2px solid #333; background: #fafafa; }

        .note { margin-top: 28px; font-size: 11px; color: #666; border-top: 1px dashed #ddd; padding-top: 10px; }
        .footer { position: fixed; bottom: 20px; left: 0; width: 100%; text-align: center; font-size: 11px; color: #999; border-top: 1px solid #eee; padding-top: 10px; }
    </style>
</head>
<body>
    @php
        $logo = \App\Models\Setting::get('property_logo', 'images/logo.png');
        $propertyGst = \App\Models\Setting::get('property_gst');
        $voucherNo = $advance->receipt_number ?: 'ADV-' . str_pad((string) $advance->id, 4, '0', STR_PAD_LEFT);
        $taxable = $advance->taxable_amount !== null ? (float) $advance->taxable_amount : (float) $advance->amount;
        $gst = $advance->gst_amount !== null ? (float) $advance->gst_amount : 0.0;
        $ratePct = $advance->gstRate ? (float) $advance->gstRate->rate_percentage : 0.0;
        $cgst = round($gst / 2, 2);
        $sgst = round($gst - $cgst, 2);
        $roomNumbers = $advance->rooms->pluck('room_number')->filter()->implode(', ');
    @endphp

    <div class="header">
        @if(file_exists(public_path($logo)))
            <img src="{{ public_path($logo) }}" style="height: 55px; margin-bottom: 8px;">
        @endif
        <h1>{{ \App\Models\Setting::get('property_name', 'Dream Land Hill Resort') }}</h1>
        <p>{{ \App\Models\Setting::get('property_address', 'Munnar, Kerala') }}</p>
        @if($propertyGst)
            <p><strong>GSTIN:</strong> {{ $propertyGst }}</p>
        @endif
        <div class="doc-title">Receipt Voucher (Advance Payment)</div>
    </div>

    <table class="info-grid">
        <tr>
            <td style="padding-right: 12px;">
                <div class="info-block">
                    <h3>Received From</h3>
                    <strong>{{ $advance->customer_name }}</strong><br>
                    @if($advance->client?->company_name){{ $advance->client->company_name }}<br>@endif
                    @if($advance->client?->address){{ $advance->client->address }}<br>@endif
                    @if($advance->guest_phone)Phone: {{ $advance->guest_phone }}<br>@elseif($advance->client?->phone)Phone: {{ $advance->client->phone }}<br>@endif
                    @if($advance->client?->email)Email: {{ $advance->client->email }}<br>@endif
                    @if($advance->client?->gst_number)<strong>GSTIN:</strong> {{ $advance->client->gst_number }}@endif
                </div>
            </td>
            <td style="padding-left: 12px;">
                <div class="info-block">
                    <h3>Voucher Details</h3>
                    <table style="width:100%; border-collapse:collapse;">
                        <tr>
                            <td style="padding:3px 0"><strong>Voucher No:</strong></td>
                            <td class="text-right">{{ $voucherNo }}</td>
                        </tr>
                        <tr>
                            <td style="padding:3px 0"><strong>Receipt Date:</strong></td>
                            <td class="text-right">{{ \Carbon\Carbon::parse($advance->date)->format('d M Y') }}</td>
                        </tr>
                        @if($advance->booking_date)
                        <tr>
                            <td style="padding:3px 0"><strong>Check-in Date:</strong></td>
                            <td class="text-right">{{ \Carbon\Carbon::parse($advance->booking_date)->format('d M Y') }}</td>
                        </tr>
                        @endif
                        @if($advance->check_out_date)
                        <tr>
                            <td style="padding:3px 0"><strong>Check-out Date:</strong></td>
                            <td class="text-right">{{ \Carbon\Carbon::parse($advance->check_out_date)->format('d M Y') }}</td>
                        </tr>
                        @endif
                        <tr>
                            <td style="padding:3px 0"><strong>Payment Mode:</strong></td>
                            <td class="text-right">{{ $advance->paymentMethod->name ?? 'N/A' }}</td>
                        </tr>
                        @if($advance->source)
                        <tr>
                            <td style="padding:3px 0"><strong>Source:</strong></td>
                            <td class="text-right">{{ $advance->source }}</td>
                        </tr>
                        @endif
                        @if($advance->invoice)
                        <tr>
                            <td style="padding:3px 0"><strong>Adjusted Against:</strong></td>
                            <td class="text-right">{{ $advance->invoice->invoice_number }}</td>
                        </tr>
                        @endif
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <table class="details-table">
        <thead>
            <tr>
                <th>Description</th>
                <th>SAC</th>
                <th class="text-right">Taxable Value</th>
                <th class="text-right">GST ({{ rtrim(rtrim(number_format($ratePct, 2), '0'), '.') }}%)</th>
                <th class="text-right">Total (INR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    Advance received towards room booking
                    @if($roomNumbers !== '')
                        <br><span style="font-size:11px; color:#666;">Room(s): {{ $roomNumbers }}</span>
                    @endif
                </td>
                <td>996311</td>
                <td class="text-right">{{ number_format($taxable, 2) }}</td>
                <td class="text-right">{{ number_format($gst, 2) }}</td>
                <td class="text-right"><strong>{{ number_format($advance->amount, 2) }}</strong></td>
            </tr>
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td style="color:#666;">Taxable Value</td>
            <td class="text-right">&#8377;{{ number_format($taxable, 2) }}</td>
        </tr>
        @if($gst > 0)
        <tr>
            <td style="color:#666;">CGST ({{ rtrim(rtrim(number_format($ratePct / 2, 2), '0'), '.') }}%)</td>
            <td class="text-right">&#8377;{{ number_format($cgst, 2) }}</td>
        </tr>
        <tr>
            <td style="color:#666;">SGST ({{ rtrim(rtrim(number_format($ratePct / 2, 2), '0'), '.') }}%)</td>
            <td class="text-right">&#8377;{{ number_format($sgst, 2) }}</td>
        </tr>
        @endif
        <tr class="grand-total">
            <td>Total Advance Received</td>
            <td class="text-right">&#8377;{{ number_format($advance->amount, 2) }}</td>
        </tr>
    </table>
    <div style="clear: both;"></div>

    <div style="margin-top: 16px; font-size: 12px;">
        <strong>Amount in Words:</strong>
        <span style="color:#555;">{{ \App\Support\IndianMoney::toWords((float) $advance->amount) }}</span>
    </div>

    <div class="note">
        Issued under Section 31(3)(d) &amp; Section 13(2) of the CGST Act, 2017. This advance amount (inclusive of applicable GST) will be adjusted against the final Tax Invoice issued at checkout.
    </div>

    <div class="footer">
        This is a computer-generated Receipt Voucher and does not require a physical signature.
    </div>
</body>
</html>
