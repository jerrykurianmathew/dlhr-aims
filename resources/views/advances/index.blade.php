<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Advances & Bookings</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            <a href="{{ route('bookings.calendar') }}" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">Room Calendar</a>
            @if(auth()->user()?->canWriteOperations())
                <button id="delete-selected-btn" onclick="submitBulkDelete()" style="display:none; padding:8px 14px; background:oklch(0.6 0.15 20); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; letter-spacing:0.01em; border-radius:2px;">Delete Selected</button>
                <a href="{{ route('advances.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New Advance</a>
            @endif
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px" x-data="{ cancelModalOpen: false, cancelAction: '', cancelLabel: '', cancelHasZoho: false }">
        <!-- Search and filters -->
        <form method="GET" action="{{ route('advances.index') }}" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap">
            <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Search customer, voucher #, phone, or room..." style="width:300px; max-width:100%; padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
            <select name="status" onchange="this.form.submit()" style="padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                <option value="">All Statuses</option>
                <option value="active" {{ ($statusFilter ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="consumed" {{ ($statusFilter ?? '') === 'consumed' ? 'selected' : '' }}>Consumed</option>
                <option value="cancelled" {{ ($statusFilter ?? '') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                <option value="zoho_pending" {{ ($statusFilter ?? '') === 'zoho_pending' ? 'selected' : '' }}>Zoho Pending</option>
                <option value="zoho_failed" {{ ($statusFilter ?? '') === 'zoho_failed' ? 'selected' : '' }}>Zoho Failed</option>
            </select>
            <select name="source" onchange="this.form.submit()" style="padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                <option value="">All Channels</option>
                @foreach(\App\Support\IndianMoney::BOOKING_SOURCES as $src)
                    <option value="{{ $src }}" {{ ($sourceFilter ?? '') === $src ? 'selected' : '' }}>{{ $src }}</option>
                @endforeach
                <option value="__unspecified" {{ ($sourceFilter ?? '') === '__unspecified' ? 'selected' : '' }}>Unspecified</option>
            </select>
            <button type="submit" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); font-size:13px; font-weight:500; cursor:pointer; border-radius:2px">Search</button>
            @if(($search ?? '') !== '' || ($statusFilter ?? '') !== '' || ($sourceFilter ?? '') !== '')
                <a href="{{ route('advances.index') }}" style="font-size:12.5px; color:var(--text-muted); text-decoration:none">Reset</a>
            @endif
        </form>

        <!-- Table -->
        <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        @if(auth()->user()?->canWriteOperations())
                            <th style="width:40px; padding:12px 16px;"><input type="checkbox" id="select-all" onclick="toggleAll(this)"></th>
                        @endif
                        <x-sortable-header column="date" title="Voucher & Paid Date" defaultDirection="desc" :isDefault="true" />
                        <x-sortable-header column="booking_date" title="Booked Date" defaultDirection="desc" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Room</th>
                        <x-sortable-header column="customer_name" title="Customer" />
                        <x-sortable-header column="amount" title="Amount & GST" align="right" defaultDirection="desc" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Zoho</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; text-align:right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($advances as $advance)
                    @php
                        $isCancelled = ($advance->status ?? 'active') === 'cancelled';
                        $waPhone = $advance->whatsappPhone();
                        $publicPdfUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('advances.receipt.public', now()->addDays(30), ['advance' => $advance->id]);
                        $waText = "Receipt Voucher " . ($advance->receipt_number ?: 'ADV-' . $advance->id) . " for ₹" . number_format($advance->amount, 2) . " received towards Room(s) " . $advance->roomNumbersLabel() . ". Download PDF: " . $publicPdfUrl;
                    @endphp
                    <tr style="border-bottom:1px solid var(--border-color); {{ $isCancelled ? 'opacity:0.65' : '' }}" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
                        @if(auth()->user()?->canWriteOperations())
                            <td style="padding:12px 16px;"><input type="checkbox" class="row-checkbox" value="{{ $advance->id }}" onclick="toggleRow()"></td>
                        @endif
                        <td style="padding:12px 16px; white-space:nowrap">
                            @if($advance->receipt_number)
                                <div style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; font-weight:600; color:var(--accent)">{{ $advance->receipt_number }}</div>
                            @endif
                            <div>Paid: {{ \Carbon\Carbon::parse($advance->date)->format('d M Y') }}</div>
                        </td>
                        <td style="padding:12px 16px; white-space:nowrap">
                            <div>{{ $advance->booking_date ? \Carbon\Carbon::parse($advance->booking_date)->format('d M Y') : '-' }}</div>
                            @if($advance->check_out_date)
                                <div style="font-size:11px; color:var(--text-muted)">Out: {{ \Carbon\Carbon::parse($advance->check_out_date)->format('d M Y') }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 16px">
                            <span style="display:inline-block; padding:2px 8px; border-radius:12px; background:var(--border-light); font-size:11px; font-weight:500">
                                Rooms: {{ $advance->roomNumbersLabel() }}
                            </span>
                        </td>
                        <td style="padding:12px 16px; font-weight:500">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                                <span>{{ $advance->customer_name }}</span>
                                @if($isCancelled)
                                    <span style="padding:2px 6px; border-radius:10px; background:oklch(0.94 0.05 20); color:oklch(0.45 0.16 20); font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.02em">Cancelled</span>
                                @elseif($advance->is_consumed)
                                    <span style="padding:2px 6px; border-radius:10px; background:#e8f5e9; color:#2e7d32; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.02em">Consumed</span>
                                @else
                                    <span style="padding:2px 6px; border-radius:10px; background:#e3f2fd; color:#1565c0; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.02em">Active</span>
                                @endif
                            </div>
                            @if($advance->guest_phone)
                                <div style="font-size:11px; color:var(--text-muted); font-weight:400; margin-top:2px">{{ $advance->guest_phone }}</div>
                            @endif
                            @if($advance->client)
                                <div style="font-size:11px; color:var(--text-muted); font-weight:400; margin-top:2px">Client: {{ $advance->client->name }}</div>
                            @endif
                            @if($advance->invoice)
                                <div style="font-size:11px; color:var(--text-muted); font-weight:400; margin-top:2px">
                                    Applied to <a href="{{ route('invoices.show', $advance->invoice) }}" style="color:var(--accent); text-decoration:none">{{ $advance->invoice->invoice_number }}</a>
                                </div>
                            @endif
                        </td>
                        <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                            <div style="font-weight:500; font-variant-numeric:tabular-nums; color:var(--accent); font-size:14px">₹{{ number_format($advance->amount, 2) }}</div>
                            @if($advance->gst_amount > 0)
                                <div style="font-size:11px; color:var(--text-muted); font-variant-numeric:tabular-nums">
                                    ₹{{ number_format($advance->taxable_amount, 2) }} + ₹{{ number_format($advance->gst_amount, 2) }} GST ({{ rtrim(rtrim(number_format($advance->gstRate->rate_percentage ?? 0, 2), '0'), '.') }}%)
                                </div>
                            @endif
                            @if($advance->paymentMethod)
                                <div style="font-size:11px; color:var(--text-muted); margin-top:2px">{{ $advance->paymentMethod->name }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 16px; white-space:nowrap">
                            @if(!empty($advance->zoho_applied_at))
                                <span title="Applied to invoice in Zoho (Payment ID: {{ $advance->zoho_payment_id }})" style="display:inline-block; padding:2px 8px; border-radius:12px; font-size:11px; font-weight:600; background:oklch(0.92 0.06 155); color:oklch(0.38 0.12 155)">Applied</span>
                            @elseif(!empty($advance->zoho_payment_id))
                                <span title="Customer Advance synced (Payment ID: {{ $advance->zoho_payment_id }})" style="display:inline-block; padding:2px 8px; border-radius:12px; font-size:11px; font-weight:600; background:oklch(0.93 0.04 230); color:oklch(0.4 0.12 240)">Synced</span>
                            @elseif(!empty($advance->zoho_sync_error))
                                <div style="display:flex; align-items:center; gap:6px">
                                    <span title="{{ $advance->zoho_sync_error }}" style="display:inline-block; padding:2px 8px; border-radius:12px; font-size:11px; font-weight:600; background:oklch(0.94 0.05 20); color:oklch(0.45 0.16 20)">Failed</span>
                                    @if(($zohoConfigured ?? false) && auth()->user()?->canWriteOperations() && !$isCancelled)
                                        <form action="{{ route('advances.sync-zoho', $advance) }}" method="POST" style="margin:0">
                                            @csrf
                                            <button type="submit" style="padding:2px 8px; font-size:11px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer">Retry</button>
                                        </form>
                                    @endif
                                </div>
                            @elseif(($zohoConfigured ?? false) && auth()->user()?->canWriteOperations() && !$isCancelled)
                                <form action="{{ route('advances.sync-zoho', $advance) }}" method="POST" style="margin:0">
                                    @csrf
                                    <button type="submit" style="padding:2px 8px; font-size:11px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer">Sync</button>
                                </form>
                            @else
                                <span style="font-size:12px; color:var(--text-muted)">-</span>
                            @endif
                        </td>
                        <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                            <div style="display:flex; gap:10px; justify-content:flex-end; align-items:center">
                                @if(auth()->user()?->canWriteOperations() && !$advance->is_consumed && !$isCancelled)
                                    <a href="{{ route('invoices.create', ['advance_id' => $advance->id]) }}" style="padding:3px 8px; background:var(--accent); color:white; text-decoration:none; font-size:11.5px; font-weight:500; border-radius:2px">Invoice</a>
                                @endif
                                <a href="{{ route('advances.receipt', $advance) }}" style="color:var(--accent); text-decoration:none; font-size:12px">PDF</a>
                                <a href="https://wa.me/{{ $waPhone ?? '' }}?text={{ urlencode($waText) }}" target="_blank" rel="noopener" style="color:oklch(0.42 0.14 150); text-decoration:none; font-size:12px" title="Share Receipt Voucher on WhatsApp">WhatsApp</a>
                                @if(auth()->user()?->canWriteOperations())
                                    <a href="{{ route('advances.edit', $advance) }}" style="color:var(--text-muted); text-decoration:none; font-size:12px">Edit</a>
                                    @if(!$advance->is_consumed && !$isCancelled)
                                        <button type="button" @click="cancelAction = '{{ route('advances.cancel', $advance) }}'; cancelLabel = '{{ addslashes(($advance->receipt_number ?: 'ADV-' . $advance->id) . ' (' . $advance->customer_name . ')') }}'; cancelHasZoho = {{ !empty($advance->zoho_payment_id) ? 'true' : 'false' }}; cancelModalOpen = true" style="color:oklch(0.5 0.14 55); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Cancel</button>
                                    @endif
                                    <form action="{{ route('advances.destroy', $advance) }}" method="POST" onsubmit="return confirm('{{ !empty($advance->zoho_payment_id) ? 'Delete this advance? Note: Zoho payment ' . $advance->zoho_payment_id . ' will remain in Zoho Books unless you remove it there.' : 'Delete this advance?' }}');" style="margin:0">
                                        @csrf @method('DELETE')
                                        <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="{{ auth()->user()?->canWriteOperations() ? 8 : 7 }}" style="padding:32px 16px; text-align:center; color:var(--text-muted)">
                            No advances found. <a href="{{ route('advances.create') }}" style="color:var(--accent); text-decoration:none">Record one now</a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($advances->hasPages())
            <div style="margin-top:10px">
                {{ $advances->links() }}
            </div>
        @endif

        <!-- Cancel Advance Modal -->
        <div x-show="cancelModalOpen" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center; padding:16px" :style="cancelModalOpen ? 'display:flex' : 'display:none'">
            <div style="background:var(--bg-card); padding:24px; border-radius:4px; max-width:440px; width:100%; border:1px solid var(--border-color)">
                <h3 style="margin:0 0 8px 0; font-family:'Source Serif 4',serif; font-size:18px">Cancel Booking Advance</h3>
                <p style="margin:0 0 16px 0; font-size:13px; color:var(--text-muted)">Mark <strong x-text="cancelLabel"></strong> as cancelled (excluded from active bookings, calendar, and GST 11A).</p>
                <form :action="cancelAction" method="POST" style="display:flex; flex-direction:column; gap:14px">
                    @csrf
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Reason / Refund Note</label>
                        <input type="text" name="reason" placeholder="e.g. Guest cancelled, refunded via UPI" style="padding:8px 10px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main); font-size:13px">
                    </div>
                    <label x-show="cancelHasZoho" style="display:flex; align-items:flex-start; gap:8px; font-size:12px; color:oklch(0.45 0.14 20); cursor:pointer">
                        <input type="checkbox" name="delete_in_zoho" value="1" checked style="margin-top:2px">
                        <span>Also delete the synced Customer Advance in Zoho Books (only if GST for that month has not been filed).</span>
                    </label>
                    <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:6px">
                        <button type="button" @click="cancelModalOpen = false" style="padding:7px 14px; background:transparent; border:1px solid var(--border-color); color:var(--text-main); border-radius:2px; cursor:pointer; font-size:12.5px">Close</button>
                        <button type="submit" style="padding:7px 14px; background:oklch(0.55 0.15 20); color:white; border:none; border-radius:2px; cursor:pointer; font-size:12.5px; font-weight:500">Confirm Cancel</button>
                    </div>
                </form>
            </div>
        </div>

        <form id="bulk-delete-form" action="{{ route('advances.bulk-delete') }}" method="POST" style="display:none">
            @csrf
        </form>

        <script>
            function toggleAll(source) {
                const checkboxes = document.querySelectorAll('.row-checkbox');
                checkboxes.forEach(cb => cb.checked = source.checked);
                updateDeleteButton();
            }

            function toggleRow() {
                const checkboxes = Array.from(document.querySelectorAll('.row-checkbox'));
                const allChecked = checkboxes.length > 0 && checkboxes.every(cb => cb.checked);
                const selectAll = document.getElementById('select-all');
                if (selectAll) selectAll.checked = allChecked;
                updateDeleteButton();
            }

            function updateDeleteButton() {
                const anyChecked = Array.from(document.querySelectorAll('.row-checkbox')).some(cb => cb.checked);
                const btn = document.getElementById('delete-selected-btn');
                if (btn) btn.style.display = anyChecked ? 'inline-block' : 'none';
            }

            function submitBulkDelete() {
                if (!confirm('Are you sure you want to delete the selected items?')) return;

                const form = document.getElementById('bulk-delete-form');
                form.innerHTML = '@csrf';

                const checked = document.querySelectorAll('.row-checkbox:checked');
                checked.forEach(cb => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = cb.value;
                    form.appendChild(input);
                });

                form.submit();
            }
        </script>
    </div>
</x-app-layout>
