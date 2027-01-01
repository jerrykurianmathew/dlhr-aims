<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Invoices</h1>
        </div>
        @if(auth()->user()?->canWriteOperations())
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            <button id="delete-selected-btn" onclick="submitBulkDelete()" style="display:none; padding:8px 14px; background:oklch(0.6 0.15 20); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; letter-spacing:0.01em; border-radius:2px;">Delete Selected</button>
            <a href="{{ route('invoices.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; text-decoration:none" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New invoice</a>
        </div>
        @endif
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <form method="GET" action="{{ route('invoices.index') }}" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; background:var(--bg-card); border:1px solid var(--border-color); padding:14px 16px; border-radius:2px">
            <div style="display:flex; flex-direction:column; gap:4px; flex:1; min-width:190px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Search</label>
                <input type="text" name="search" value="{{ $search ?? request('search') }}" placeholder="Invoice no or client name..." style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
            </div>
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Payment</label>
                <select name="status" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    <option value="">All</option>
                    <option value="paid" {{ ($statusFilter ?? request('status')) === 'paid' ? 'selected' : '' }}>Paid</option>
                    <option value="unpaid" {{ ($statusFilter ?? request('status')) === 'unpaid' ? 'selected' : '' }}>Balance Due</option>
                    <option value="cancelled" {{ ($statusFilter ?? request('status')) === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Source</label>
                <select name="source" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    <option value="">All Channels</option>
                    @foreach(\App\Support\IndianMoney::BOOKING_SOURCES as $src)
                        <option value="{{ $src }}" {{ ($sourceFilter ?? request('source')) === $src ? 'selected' : '' }}>{{ $src }}</option>
                    @endforeach
                    <option value="__unspecified" {{ ($sourceFilter ?? request('source')) === '__unspecified' ? 'selected' : '' }}>Unspecified</option>
                </select>
            </div>
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Zoho</label>
                <select name="zoho_status" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    <option value="">All</option>
                    <option value="synced" {{ ($zohoStatus ?? request('zoho_status')) === 'synced' ? 'selected' : '' }}>Synced</option>
                    <option value="unlinked" {{ ($zohoStatus ?? request('zoho_status')) === 'unlinked' ? 'selected' : '' }}>Unlinked</option>
                    <option value="failed" {{ ($zohoStatus ?? request('zoho_status')) === 'failed' ? 'selected' : '' }}>Failed</option>
                </select>
            </div>
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">From</label>
                <input type="date" name="start_date" value="{{ $startDate ?? request('start_date') }}" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
            </div>
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">To</label>
                <input type="date" name="end_date" value="{{ $endDate ?? request('end_date') }}" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
            </div>
            <button type="submit" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); border:none; font-size:13px; font-weight:500; cursor:pointer; border-radius:2px">Filter</button>
            @if(request()->filled('search') || request()->filled('status') || request()->filled('source') || request()->filled('zoho_status') || request()->filled('start_date') || request()->filled('end_date'))
                <a href="{{ route('invoices.index') }}" style="padding:8px 10px; font-size:12.5px; color:var(--text-muted); text-decoration:none">Reset</a>
            @endif
        </form>

        <div style="border:1px solid var(--border-color); background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13.5px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        @if(auth()->user()?->canWriteOperations())
                            <th style="width:40px; padding:12px 16px;"><input type="checkbox" id="select-all" onclick="toggleAll(this)"></th>
                        @endif
                        <x-sortable-header column="invoice_number" title="Invoice No" />
                        <x-sortable-header column="invoice_date" title="Date" defaultDirection="desc" :isDefault="true" />
                        <x-sortable-header column="client" title="Client" />
                        <x-sortable-header column="total_amount" title="Total Amount" defaultDirection="desc" />
                        <x-sortable-header column="balance" title="Balance" defaultDirection="desc" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        @php $isCancelledInv = $invoice->isCancelled(); @endphp
                        <tr style="border-bottom:1px solid var(--border-color); {{ $isCancelledInv ? 'opacity:0.65;' : '' }}" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
                            @if(auth()->user()?->canWriteOperations())
                                <td style="padding:12px 16px;"><input type="checkbox" class="row-checkbox" value="{{ $invoice->id }}" onclick="toggleRow()"></td>
                            @endif
                            <td style="padding:12px 16px; font-weight:500; font-family:'IBM Plex Mono',monospace; color:var(--accent); white-space:nowrap">
                                <a href="{{ route('invoices.show', $invoice) }}" style="text-decoration:{{ $isCancelledInv ? 'line-through' : 'none' }}">{{ $invoice->invoice_number }}</a>
                                @if($isCancelledInv)
                                    <span class="aims-pill" style="margin-left:6px; padding:1px 6px; font-family:'IBM Plex Sans',sans-serif; font-size:10px; background:var(--badge-danger-bg); color:var(--badge-danger-fg)">Cancelled</span>
                                @else
                                @php
                                    $hasUnappliedAdv = $invoice->advances->contains(fn ($a) => empty($a->zoho_applied_at));
                                    $hasAdvError = $invoice->advances->contains(fn ($a) => !empty($a->zoho_sync_error));
                                @endphp
                                @if($invoice->zoho_sync_error || $hasAdvError)
                                    <span class="aims-pill" title="{{ $invoice->zoho_sync_error ?: 'Advance sync error' }}" style="margin-left:6px; padding:1px 6px; font-family:'IBM Plex Sans',sans-serif; font-size:10px; background:var(--badge-danger-bg); color:var(--badge-danger-fg)">Zoho !</span>
                                @elseif($invoice->zoho_invoice_id && $hasUnappliedAdv)
                                    <span class="aims-pill" title="Advance credit not yet applied in Zoho Books" style="margin-left:6px; padding:1px 6px; font-family:'IBM Plex Sans',sans-serif; font-size:10px; background:var(--badge-warn-bg); color:var(--badge-warn-fg)">Zoho ⏳</span>
                                @elseif($invoice->zoho_invoice_id)
                                    <span class="aims-pill" title="Synced to Zoho Books (ID: {{ $invoice->zoho_invoice_id }})" style="margin-left:6px; padding:1px 6px; font-family:'IBM Plex Sans',sans-serif; font-size:10px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Zoho ✓</span>
                                @endif
                                @endif
                            </td>
                            <td style="padding:12px 16px; font-variant-numeric:tabular-nums; white-space:nowrap">{{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d/m/Y') }}</td>
                            <td style="padding:12px 16px;">{{ $invoice->client?->name ?? $invoice->client_name ?? '-' }}</td>
                            <td style="padding:12px 16px; font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums; font-weight:600; white-space:nowrap">{{ number_format($invoice->total_amount, 2) }}</td>
                            <td style="padding:12px 16px; font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums; white-space:nowrap; color:{{ $isCancelledInv ? 'var(--text-muted)' : ($invoice->balance_due > 0 ? 'var(--color-negative)' : 'var(--accent)') }}">{{ $isCancelledInv ? 'Cancelled' : number_format($invoice->balance_due, 2) }}</td>
                            <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                                <a href="{{ route('invoices.show', $invoice) }}" style="font-size:12px; color:var(--accent); margin-right:10px">View</a>
                                <a href="{{ route('invoices.download', $invoice) }}" style="font-size:12px; color:var(--accent); margin-right:10px">PDF</a>
                                @if(auth()->user()?->canWriteOperations() && !$isCancelledInv)
                                    <a href="{{ route('invoices.edit', $invoice) }}" style="font-size:12px; color:var(--accent); margin-right:10px">Edit</a>
                                    <form action="{{ route('invoices.destroy', $invoice) }}" method="POST" style="display:inline" onsubmit="return confirm('Delete this invoice permanently? Tip: use Cancel/Void on the invoice view page to keep GSTR-1 Table 13 serial numbers continuous.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" style="font-size:12px; color:oklch(0.6 0.15 20); background:transparent; border:none; padding:0; cursor:pointer">Delete</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" style="padding:32px 16px; text-align:center; color:var(--text-muted)">No invoices found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        @if ($invoices->hasPages())
            <div style="margin-top:10px">
                {{ $invoices->links() }}
            </div>
        @endif
        
        <form id="bulk-delete-form" action="{{ route('invoices.bulk-delete') }}" method="POST" style="display:none">
            @csrf
        </form>

        <script>
            function toggleAll(source) {
                const checkboxes = document.querySelectorAll('.row-checkbox');
                checkboxes.forEach(cb => cb.checked = source.checked);
                updateDeleteButton();
            }
            
            function toggleRow() {
                const allChecked = Array.from(document.querySelectorAll('.row-checkbox')).every(cb => cb.checked);
                document.getElementById('select-all').checked = allChecked;
                updateDeleteButton();
            }
            
            function updateDeleteButton() {
                const anyChecked = Array.from(document.querySelectorAll('.row-checkbox')).some(cb => cb.checked);
                document.getElementById('delete-selected-btn').style.display = anyChecked ? 'inline-block' : 'none';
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
