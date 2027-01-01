<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Cash &amp; Bank Transfers</h1>
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        @if(!empty($periodLockDate))
            <div style="padding:10px 14px; border:1px solid var(--alert-warn-bd); background:var(--alert-warn-bg); color:var(--alert-warn-fg); font-size:12.5px; border-radius:2px">
                <strong>Period Lock Active:</strong> Books are locked up to <strong>{{ \Carbon\Carbon::parse($periodLockDate)->format('d M Y') }}</strong>. Transfers on or before that date cannot be added or deleted.
            </div>
        @endif

        @if(auth()->user()?->canViewTotals() && ($balances ?? collect())->isNotEmpty())
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($balances as $bal)
                    <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 18px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                        <div style="font-size:10.5px; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted); font-weight:600">{{ $bal->account->name }}</div>
                        <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; color:{{ $bal->current_balance >= 0 ? 'var(--text-main)' : 'var(--color-negative)' }}">
                            ₹{{ number_format($bal->current_balance, 2) }}
                        </div>
                        <div style="font-size:11px; color:var(--text-muted)">
                            Opening: ₹{{ number_format($bal->opening_balance, 2) }}
                            @if($bal->opening_balance_date)
                                (from {{ \Carbon\Carbon::parse($bal->opening_balance_date)->format('d M Y') }})
                            @endif
                        </div>
                        <div style="font-size:11px; color:var(--text-muted)">
                            In: ₹{{ number_format($bal->total_in, 2) }} · Out: ₹{{ number_format($bal->total_out, 2) }}
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if(auth()->user()?->canWriteOperations())
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Record Contra Transfer (Cash &harr; Bank)</h2>
                    <div style="font-size:11.5px; color:var(--text-muted)">Move funds between your own accounts (e.g. depositing cash drawer into bank). Does not affect P&amp;L or GST.</div>
                </div>
                <form action="{{ route('account-transfers.store') }}" method="POST" style="padding:20px; display:flex; flex-direction:column; gap:14px">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Date *</label>
                            <input type="date" name="date" value="{{ old('date', date('Y-m-d')) }}" required style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">From Account *</label>
                            <select name="from_account_id" required style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                                <option value="">Select source...</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id }}" {{ old('from_account_id') == $account->id ? 'selected' : '' }}>{{ $account->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">To Account *</label>
                            <select name="to_account_id" required style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                                <option value="">Select destination...</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id }}" {{ old('to_account_id') == $account->id ? 'selected' : '' }}>{{ $account->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Amount (₹) *</label>
                            <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required placeholder="0.00" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Reference / Deposit Slip #</label>
                            <input type="text" name="reference_number" value="{{ old('reference_number') }}" placeholder="Optional UTR / slip no." style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Notes</label>
                            <input type="text" name="notes" value="{{ old('notes') }}" placeholder="e.g. Cash deposit to South Indian Bank" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; justify-content:flex-end">
                            <button type="submit" style="padding:9px 20px; background:var(--text-main); color:var(--bg-card); border:none; border-radius:2px; font-size:13px; font-weight:500; cursor:pointer">Record Transfer</button>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px; min-width:560px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Date</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">From</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">To</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Ref / Notes</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; text-align:right">Amount (₹)</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; text-align:right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transfers as $tr)
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:11px 16px; white-space:nowrap">{{ \Carbon\Carbon::parse($tr->date)->format('d M Y') }}</td>
                            <td style="padding:11px 16px; color:var(--color-negative); font-weight:500">{{ $tr->fromAccount?->name ?? '-' }}</td>
                            <td style="padding:11px 16px; color:var(--color-positive); font-weight:500">{{ $tr->toAccount?->name ?? '-' }}</td>
                            <td style="padding:11px 16px; color:var(--text-muted)">
                                @if($tr->reference_number)<span style="font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:var(--text-main)">{{ $tr->reference_number }}</span>@endif
                                @if($tr->reference_number && $tr->notes) · @endif
                                {{ $tr->notes ?? ($tr->reference_number ? '' : '-') }}
                            </td>
                            <td style="padding:11px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; font-weight:600">₹{{ number_format($tr->amount, 2) }}</td>
                            <td style="padding:11px 16px; text-align:right">
                                @if(auth()->user()?->canWriteOperations())
                                    <form action="{{ route('account-transfers.destroy', $tr) }}" method="POST" onsubmit="return confirm('Delete this contra transfer?');" style="display:inline">
                                        @csrf @method('DELETE')
                                        <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                    </form>
                                @else
                                    <span style="font-size:12px; color:var(--text-muted)">View Only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding:28px 16px; text-align:center; color:var(--text-muted)">No contra transfers recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($transfers->hasPages())
            <div>{{ $transfers->links() }}</div>
        @endif
    </div>
</x-app-layout>
