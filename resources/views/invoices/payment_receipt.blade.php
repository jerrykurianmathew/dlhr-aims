<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payment Receipt - {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; margin: 0; padding: 20px; color: #333; }
        .header { text-align: center; margin-bottom: 40px; border-bottom: 2px solid #ddd; padding-bottom: 20px; }
        .header h1 { margin: 0; font-size: 28px; color: #222; }
        .header p { margin: 5px 0 0; color: #666; font-size: 14px; }
        
        .receipt-info { width: 100%; margin-bottom: 40px; }
        .receipt-info td { vertical-align: top; }
        .info-block { border: 1px solid #ddd; border-radius: 4px; padding: 15px; background: #fdfdfd; }
        
        .details-table { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
        .details-table th, .details-table td { padding: 12px; border-bottom: 1px solid #eee; text-align: left; }
        .details-table th { background: #f9f9f9; font-weight: 600; color: #555; }
        .text-right { text-align: right !important; }
        
        .amount-highlight { font-size: 24px; font-weight: bold; color: #222; margin-top: 10px; }
        
        .footer { position: fixed; bottom: 20px; left: 0; width: 100%; text-align: center; font-size: 11px; color: #999; border-top: 1px solid #eee; padding-top: 10px; }
    </style>
</head>
<body>

    <div class="header">
        @php $logo = \App\Models\Setting::get('property_logo', 'images/logo.png'); @endphp
        @if(file_exists(public_path($logo)))
            <img src="{{ public_path($logo) }}" style="height: 60px; margin-bottom: 10px;">
        @endif
        <h1>{{ \App\Models\Setting::get('property_name', 'Dream Land Hill Resort') }}</h1>
        <p>{{ \App\Models\Setting::get('property_address', 'Munnar, Kerala') }}</p>
    </div>

    <table class="receipt-info">
        <tr>
            <td style="width: 50%; padding-right: 15px;">
                <div class="info-block">
                    <h3 style="margin-top:0; color:#555; font-size:14px; text-transform:uppercase;">Received From:</h3>
                    <strong>{{ $invoice->client?->name ?? $invoice->client_name ?? 'Guest' }}</strong><br>
                    @if($invoice->client?->company_name){{ $invoice->client->company_name }}<br>@endif
                    @if($invoice->client?->phone)Phone: {{ $invoice->client->phone }}<br>@endif
                    @if($invoice->client?->email)Email: {{ $invoice->client->email }}@endif
                </div>
            </td>
            <td style="width: 50%; padding-left: 15px;">
                <div class="info-block">
                    <h3 style="margin-top:0; color:#555; font-size:14px; text-transform:uppercase;">Receipt Details:</h3>
                    <table style="width:100%; border-collapse:collapse">
                        <tr>
                            <td style="padding:4px 0"><strong>Receipt No:</strong></td>
                            <td class="text-right">RCPT-{{ str_pad($payment->id, 5, '0', STR_PAD_LEFT) }}</td>
                        </tr>
                        <tr>
                            <td style="padding:4px 0"><strong>Date:</strong></td>
                            <td class="text-right">{{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}</td>
                        </tr>
                        <tr>
                            <td style="padding:4px 0"><strong>Payment Method:</strong></td>
                            <td class="text-right">{{ $payment->account->name ?? 'N/A' }}</td>
                        </tr>
                        <tr>
                            <td style="padding:4px 0"><strong>Related Invoice:</strong></td>
                            <td class="text-right">{{ $invoice->invoice_number }}</td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <h2 style="font-size: 16px; margin-bottom: 10px; color:#444">Payment Information</h2>
    <table class="details-table">
        <thead>
            <tr>
                <th>Description</th>
                <th class="text-right">Amount (INR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    Payment towards Invoice {{ $invoice->invoice_number }}
                    @if($payment->notes)
                        <br><span style="font-size: 12px; color: #666;">Notes: {{ $payment->notes }}</span>
                    @endif
                </td>
                <td class="text-right" style="vertical-align: middle; font-weight: 500;">
                    {{ number_format($payment->amount, 2) }}
                </td>
            </tr>
        </tbody>
    </table>

    <div style="float: right; text-align: right; margin-top: 20px; padding: 20px; background: #fdfdfd; border: 1px solid #eee; border-radius: 4px; min-width: 250px;">
        <div style="font-size: 14px; color: #666; margin-bottom: 5px;">Total Amount Received</div>
        <div class="amount-highlight">&#8377;{{ number_format($payment->amount, 2) }}</div>
    </div>
    <div style="clear: both;"></div>

    <div class="footer">
        This is a computer-generated receipt and does not require a physical signature.<br>
        Thank you for your business!
    </div>

</body>
</html>
