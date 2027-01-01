<x-app-layout>
    <style>
        .print-only { display: none; }
        @media print {
            .print-only { display: table-row !important; }
            .invoice-scroll-wrap { overflow: visible !important; margin: 0 !important; padding: 0 !important; }
        }
    </style>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0" class="noprint">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('invoices.index') }}">Invoices</a> / View
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Invoice {{ $invoice->invoice_number }}</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap" class="noprint">
            @if(auth()->user()?->canWriteOperations() && !$invoice->isCancelled())
                @php
                    $zohoHasUnsyncedInitial = ((float) ($invoice->payment_amount ?? 0) > 0 && empty($invoice->zoho_payment_id));
                    $zohoHasUnsyncedSplit = ((float) ($invoice->split_payment_amount ?? 0) > 0 && empty($invoice->zoho_split_payment_id));
                    $zohoHasUnsyncedSub = $invoice->payments->contains(fn ($p) => (float) $p->amount > 0 && empty($p->zoho_payment_id));
                    $zohoHasUnappliedAdvance = $invoice->advances->contains(fn ($a) => (float) $a->amount > 0 && empty($a->zoho_applied_at));
                    $zohoNeedsSync = empty($invoice->zoho_invoice_id) || !empty($invoice->zoho_sync_error) || $zohoHasUnsyncedInitial || $zohoHasUnsyncedSplit || $zohoHasUnsyncedSub || $zohoHasUnappliedAdvance;
                    $zohoBtnLabel = !empty($invoice->zoho_sync_error)
                        ? 'Retry Zoho Sync'
                        : (empty($invoice->zoho_invoice_id)
                            ? 'Sync to Zoho'
                            : ($zohoNeedsSync ? 'Sync Payments to Zoho' : 'Synced to Zoho ✓'));
                @endphp
                <form action="{{ route('invoices.sync-zoho', $invoice) }}" method="POST" style="display:inline; margin:0">
                    @csrf
                    <button type="submit" style="padding:8px 14px; background:{{ !empty($invoice->zoho_sync_error) ? 'oklch(0.6 0.15 20)' : ($zohoNeedsSync ? 'var(--bg-button)' : 'oklch(0.92 0.06 155)') }}; color:{{ !empty($invoice->zoho_sync_error) ? 'white' : ($zohoNeedsSync ? 'var(--text-main)' : 'var(--accent)') }}; border:1px solid {{ !empty($invoice->zoho_sync_error) ? 'oklch(0.6 0.15 20)' : 'var(--border-color)' }}; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px">{{ $zohoBtnLabel }}</button>
                </form>
                <a href="{{ route('invoices.create') }}" style="padding:8px 14px; background:var(--accent); color:white; text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--accent-hover)'" onmouseout="this.style.background='var(--accent)'">+ New Invoice</a>
                <a href="{{ route('invoices.edit', $invoice) }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Edit Invoice</a>
            @endif
            @php
                $invWaPhone = $invoice->whatsappPhone();
                $invPublicUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('invoices.pdf.public', now()->addDays(30), ['invoice' => $invoice->id]);
                $invWaText = "Invoice " . $invoice->invoice_number . " for ₹" . number_format($invoice->total_amount, 2) . " from " . \App\Models\Setting::get('property_name', 'Dream Land Hill Residency') . ". Download PDF: " . $invPublicUrl;
            @endphp
            <a href="{{ route('invoices.download', $invoice) }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Download PDF</a>
            <a href="https://wa.me/{{ $invWaPhone ?? '' }}?text={{ urlencode($invWaText) }}" target="_blank" rel="noopener" style="padding:8px 14px; background:oklch(0.5 0.14 150); color:white; text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">WhatsApp</a>
            <button onclick="window.print()" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--bg-button-hover)'" onmouseout="this.style.background='var(--bg-button)'">Print</button>
            @if(auth()->user()?->canWriteOperations() && !$invoice->isCancelled())
                <button type="button" onclick="document.getElementById('cancelInvoiceModal').style.display='flex'" style="padding:8px 14px; background:transparent; color:oklch(0.52 0.16 20); border:1px solid oklch(0.6 0.15 20 / 0.4); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px">Cancel / Void</button>
            @endif
        </div>
    </x-slot>

    @if($invoice->isCancelled())
    <div style="max-width:800px; margin:0 auto 16px; padding:12px 16px; background:oklch(0.95 0.05 20); border:1px solid oklch(0.7 0.14 20 / 0.6); color:oklch(0.38 0.15 20); font-size:13px; border-radius:2px">
        <strong>INVOICE CANCELLED / VOIDED</strong>
        @if($invoice->cancelled_at) on {{ \Carbon\Carbon::parse($invoice->cancelled_at)->format('d M Y, h:i A') }}@endif
        @if($invoice->cancel_reason) — {{ $invoice->cancel_reason }}@endif
        <div style="font-size:11.5px; margin-top:2px; opacity:0.85">Serial number is preserved in GSTR-1 Table 13 as Cancelled. Excluded from P&amp;L, GST liability, and open receivables.</div>
    </div>
    @endif

    @if($invoice->zoho_invoice_id || $invoice->zoho_sync_error)
    <div style="max-width:800px; margin:0 auto 16px; padding:12px 16px; background:var(--bg-card); border:1px solid {{ $invoice->zoho_sync_error ? 'oklch(0.6 0.15 20 / 0.5)' : 'var(--border-color)' }}; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; font-size:12.5px" class="noprint break-words">
        <div class="min-w-0 max-w-full">
            @if($invoice->zoho_sync_error)
                <strong style="color:oklch(0.6 0.15 20)">Zoho Books Sync Error:</strong>
                <span style="color:var(--text-muted)">{{ $invoice->zoho_sync_error }}</span>
            @else
                <strong style="color:var(--accent)">Zoho Books Synced</strong>
                <span style="color:var(--text-muted); margin-left:6px">
                    ID: <code class="break-all" style="font-family:'IBM Plex Mono',monospace">{{ $invoice->zoho_invoice_id }}</code>
                    @if($invoice->zoho_synced_at) · {{ \Carbon\Carbon::parse($invoice->zoho_synced_at)->format('d M Y, h:i A') }} @endif
                </span>
            @endif
        </div>
    </div>
    @endif

    <div class="p-4 sm:p-8 md:p-10" style="max-width:800px; margin:0 auto; background:var(--bg-card); box-shadow:0 1px 3px rgba(0,0,0,0.1)">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:justify-between gap-5 border-b-2 border-[var(--border-color)] pb-5 mb-6">
            <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-5 min-w-0">
                @php $logo = \App\Models\Setting::get('property_logo', 'images/logo.png'); @endphp
                <img src="{{ asset($logo) }}" alt="Logo" class="h-16 sm:h-24 w-auto max-w-[160px] sm:max-w-[220px] object-contain self-start sm:self-auto theme-logo noprint">
                <!-- Fallback for print (so it doesn't get inverted when printing in dark mode) -->
                <img src="{{ asset($logo) }}" alt="Logo" style="height:120px; max-width:220px; object-fit:contain; display:none" class="print-only">
                <div class="flex flex-col gap-1 min-w-0">
                    <h2 class="m-0 font-['Source_Serif_4',serif] text-xl sm:text-2xl font-bold leading-tight break-words">{{ \App\Models\Setting::get('property_name', 'Dream Land Hill Resort') }}</h2>
                    @php $address = \App\Models\Setting::get('property_address'); @endphp
                    @if($address)
                        <div class="break-words" style="font-size:12px; color:var(--text-muted); line-height:1.4; white-space:pre-line">{{ $address }}</div>
                    @else
                        <div class="break-words" style="font-size:12px; color:var(--text-muted); line-height:1.4">Munnar, Kerala</div>
                    @endif
                    @php 
                        $phone = \App\Models\Setting::get('property_phone');
                        $email = \App\Models\Setting::get('property_email');
                    @endphp
                    @if($phone || $email)
                        <div class="break-words" style="font-size:12px; color:var(--text-muted); line-height:1.4">
                            @if($phone) Phone: {{ $phone }} @endif
                            @if($phone && $email) | @endif
                            @if($email) Email: {{ $email }} @endif
                        </div>
                    @endif
                    @php $gst = \App\Models\Setting::get('property_gst'); @endphp
                    @if($gst)
                        <div class="break-words" style="font-size:12px; font-weight:600; margin-top:2px">GSTIN: {{ $gst }}</div>
                    @endif
                </div>
            </div>
            <div class="text-left sm:text-right shrink-0 border-t sm:border-t-0 border-[var(--border-color)] pt-3 sm:pt-0">
                <div style="font-size:24px; font-weight:300; letter-spacing:0.05em; color:var(--text-muted); text-transform:uppercase">Invoice</div>
                <div style="margin-top:8px; display:flex; flex-direction:column; gap:4px; font-size:13px">
                    <div><strong>Inv No:</strong> {{ $invoice->invoice_number }}</div>
                    <div><strong>Date:</strong> {{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}</div>
                    @if($invoice->check_in_date)
                        <div><strong>Check-in:</strong> {{ \Carbon\Carbon::parse($invoice->check_in_date)->format('d M Y') }}</div>
                    @endif
                    @if($invoice->check_out_date)
                        <div><strong>Check-out:</strong> {{ \Carbon\Carbon::parse($invoice->check_out_date)->format('d M Y') }}</div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Client Info -->
        <div class="flex flex-col sm:flex-row sm:justify-between gap-4 mb-6 text-sm">
            <div class="flex-1 min-w-0 break-words">
                <div style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:8px; letter-spacing:0.05em">Billed To:</div>
                <div style="font-weight:600; font-size:15px; margin-bottom:4px">{{ $invoice->client?->name ?? $invoice->client_name ?? 'Guest' }}</div>
                @if($invoice->client?->company_name) <div>{{ $invoice->client->company_name }}</div> @endif
                @if($invoice->client?->address) <div style="white-space:pre-wrap; color:var(--text-muted)">{{ $invoice->client->address }}</div> @endif
                @if($invoice->client?->phone) <div>Phone: {{ $invoice->client->phone }}</div> @endif
                @if($invoice->client?->email) <div>Email: {{ $invoice->client->email }}</div> @endif
            </div>
            <div class="sm:flex-1 text-left sm:text-right min-w-0 break-words">
                @if($invoice->client?->gst_number)
                    <div style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:8px; letter-spacing:0.05em">Client GSTIN:</div>
                    <div style="font-family:'IBM Plex Mono',monospace; font-weight:500">{{ $invoice->client->gst_number }}</div>
                @endif
            </div>
        </div>

        <!-- Items Table -->
        <div class="invoice-scroll-wrap overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 mb-7">
            <table style="width:100%; min-width:540px; border-collapse:collapse; font-size:13.5px">
                <thead>
                    <tr style="border-bottom:1px solid var(--text-main)">
                        <th style="padding:10px 12px; text-align:left; font-weight:600">Description</th>
                        <th style="padding:10px 12px; text-align:center; font-weight:600; white-space:nowrap">Nights / Qty</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Rate</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Discount</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Taxable</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">GST</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->items as $item)
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:12px">
                                <div style="font-weight:500">{{ $item->displayTitle() }}</div>
                                <div style="font-size:12px; color:var(--text-muted)">{{ $item->displaySubtitle() }}</div>
                            </td>
                            <td style="padding:12px; text-align:center; white-space:nowrap">{{ $item->nights }}</td>
                            <td style="padding:12px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($item->base_rate, 2) }}</td>
                            <td style="padding:12px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">
                                @if($item->discount_value > 0)
                                    @if($item->discount_type == 'percentage')
                                        {{ $item->discount_value }}%
                                    @else
                                        ₹{{ number_format($item->discount_value, 2) }}
                                    @endif
                                @else
                                    -
                                @endif
                            </td>
                            <td style="padding:12px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($item->amount, 2) }}</td>
                            <td style="padding:12px; text-align:right; white-space:nowrap">
                                @if((float) ($item->igst ?? 0) > 0)
                                    <div style="font-variant-numeric:tabular-nums">₹{{ number_format($item->igst, 2) }}</div>
                                    <div style="font-size:11px; color:var(--text-muted)">IGST {{ $item->gstRate->rate_percentage ?? 0 }}%</div>
                                @else
                                    <div style="font-variant-numeric:tabular-nums">₹{{ number_format($item->cgst + $item->sgst, 2) }}</div>
                                    <div style="font-size:11px; color:var(--text-muted)">{{ $item->gstRate->rate_percentage ?? 0 }}%</div>
                                @endif
                            </td>
                            <td style="padding:12px; text-align:right; font-variant-numeric:tabular-nums; font-weight:500; white-space:nowrap">₹{{ number_format($item->total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Totals -->
        <div class="flex flex-col-reverse sm:flex-row sm:justify-between gap-6 items-stretch sm:items-start">
            <div class="flex-1 min-w-0 text-[12.5px] flex flex-col gap-3 break-words">
                <div>
                    <div style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); letter-spacing:0.04em">Amount in Words</div>
                    <div style="margin-top:3px; color:var(--text-main); font-style:italic">{{ \App\Support\IndianMoney::toWords((float) $invoice->total_amount) }}</div>
                </div>
                @if($invoice->source)
                    <div style="font-size:12px; color:var(--text-muted)">Booking Source: <strong style="color:var(--text-main)">{{ $invoice->source }}</strong></div>
                @endif
                @php
                    $showUpi = (string) \App\Models\Setting::get('property_upi_id', '');
                    $showBankName = (string) \App\Models\Setting::get('property_bank_name', '');
                    $showBankAcct = (string) \App\Models\Setting::get('property_bank_account', '');
                    $showBankIfsc = (string) \App\Models\Setting::get('property_bank_ifsc', '');
                @endphp
                @if($showUpi !== '' || $showBankName !== '' || $showBankAcct !== '' || $showBankIfsc !== '')
                    <div style="padding:10px 12px; border:1px solid var(--border-color); background:var(--bg-app); font-size:12px; line-height:1.5; border-radius:2px">
                        <div style="font-weight:600; margin-bottom:2px">Bank / UPI Details</div>
                        @if($showBankName !== '') <div>Bank: {{ $showBankName }}</div> @endif
                        @if($showBankAcct !== '') <div>A/C: {{ $showBankAcct }}</div> @endif
                        @if($showBankIfsc !== '') <div>IFSC: {{ $showBankIfsc }}</div> @endif
                        @if($showUpi !== '') <div>UPI: <span style="font-family:'IBM Plex Mono',monospace">{{ $showUpi }}</span></div> @endif
                    </div>
                @endif
            </div>
            <table class="w-full sm:w-[300px] shrink-0 border-collapse text-sm">
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">Total Taxable Value</td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->taxable_amount, 2) }}</td>
                </tr>
                @if((float) ($invoice->igst_amount ?? 0) > 0)
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">IGST Amount</td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->igst_amount, 2) }}</td>
                </tr>
                @else
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">CGST Amount</td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->items->sum('cgst'), 2) }}</td>
                </tr>
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">SGST Amount</td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->items->sum('sgst'), 2) }}</td>
                </tr>
                @endif
                @if($invoice->adjustment != 0)
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">Adjustment</td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->adjustment, 2) }}</td>
                </tr>
                @endif
                <tr style="border-top:1px solid var(--border-color); border-bottom:1px solid var(--border-color)">
                    <td style="padding:10px 12px; font-weight:600; font-size:16px">Grand Total</td>
                    <td style="padding:10px 12px; text-align:right; font-weight:600; font-size:16px; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->total_amount, 2) }}</td>
                </tr>
                @if($invoice->advance_paid > 0)
                <tr>
                    <td style="padding:6px 12px; color:var(--text-muted)">
                        Less: Advance Received
                        @if($invoice->advances->isNotEmpty())
                            <div style="font-size:11px; opacity:0.8">
                                {{ $invoice->advances->map(fn ($adv) => ($adv->receipt_number ?: 'ADV-' . $adv->id) . ' · ' . \Carbon\Carbon::parse($adv->date)->format('d M Y'))->implode(', ') }}
                            </div>
                        @endif
                    </td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">- ₹{{ number_format($invoice->advance_paid, 2) }}</td>
                </tr>
                @endif

                <tr class="print-only" style="background:var(--hover-bg)">
                    <td style="padding:10px 12px; font-weight:600; color:var(--text-main)">Balance Due</td>
                    <td style="padding:10px 12px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->total_amount - $invoice->advance_paid, 2) }}</td>
                </tr>

                @if($invoice->split_payment_amount > 0)
                <tr class="noprint">
                    <td style="padding:6px 12px; color:var(--text-muted)">
                        Split Payment @if($invoice->payment_date) on {{ \Carbon\Carbon::parse($invoice->payment_date)->format('d M Y') }} @endif @if($invoice->split_payment_method_id) ({{ \App\Models\Account::find($invoice->split_payment_method_id)->name ?? '' }}) @endif
                    </td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">- ₹{{ number_format($invoice->split_payment_amount, 2) }}</td>
                </tr>
                @endif
                @if($invoice->payment_amount > 0)
                <tr class="noprint">
                    <td style="padding:6px 12px; color:var(--text-muted)">
                        Payment @if($invoice->payment_date) on {{ \Carbon\Carbon::parse($invoice->payment_date)->format('d M Y') }} @endif @if($invoice->payment_method_id) ({{ \App\Models\Account::find($invoice->payment_method_id)->name ?? '' }}) @endif
                    </td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">- ₹{{ number_format($invoice->payment_amount, 2) }}</td>
                </tr>
                @endif

                @foreach($invoice->payments as $payment)
                <tr class="noprint">
                    <td style="padding:6px 12px; color:var(--text-muted)">
                        Payment on {{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}
                        @if($payment->account) ({{ $payment->account->name }}) @endif
                    </td>
                    <td style="padding:6px 12px; text-align:right; font-variant-numeric:tabular-nums">- ₹{{ number_format($payment->amount, 2) }}</td>
                </tr>
                @endforeach

                <tr class="noprint" style="background:var(--hover-bg)">
                    <td style="padding:10px 12px; font-weight:600; color:var(--text-main)">Balance Due (After Payments)</td>
                    <td style="padding:10px 12px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">₹{{ number_format($invoice->balance_due, 2) }}</td>
                </tr>
            </table>
        </div>

        @if($invoice->customer_notes)
        <div class="mt-8 sm:mt-10 text-[13px] break-words">
            <div style="font-weight:600; margin-bottom:4px">Notes / Terms:</div>
            <div style="color:var(--text-muted); white-space:pre-wrap">{{ $invoice->customer_notes }}</div>
        </div>
        @endif

        <div class="mt-10 sm:mt-14 text-center text-xs text-[var(--text-muted)] border-t border-[var(--border-color)] pt-5">
            This is a computer-generated invoice and does not require a physical signature.
        </div>
    </div>

    <!-- Payments Section -->
    <div class="noprint p-4 sm:p-8 md:p-10 mt-6 sm:mt-10" style="max-width:800px; margin-left:auto; margin-right:auto; background:var(--bg-card); box-shadow:0 1px 3px rgba(0,0,0,0.1)">
        <div class="flex justify-between items-center flex-wrap gap-3 mb-5">
            <h2 style="margin:0; font-family:'Source Serif 4',serif; font-size:20px; font-weight:600">Payment History</h2>
            @if(auth()->user()?->canWriteOperations() && !$invoice->isCancelled())
                <button onclick="document.getElementById('addPaymentModal').style.display='flex'" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); border:none; font-size:12.5px; font-weight:500; cursor:pointer; border-radius:2px">Add Payment</button>
            @endif
        </div>

        @if($invoice->advances->count() > 0)
        <div style="margin-bottom:24px">
            <h3 style="margin:0 0 10px 0; font-size:13px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted)">Applied Booking Advances (Receipt Vouchers)</h3>
            <div class="overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0">
                <table style="width:100%; min-width:480px; border-collapse:collapse; font-size:13.5px">
                    <thead>
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <th style="padding:8px 12px; text-align:left; font-weight:600">Voucher &amp; Date</th>
                            <th style="padding:8px 12px; text-align:left; font-weight:600">Method</th>
                            <th style="padding:8px 12px; text-align:left; font-weight:600">Zoho</th>
                            <th style="padding:8px 12px; text-align:right; font-weight:600; white-space:nowrap">Amount</th>
                            <th style="padding:8px 12px; text-align:right; font-weight:600; white-space:nowrap">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoice->advances as $adv)
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:10px 12px">
                                <span style="font-family:'IBM Plex Mono',monospace; font-size:12px; color:var(--accent)">{{ $adv->receipt_number ?: 'ADV-' . $adv->id }}</span>
                                <div style="font-size:12px; color:var(--text-muted)">{{ \Carbon\Carbon::parse($adv->date)->format('d M Y') }}@if($adv->gst_amount > 0) · incl. ₹{{ number_format($adv->gst_amount, 2) }} GST @endif</div>
                            </td>
                            <td style="padding:10px 12px">{{ $adv->paymentMethod->name ?? 'N/A' }}</td>
                            <td style="padding:10px 12px">
                                @if(!empty($adv->zoho_applied_at))
                                    <span style="padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; background:oklch(0.92 0.06 155); color:oklch(0.38 0.12 155)">Applied</span>
                                @elseif(!empty($adv->zoho_payment_id))
                                    <span style="padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; background:oklch(0.93 0.04 230); color:oklch(0.4 0.12 240)">Synced</span>
                                @elseif(!empty($adv->zoho_sync_error))
                                    <span title="{{ $adv->zoho_sync_error }}" style="padding:2px 8px; border-radius:10px; font-size:11px; font-weight:600; background:oklch(0.94 0.05 20); color:oklch(0.45 0.16 20)">Failed</span>
                                @else
                                    <span style="font-size:12px; color:var(--text-muted)">Pending</span>
                                @endif
                            </td>
                            <td style="padding:10px 12px; text-align:right; font-variant-numeric:tabular-nums; font-weight:500; white-space:nowrap">₹{{ number_format($adv->amount, 2) }}</td>
                            <td style="padding:10px 12px; text-align:right; white-space:nowrap">
                                <a href="{{ route('advances.receipt', $adv) }}" style="color:var(--text-main); text-decoration:none; font-size:12px">Voucher PDF</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        @if($invoice->payments->count() > 0)
        <div class="overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0">
            <table style="width:100%; min-width:480px; border-collapse:collapse; font-size:13.5px">
                <thead>
                    <tr style="border-bottom:1px solid var(--text-main)">
                        <th style="padding:10px 12px; text-align:left; font-weight:600; white-space:nowrap">Date</th>
                        <th style="padding:10px 12px; text-align:left; font-weight:600">Method</th>
                        <th style="padding:10px 12px; text-align:left; font-weight:600">Notes</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Amount</th>
                        <th style="padding:10px 12px; text-align:right; font-weight:600; white-space:nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->payments as $payment)
                    <tr style="border-bottom:1px solid var(--border-color)">
                        <td style="padding:12px; white-space:nowrap">{{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}</td>
                        <td style="padding:12px">{{ $payment->account->name ?? 'N/A' }}</td>
                        <td style="padding:12px">{{ $payment->notes }}</td>
                        <td style="padding:12px; text-align:right; font-variant-numeric:tabular-nums; font-weight:500; white-space:nowrap">₹{{ number_format($payment->amount, 2) }}</td>
                        <td style="padding:12px; text-align:right; white-space:nowrap">
                            <a href="{{ route('invoices.payments.receipt', [$invoice, $payment]) }}" style="margin-right:10px; color:var(--text-main); text-decoration:none; font-size:12px">Receipt PDF</a>
                            @if(auth()->user()?->canWriteOperations())
                                <form action="{{ route('invoices.payments.destroy', [$invoice, $payment]) }}" method="POST" onsubmit="return confirm('{{ !empty($payment->zoho_payment_id) ? 'Delete this payment? Note: Zoho payment ' . $payment->zoho_payment_id . ' will remain in Zoho Books unless deleted there.' : 'Delete this payment?' }}');" style="display:inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="background:none; border:none; color:oklch(0.6 0.15 20); font-size:12px; cursor:pointer">Delete</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div style="text-align:center; padding:20px; color:var(--text-muted); font-size:14px; border:1px dashed var(--border-color)">
            No additional payments recorded.
        </div>
        @endif
    </div>

    <!-- Cancel / Void Invoice Modal -->
    <div id="cancelInvoiceModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; padding:16px; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center" class="noprint">
        <div style="background:var(--bg-card); padding:24px; border-radius:4px; max-width:460px; width:100%; max-height:90vh; overflow-y:auto">
            <h3 style="margin-top:0; font-family:'Source Serif 4',serif; font-size:20px; margin-bottom:8px">Cancel / Void Invoice</h3>
            <p style="font-size:12.5px; color:var(--text-muted); margin-top:0; margin-bottom:16px">
                Preserves <strong>{{ $invoice->invoice_number }}</strong> for GSTR-1 Table 13 as Cancelled, releases any linked advances back to Active, and excludes it from P&amp;L and GST liability.
            </p>
            <form action="{{ route('invoices.cancel', $invoice) }}" method="POST">
                @csrf
                <div style="margin-bottom:14px">
                    <label style="display:block; margin-bottom:5px; font-weight:500; font-size:13px">Cancellation Reason</label>
                    <textarea name="reason" rows="2" placeholder="e.g. Duplicate bill, guest billing name change..." style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)"></textarea>
                </div>
                @if(!empty($invoice->zoho_invoice_id))
                    <label style="display:flex; align-items:flex-start; gap:8px; font-size:12.5px; margin-bottom:18px; cursor:pointer">
                        <input type="checkbox" name="void_in_zoho" value="1" checked style="margin-top:2px">
                        <span>Also void synced invoice (<code>{{ $invoice->zoho_invoice_id }}</code>) in Zoho Books</span>
                    </label>
                @endif
                <div style="display:flex; justify-content:flex-end; gap:10px">
                    <button type="button" onclick="document.getElementById('cancelInvoiceModal').style.display='none'" style="padding:8px 14px; background:transparent; border:1px solid var(--border-color); cursor:pointer; border-radius:2px; color:var(--text-main)">Keep Active</button>
                    <button type="submit" style="padding:8px 14px; background:oklch(0.52 0.16 20); color:white; border:none; cursor:pointer; border-radius:2px; font-weight:500">Confirm Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Add Payment Modal -->
    <div id="addPaymentModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; padding:16px; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center" class="noprint">
        <div style="background:var(--bg-card); padding:20px; border-radius:4px; max-width:500px; width:100%; max-height:90vh; overflow-y:auto">
            <h3 style="margin-top:0; font-family:'Source Serif 4',serif; font-size:20px; margin-bottom:20px">Add Payment</h3>
            <form action="{{ route('invoices.payments.store', $invoice) }}" method="POST">
                @csrf
                <div style="margin-bottom:15px">
                    <label style="display:block; margin-bottom:5px; font-weight:500; font-size:13px">Amount (₹)</label>
                    <input type="number" name="amount" step="0.01" min="0.01" value="{{ $invoice->balance_due }}" required style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                </div>
                <div style="margin-bottom:15px">
                    <label style="display:block; margin-bottom:5px; font-weight:500; font-size:13px">Date</label>
                    <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                </div>
                <div style="margin-bottom:15px">
                    <label style="display:block; margin-bottom:5px; font-weight:500; font-size:13px">Payment Method</label>
                    <select name="payment_method_id" style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="" style="background:var(--bg-card); color:var(--text-main)">Select Method</option>
                        @foreach(\App\Models\Account::all() as $account)
                            <option value="{{ $account->id }}" style="background:var(--bg-card); color:var(--text-main)">{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="margin-bottom:25px">
                    <label style="display:block; margin-bottom:5px; font-weight:500; font-size:13px">Notes</label>
                    <input type="text" name="notes" placeholder="Transaction ID, Cheque No, etc." style="width:100%; padding:8px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                </div>
                <div style="display:flex; justify-content:flex-end; gap:10px">
                    <button type="button" onclick="document.getElementById('addPaymentModal').style.display='none'" style="padding:8px 14px; background:transparent; border:1px solid var(--border-color); cursor:pointer; border-radius:2px; color:var(--text-main)">Cancel</button>
                    <button type="submit" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); border:none; cursor:pointer; border-radius:2px">Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
