<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('expenses.index') }}" style="color:inherit; text-decoration:none">Expenses</a> / Recurring
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Recurring Expenses</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px">
            <a href="{{ route('expenses.index') }}" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">&larr; Back to Expenses</a>
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px; max-width:1000px">
        <!-- Create Template -->
        <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
            <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                <h2 style="margin:0; font-size:15px; font-weight:600">Add Monthly Template</h2>
                <div style="font-size:11.5px; color:var(--text-muted)">Save fixed monthly bills (rent, salaries, internet, electricity) for 1-click logging &amp; Zoho sync.</div>
            </div>
            <form action="{{ route('recurring-expenses.store') }}" method="POST" style="padding:20px; display:flex; flex-direction:column; gap:14px">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Name *</label>
                        <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Broadband Wi-Fi" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Category *</label>
                        <select name="expense_category_id" required style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ old('expense_category_id') == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}{{ !$category->is_operational ? ' (Owner Drawings)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Amount (₹) *</label>
                        <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required placeholder="0.00" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Payment Method</label>
                        <select name="payment_method_id" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                            <option value="">Select Account</option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}" {{ old('payment_method_id') == $account->id ? 'selected' : '' }}>{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Day of Month (1–28) *</label>
                        <input type="number" min="1" max="28" name="day_of_month" value="{{ old('day_of_month', 1) }}" required style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:5px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Notes</label>
                        <input type="text" name="notes" value="{{ old('notes') }}" placeholder="Vendor / account ref" style="padding:8px 10px; font-size:13.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                </div>
                <div style="display:flex; justify-content:flex-end">
                    <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); border:none; font-size:13px; font-weight:500; border-radius:2px; cursor:pointer">Save Template</button>
                </div>
            </form>
        </div>

        <!-- Template List -->
        <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; min-width:640px; border-collapse:collapse; text-align:left; font-size:13px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Template</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Category</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Day</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; text-align:right">Amount</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase">Status</th>
                        <th style="padding:11px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; text-align:right">Log Monthly</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recurringExpenses as $tpl)
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="padding:12px 16px">
                                <div style="font-weight:500">{{ $tpl->name }}</div>
                                @if($tpl->notes)
                                    <div style="font-size:11.5px; color:var(--text-muted)">{{ $tpl->notes }}</div>
                                @endif
                            </td>
                            <td style="padding:12px 16px">
                                {{ $tpl->category?->name ?? '-' }}
                                @if($tpl->paymentMethod)
                                    <div style="font-size:11px; color:var(--text-muted)">{{ $tpl->paymentMethod->name }}</div>
                                @endif
                            </td>
                            <td style="padding:12px 16px; font-family:'IBM Plex Mono',monospace">{{ str_pad((string) $tpl->day_of_month, 2, '0', STR_PAD_LEFT) }}</td>
                            <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums; font-weight:600">₹{{ number_format($tpl->amount, 2) }}</td>
                            <td style="padding:12px 16px">
                                @if($tpl->last_logged_month === $currentMonth)
                                    <span class="aims-pill" style="padding:2px 8px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Logged {{ $currentMonth }}</span>
                                @elseif($tpl->last_logged_month)
                                    <span style="font-size:11.5px; color:var(--text-muted)">Last: {{ $tpl->last_logged_month }}</span>
                                @else
                                    <span style="font-size:11.5px; color:var(--text-muted)">Never logged</span>
                                @endif
                            </td>
                            <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                                <div style="display:inline-flex; align-items:center; gap:8px">
                                    <form action="{{ route('recurring-expenses.log', $tpl) }}" method="POST" style="display:inline-flex; align-items:center; gap:6px; margin:0">
                                        @csrf
                                        <input type="month" name="month" value="{{ $currentMonth }}" style="padding:4px 6px; font-size:12px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                                        <button type="submit" style="padding:5px 10px; background:var(--accent); color:white; border:none; font-size:12px; font-weight:500; border-radius:2px; cursor:pointer">Log Now</button>
                                    </form>
                                    <form action="{{ route('recurring-expenses.destroy', $tpl) }}" method="POST" onsubmit="return confirm('Delete this recurring template?');" style="margin:0">
                                        @csrf @method('DELETE')
                                        <button type="submit" style="background:transparent; border:none; color:oklch(0.6 0.15 20); font-size:12px; cursor:pointer; padding:0">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding:28px 16px; text-align:center; color:var(--text-muted)">No recurring expense templates yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
