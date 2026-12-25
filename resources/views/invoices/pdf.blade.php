<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 14px;
            color: #333;
            line-height: 1.4;
            margin: 0;
            padding: 20px;
        }
        .header {
            width: 100%;
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .header td {
            vertical-align: top;
        }
        .logo {
            max-height: 120px;
            max-width: 280px;
            object-fit: contain;
        }
        .company-info {
            padding-left: 15px;
        }
        .company-info h1 {
            margin: 0;
            font-size: 22px;
            color: #1a202c;
            font-family: 'Source Serif 4', Georgia, serif;
            white-space: nowrap;
        }
        .company-info p {
            margin: 4px 0 0;
            font-size: 12px;
            color: #666;
            line-height: 1.5;
        }
        .invoice-info {
            text-align: right;
            white-space: nowrap;
        }
        .invoice-info .title {
            font-size: 24px;
            font-weight: 300;
            color: #777;
            text-transform: uppercase;
        }
        .billing-container {
            width: 100%;
            margin-bottom: 30px;
        }
        .billing-container td {
            vertical-align: top;
            width: 50%;
        }
        .bill-to h4 {
            margin: 0 0 8px 0;
            font-size: 11px;
            color: #777;
            text-transform: uppercase;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        .items-table th {
            text-align: left;
            padding: 10px;
            border-bottom: 1px solid #4a4a4a;
            font-size: 12px;
        }
        .items-table td {
            padding: 10px;
            border-bottom: 1px solid #eee;
            font-size: 13px;
        }
        .text-right {
            text-align: right !important;
        }
        .text-center {
            text-align: center !important;
        }
        .totals-table {
            width: 300px;
            float: right;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 6px 12px;
        }
        .grand-total {
            font-weight: bold;
            font-size: 16px;
            border-top: 1px solid #eee;
            border-bottom: 1px solid #eee;
        }
        .balance-due {
            font-weight: bold;
            background-color: #f5f5f5;
        }
        .notes {
            margin-top: 40px;
            clear: both;
            font-size: 12px;
        }
        .footer {
            margin-top: 60px;
            text-align: center;
            font-size: 11px;
            color: #777;
            border-top: 1px solid #eee;
            padding-top: 20px;
        }
    </style>
</head>
<body>

    <table class="header">
        <tr>
            <td style="width: 15%">
                @php $logo = \App\Models\Setting::get('property_logo', 'images/logo.png'); @endphp
                @if($logo && file_exists(public_path($logo)))
                    <img src="{{ public_path($logo) }}" class="logo">
                @endif
            </td>
            <td style="width: 50%" class="company-info">
                <h1>{{ \App\Models\Setting::get('property_name', 'Dream Land Hill Residency') }}</h1>
                @php $address = \App\Models\Setting::get('property_address'); @endphp
                @if($address)
                    <p>{!! nl2br(e($address)) !!}</p>
                @else
                    <p>Munnar, Kerala</p>
                @endif
                @php 
                    $phone = \App\Models\Setting::get('property_phone');
                    $email = \App\Models\Setting::get('property_email');
                    $gst = \App\Models\Setting::get('property_gst');
                @endphp
                @if($phone || $email || $gst)
                    <p>
                        @if($phone)Phone: {{ $phone }}@endif
                        @if($email)<br>Email: {{ $email }}@endif
                        @if($gst)<br><strong>GSTIN: {{ $gst }}</strong>@endif
                    </p>
                @endif
            </td>
            <td style="width: 35%" class="invoice-info">
                <div class="title">INVOICE</div>
                <table style="float: right; margin-top: 8px; border-collapse: collapse;" cellpadding="0" cellspacing="0">
                    <tr>
                        <td style="text-align: right; padding-bottom: 3px;"><strong>Inv&nbsp;No:</strong></td>
                        <td style="text-align: right; padding-bottom: 3px; padding-left: 6px; white-space: nowrap;">{{ $invoice->invoice_number }}</td>
                    </tr>
                    <tr>
                        <td style="text-align: right; padding-bottom: 3px;"><strong>Date:</strong></td>
                        <td style="text-align: right; padding-bottom: 3px; padding-left: 6px; white-space: nowrap;">{{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}</td>
                    </tr>
                    @if($invoice->check_in_date)
                    <tr>
                        <td style="text-align: right; padding-bottom: 3px;"><strong>Check-in:</strong></td>
                        <td style="text-align: right; padding-bottom: 3px; padding-left: 6px; white-space: nowrap;">{{ \Carbon\Carbon::parse($invoice->check_in_date)->format('d M Y') }}</td>
                    </tr>
                    @endif
                    @if($invoice->check_out_date)
                    <tr>
                        <td style="text-align: right; padding-bottom: 3px;"><strong>Check-out:</strong></td>
                        <td style="text-align: right; padding-bottom: 3px; padding-left: 6px; white-space: nowrap;">{{ \Carbon\Carbon::parse($invoice->check_out_date)->format('d M Y') }}</td>
                    </tr>
                    @endif
                </table>
                <div style="clear: both;"></div>
            </td>
        </tr>
    </table>

    <table class="billing-container">
        <tr>
            <td class="bill-to">
                <h4>Billed To:</h4>
                <strong>{{ $invoice->client?->name ?? $invoice->client_name ?? 'Guest' }}</strong><br>
                @if($invoice->client?->company_name){{ $invoice->client->company_name }}<br>@endif
                @if($invoice->client?->address){!! nl2br(e($invoice->client->address)) !!}<br>@endif
                @if($invoice->client?->phone)Phone: {{ $invoice->client->phone }}<br>@endif
                @if($invoice->client?->email)Email: {{ $invoice->client->email }}@endif
            </td>
            <td class="text-right">
                @if($invoice->client?->gst_number)
                    <h4 style="margin: 0 0 8px 0; font-size: 11px; color: #777; text-transform: uppercase;">Client GSTIN:</h4>
                    <strong>{{ $invoice->client->gst_number }}</strong>
                @endif
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="text-center">Nights</th>
                <th class="text-right">Rate</th>
                <th class="text-right">Discount</th>
                <th class="text-right">Taxable</th>
                <th class="text-right">GST</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>
                        <strong>Room {{ $item->room?->room_number ?? 'N/A' }}</strong><br>
                        <span style="font-size: 11px; color: #666;">{{ $item->room?->room_type ?? 'General' }}</span>
                    </td>
                    <td class="text-center">{{ $item->nights }}</td>
                    <td class="text-right">{{ number_format($item->base_rate, 2) }}</td>
                    <td class="text-right">
                        @if($item->discount_value > 0)
                            @if($item->discount_type == 'percentage')
                                {{ $item->discount_value }}%
                            @else
                                {{ number_format($item->discount_value, 2) }}
                            @endif
                        @else
                            -
                        @endif
                    </td>
                    <td class="text-right">{{ number_format($item->amount, 2) }}</td>
                    <td class="text-right">
                        {{ number_format($item->cgst + $item->sgst, 2) }}<br>
                        <span style="font-size: 10px; color: #666;">{{ $item->gstRate->rate_percentage ?? 0 }}%</span>
                    </td>
                    <td class="text-right"><strong>{{ number_format($item->total, 2) }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-table">
        <tr>
            <td style="color: #666;">Total Taxable Value</td>
            <td class="text-right">{{ number_format($invoice->taxable_amount, 2) }}</td>
        </tr>
        <tr>
            <td style="color: #666;">Total GST Amount</td>
            <td class="text-right">{{ number_format($invoice->gst_amount, 2) }}</td>
        </tr>
        @if($invoice->adjustment != 0)
        <tr>
            <td style="color: #666;">Adjustment</td>
            <td class="text-right">{{ number_format($invoice->adjustment, 2) }}</td>
        </tr>
        @endif
        <tr class="grand-total">
            <td>Grand Total</td>
            <td class="text-right">{{ number_format($invoice->total_amount, 2) }}</td>
        </tr>
        @if($invoice->advance_paid > 0)
        <tr>
            <td style="color: #666;">
                Less: Advance Received
                @if($invoice->advances->isNotEmpty())
                    <br><span style="font-size: 9.5px; color: #888;">
                        {{ $invoice->advances->map(fn ($adv) => ($adv->receipt_number ?: 'ADV-' . $adv->id) . ' · ' . \Carbon\Carbon::parse($adv->date)->format('d M Y'))->implode(', ') }}
                    </span>
                @endif
            </td>
            <td class="text-right">- {{ number_format($invoice->advance_paid, 2) }}</td>
        </tr>
        @endif

        @if($invoice->split_payment_amount > 0)
        <tr>
            <td style="color: #666;">Split Payment @if($invoice->payment_date) on {{ \Carbon\Carbon::parse($invoice->payment_date)->format('d M Y') }} @endif</td>
            <td class="text-right">- {{ number_format($invoice->split_payment_amount, 2) }}</td>
        </tr>
        @endif
        @if($invoice->payment_amount > 0)
        <tr>
            <td style="color: #666;">Payment @if($invoice->payment_date) on {{ \Carbon\Carbon::parse($invoice->payment_date)->format('d M Y') }} @endif</td>
            <td class="text-right">- {{ number_format($invoice->payment_amount, 2) }}</td>
        </tr>
        @endif

        @foreach($invoice->payments as $payment)
        <tr>
            <td style="color: #666;">
                Payment on {{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}
            </td>
            <td class="text-right">- {{ number_format($payment->amount, 2) }}</td>
        </tr>
        @endforeach

        <tr class="balance-due">
            <td>Balance Due</td>
            <td class="text-right">{{ number_format($invoice->balance_due, 2) }}</td>
        </tr>
    </table>

    <div style="clear: both;"></div>

    @if($invoice->customer_notes)
    <div class="notes">
        <strong>Notes / Terms:</strong><br>
        <div style="color: #666;">{!! nl2br(e($invoice->customer_notes)) !!}</div>
    </div>
    @endif

    <div class="footer">
        This is a computer-generated invoice and does not require a physical signature.
    </div>

</body>
</html>
