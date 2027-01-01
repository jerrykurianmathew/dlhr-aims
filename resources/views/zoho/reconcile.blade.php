<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Review</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Zoho Books Reconciliation</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            @if($zohoConfigured)
                <a href="{{ route('zoho.reconcile', ['month' => $month, 'compare' => 1]) }}" style="padding:8px 14px; background:var(--accent); color:white; text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">Run Live Compare</a>
                @if(auth()->user()?->canWriteOperations())
                    <form action="{{ route('zoho.link-all-matched') }}" method="POST" style="margin:0" onsubmit="return confirm('Bulk-link all exact-matched historical invoices for {{ $month }} to existing Zoho invoice IDs?');">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <button type="submit" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; cursor:pointer; border-radius:2px">Link All Exact Matches</button>
                    </form>
                    <form action="{{ route('zoho.mark-applied') }}" method="POST" style="margin:0" onsubmit="return confirm('Check Zoho Books for {{ $month }} advances with unused_amount = 0 and mark them as applied in AIMS?');">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <button type="submit" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; cursor:pointer; border-radius:2px">Mark Applied from Zoho</button>
                    </form>
                    <form action="{{ route('zoho.sync-pending') }}" method="POST" style="margin:0" onsubmit="return confirm('Attempt to sync up to 25 pending/failed advances, invoices, and expenses for {{ $month }} (on or after {{ $syncStartDate }}) to Zoho Books?');">
                        @csrf
                        <input type="hidden" name="month" value="{{ $month }}">
                        <button type="submit" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); border:none; font-size:12.5px; font-weight:500; cursor:pointer; border-radius:2px">Sync {{ $month }} Batch (max 25)</button>
                    </form>
                @endif
            @endif
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <!-- Month Picker -->
        <form method="GET" action="{{ route('zoho.reconcile') }}" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; background:var(--bg-card); border:1px solid var(--border-color); padding:14px 16px; border-radius:2px">
            <div style="display:flex; flex-direction:column; gap:4px">
                <label style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Month</label>
                <input type="month" name="month" value="{{ $month }}" style="padding:7px 10px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
            </div>
            <input type="hidden" name="compare" value="{{ request()->boolean('compare') ? '1' : '' }}">
            <button type="submit" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); font-size:13px; font-weight:500; cursor:pointer; border-radius:2px">Load Month</button>
            <span style="font-size:11.5px; color:var(--text-muted)">Counts &amp; batch sync ignore pre-<strong>{{ $syncStartDate }}</strong> legacy records.</span>
            @if(!$zohoConfigured)
                <span style="font-size:12.5px; color:var(--color-negative)">Zoho Books is not connected yet. Configure it in Settings &rarr; Zoho Books.</span>
            @endif
        </form>

        <!-- Pending & Failed Counts -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 18px; border-radius:2px">
                <div style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600">Advances</div>
                <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; margin-top:4px">{{ $pendingCounts['advances_pending'] }} pending</div>
                <div style="font-size:12px; color:{{ $pendingCounts['advances_failed'] > 0 ? 'var(--color-negative)' : 'var(--text-muted)' }}; margin-top:2px">{{ $pendingCounts['advances_failed'] }} failed</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 18px; border-radius:2px">
                <div style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600">Invoices</div>
                <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; margin-top:4px">{{ $pendingCounts['invoices_pending'] }} pending</div>
                <div style="font-size:12px; color:{{ $pendingCounts['invoices_failed'] > 0 ? 'var(--color-negative)' : 'var(--text-muted)' }}; margin-top:2px">{{ $pendingCounts['invoices_failed'] }} failed</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 18px; border-radius:2px">
                <div style="font-size:11px; text-transform:uppercase; color:var(--text-muted); font-weight:600">Expenses</div>
                <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; margin-top:4px">{{ $pendingCounts['expenses_pending'] }} pending</div>
                <div style="font-size:12px; color:{{ $pendingCounts['expenses_failed'] > 0 ? 'var(--color-negative)' : 'var(--text-muted)' }}; margin-top:2px">{{ $pendingCounts['expenses_failed'] }} failed</div>
            </div>
        </div>

        @if($reconcileError)
            <div style="padding:12px 16px; border:1px solid var(--alert-danger-bd); background:var(--alert-danger-bg); color:var(--alert-danger-fg); font-size:13px; border-radius:2px">
                Live compare failed: {{ $reconcileError }}
            </div>
        @endif

        @if($reconciliation)
            <!-- Monthly Comparison Summary -->
            <div style="border:1px solid var(--border-color); background:var(--bg-card); border-radius:2px; overflow-x:auto">
                <div style="padding:12px 18px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); font-weight:600; font-size:14px">
                    Live Comparison: {{ $reconciliation['start_date'] }} to {{ $reconciliation['end_date'] }}
                </div>
                <table style="width:100%; min-width:560px; border-collapse:collapse; font-size:13px; text-align:left">
                    <thead>
                        <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                            <th style="padding:10px 16px; color:var(--text-muted)">Metric</th>
                            <th style="padding:10px 16px; color:var(--text-muted); text-align:right">AIMS</th>
                            <th style="padding:10px 16px; color:var(--text-muted); text-align:right">Zoho Books</th>
                            <th style="padding:10px 16px; color:var(--text-muted); text-align:right">Difference (Zoho &minus; AIMS)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:10px 16px; font-weight:500">Invoices Count</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $reconciliation['aims_invoice_count'] }}</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $reconciliation['zoho_invoice_count'] }}</td>
                            <td style="padding:10px 16px; text-align:right; font-weight:600">{{ $reconciliation['zoho_invoice_count'] - $reconciliation['aims_invoice_count'] }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:10px 16px; font-weight:500">Invoices Total (INR)</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($reconciliation['aims_invoice_total'], 2) }}</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($reconciliation['zoho_invoice_total'], 2) }}</td>
                            <td style="padding:10px 16px; text-align:right; font-weight:600; white-space:nowrap; color:{{ abs($reconciliation['invoice_total_diff']) > 1 ? 'var(--color-negative)' : 'var(--accent)' }}">₹{{ number_format($reconciliation['invoice_total_diff'], 2) }}</td>
                        </tr>
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:10px 16px; font-weight:500">Advances Received (11A) Count / Total</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ $reconciliation['aims_advance_count'] }} / ₹{{ number_format($reconciliation['aims_advance_total'], 2) }}</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ $reconciliation['zoho_advance_count'] }} / ₹{{ number_format($reconciliation['zoho_advance_total'], 2) }}</td>
                            <td style="padding:10px 16px; text-align:right; font-weight:600; white-space:nowrap; color:{{ abs($reconciliation['advance_total_diff']) > 0.01 ? 'var(--color-negative)' : 'var(--accent)' }}">₹{{ number_format($reconciliation['advance_total_diff'], 2) }}</td>
                        </tr>
                        <tr>
                            <td style="padding:10px 16px; font-weight:500">AIMS Net GST Liability (Inv + 11A &minus; 11B)</td>
                            <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; font-weight:600">₹{{ number_format($reconciliation['aims_net_gst'], 2) }}</td>
                            <td colspan="2" style="padding:10px 16px; text-align:right; font-size:12px; color:var(--text-muted)">Inv: ₹{{ number_format($reconciliation['aims_invoice_gst'], 2) }} + 11A: ₹{{ number_format($reconciliation['aims_adv_gst_received'], 2) }} &minus; 11B: ₹{{ number_format($reconciliation['aims_adv_gst_adjusted'], 2) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Findings Cards -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <div style="border:1px solid var(--border-color); background:var(--bg-card); border-radius:2px; padding:16px 18px">
                    <div style="font-weight:600; font-size:14px; margin-bottom:8px">Orphan / Duplicate Zoho Advances ({{ count($reconciliation['orphan_zoho_advances']) }} orphan · {{ count($reconciliation['duplicate_ref_advances']) }} dup ref)</div>
                    @if(count($reconciliation['orphan_zoho_advances']) === 0 && count($reconciliation['duplicate_ref_advances']) === 0)
                        <div style="font-size:12.5px; color:var(--accent)">All Zoho advances match AIMS cleanly.</div>
                    @else
                        <ul style="margin:0; padding-left:18px; font-size:12.5px; display:flex; flex-direction:column; gap:6px">
                            @foreach($reconciliation['orphan_zoho_advances'] as $op)
                                <li><strong>#{{ $op['payment_number'] ?? '-' }}</strong> ({{ $op['payment_id'] ?? '' }}) · {{ $op['reference_number'] ?? '-' }} · ₹{{ number_format($op['amount'] ?? 0, 2) }} · {{ $op['date'] ?? '' }} — not linked in AIMS</li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div style="border:1px solid var(--border-color); background:var(--bg-card); border-radius:2px; padding:16px 18px">
                    <div style="font-weight:600; font-size:14px; margin-bottom:8px">Zoho Data Quality Flags</div>
                    <div style="font-size:12.5px; display:flex; flex-direction:column; gap:6px">
                        <div>Consumed in AIMS but still unused in Zoho: <strong style="color:{{ count($reconciliation['unapplied_consumed_advances']) > 0 ? 'var(--color-negative)' : 'var(--accent)' }}">{{ count($reconciliation['unapplied_consumed_advances']) }}</strong></div>
                        <div>Zoho advances missing GST <code>tax_id</code>: <strong style="color:{{ count($reconciliation['zoho_advances_missing_tax']) > 0 ? 'var(--color-negative)' : 'var(--accent)' }}">{{ count($reconciliation['zoho_advances_missing_tax']) }}</strong></div>
                        <div>Payments using lowercase <code>upi</code>/<code>cash</code>: <strong style="color:{{ count($reconciliation['lowercase_mode_payments']) > 0 ? 'var(--color-warning)' : 'var(--accent)' }}">{{ count($reconciliation['lowercase_mode_payments']) }}</strong></div>
                        <div>Open Zoho invoices (balance &gt; 0): <strong style="color:{{ count($reconciliation['zoho_open_invoices']) > 0 ? 'var(--color-negative)' : 'var(--accent)' }}">{{ count($reconciliation['zoho_open_invoices']) }}</strong></div>
                    </div>
                </div>
            </div>

            <!-- Unlinked AIMS Invoices with 1-Click Match -->
            @if($reconciliation['unlinked_aims_invoices']->count() > 0)
                <div style="border:1px solid var(--border-color); background:var(--bg-card); border-radius:2px; overflow-x:auto">
                    <div style="padding:12px 18px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); font-weight:600; font-size:14px">Unlinked AIMS Invoices ({{ $reconciliation['unlinked_aims_invoices']->count() }})</div>
                    <table style="width:100%; min-width:560px; border-collapse:collapse; font-size:13px; text-align:left">
                        <thead>
                            <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                <th style="padding:8px 14px">AIMS Invoice</th>
                                <th style="padding:8px 14px">Date</th>
                                <th style="padding:8px 14px; text-align:right">Total</th>
                                <th style="padding:8px 14px">Suggested Zoho Match</th>
                                <th style="padding:8px 14px; text-align:right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($reconciliation['unlinked_aims_invoices'] as $ai)
                                @php $suggestion = $reconciliation['match_suggestions'][$ai->id] ?? null; @endphp
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:8px 14px; font-family:'IBM Plex Mono',monospace; white-space:nowrap"><a href="{{ route('invoices.show', $ai) }}" style="color:var(--accent); text-decoration:none">{{ $ai->invoice_number }}</a></td>
                                    <td style="padding:8px 14px; white-space:nowrap">{{ $ai->invoice_date }}</td>
                                    <td style="padding:8px 14px; text-align:right; white-space:nowrap">₹{{ number_format($ai->total_amount, 2) }}</td>
                                    <td style="padding:8px 14px">
                                        @if($suggestion)
                                            <span>{{ $suggestion['invoice_number'] }} ({{ $suggestion['invoice_id'] }}) · ₹{{ number_format($suggestion['total'] ?? 0, 2) }}</span>
                                        @else
                                            <span style="color:var(--text-muted)">No unique match</span>
                                        @endif
                                    </td>
                                    <td style="padding:8px 14px; text-align:right">
                                        @if($suggestion && auth()->user()?->canWriteOperations())
                                            <form action="{{ route('zoho.invoices.link', $ai) }}" method="POST" style="margin:0">
                                                @csrf
                                                <input type="hidden" name="zoho_invoice_id" value="{{ $suggestion['invoice_id'] }}">
                                                <button type="submit" style="padding:4px 10px; font-size:11.5px; background:var(--text-main); color:var(--bg-card); border:none; border-radius:2px; cursor:pointer">Link ID</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif

        <!-- Failed Sync Records -->
        @if($failedAdvances->count() > 0 || $failedInvoices->count() > 0 || $failedExpenses->count() > 0)
            <div style="border:1px solid oklch(0.6 0.15 20 / 0.4); background:var(--bg-card); border-radius:2px; padding:16px 18px; display:flex; flex-direction:column; gap:10px">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap">
                    <div style="font-weight:600; font-size:14px; color:var(--color-negative)">Failed Sync Items</div>
                    @if(auth()->user()?->canWriteOperations() && $failedInvoices->contains(fn ($fi) => $fi->invoice_date < $syncStartDate))
                        <form action="{{ route('zoho.clear-pre-cutoff') }}" method="POST" style="margin:0" onsubmit="return confirm('Clear Zoho link & error on all failed invoices dated before {{ $syncStartDate }}? Make sure any unwanted Zoho drafts are deleted in Zoho Books too.');">
                            @csrf
                            <button type="submit" style="padding:5px 10px; font-size:11.5px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer">Clear Pre-{{ $syncStartDate }} Failed Invoices</button>
                        </form>
                    @endif
                </div>
                @foreach($failedAdvances as $fa)
                    <div style="font-size:12.5px"><strong>Advance {{ $fa->receipt_number ?: '#' . $fa->id }}</strong> ({{ $fa->customer_name }}): <span style="color:var(--text-muted)">{{ $fa->zoho_sync_error }}</span></div>
                @endforeach
                @foreach($failedInvoices as $fi)
                    <div style="font-size:12.5px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap">
                        <div><strong>Invoice <a href="{{ route('invoices.show', $fi) }}" style="color:var(--accent)">{{ $fi->invoice_number }}</a></strong> ({{ $fi->invoice_date }}): <span style="color:var(--text-muted)">{{ $fi->zoho_sync_error }}</span></div>
                        @if(auth()->user()?->canWriteOperations())
                            <form action="{{ route('zoho.invoices.clear-error', $fi) }}" method="POST" style="margin:0">
                                @csrf
                                <button type="submit" style="padding:2px 8px; font-size:11px; background:transparent; border:1px solid var(--border-color); color:var(--text-muted); border-radius:2px; cursor:pointer">Clear Link/Error</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                @foreach($failedExpenses as $fe)
                    <div style="font-size:12.5px"><strong>Expense #{{ $fe->id }}</strong> ({{ $fe->category?->name ?? 'Unknown' }}): <span style="color:var(--text-muted)">{{ $fe->zoho_sync_error }}</span></div>
                @endforeach
            </div>
        @endif
    </div>
</x-app-layout>
