<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Expenses</h1>
        </div>
        @if(auth()->user()?->canWriteOperations())
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            <div id="bulk-actions-bar" style="display:none; align-items:center; gap:8px; flex-wrap:wrap">
                <select id="bulk-category-select" style="padding:7px 10px; font-size:12.5px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                    <option value="">Move selected to category...</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}">
                            {{ $category->name }}{{ !$category->is_operational ? ' (Owner Drawings)' : '' }}
                        </option>
                    @endforeach
                </select>
                <button type="button" onclick="submitBulkCategory()" style="padding:8px 12px; background:var(--accent); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; border-radius:2px">Apply Category</button>
                <button id="delete-selected-btn" onclick="submitBulkDelete()" style="padding:8px 14px; background:oklch(0.6 0.15 20); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; letter-spacing:0.01em; border-radius:2px;">Delete Selected</button>
            </div>
            <a href="{{ route('recurring-expenses.index') }}" style="padding:8px 14px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">Recurring Templates</a>
            <a href="{{ route('expenses.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New Expense</a>
        </div>
        @endif
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <!-- Search and filters -->
        <form method="GET" action="{{ route('expenses.index') }}" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search notes or category..." style="width:280px; max-width:100%; padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
            <select name="category_id" onchange="this.form.submit()" style="padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                <option value="">All Categories</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ request('category_id') == $category->id ? 'selected' : '' }}>
                        {{ $category->name }}{{ !$category->is_operational ? ' (Owner Drawings)' : '' }}
                    </option>
                @endforeach
            </select>
            <button type="submit" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); font-size:13px; font-weight:500; cursor:pointer; border-radius:2px">Search</button>
            @if(request()->filled('search') || request()->filled('category_id'))
                <a href="{{ route('expenses.index') }}" style="font-size:12.5px; color:var(--text-muted); text-decoration:none">Reset</a>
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
                        <x-sortable-header column="date" title="Date" defaultDirection="desc" :isDefault="true" />
                        <x-sortable-header column="category" title="Category" />
                        <x-sortable-header column="payment_method" title="Payment Method" />
                        <x-sortable-header column="notes" title="Notes" />
                        <x-sortable-header column="amount" title="Amount" align="right" defaultDirection="desc" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Zoho</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; text-align:right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($expenses as $expense)
                    <tr style="border-bottom:1px solid var(--border-color)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
                        @if(auth()->user()?->canWriteOperations())
                            <td style="padding:12px 16px;"><input type="checkbox" class="row-checkbox" value="{{ $expense->id }}" onclick="toggleRow()"></td>
                        @endif
                        <td style="padding:12px 16px; white-space:nowrap">{{ \Carbon\Carbon::parse($expense->date)->format('d M Y') }}</td>
                        <td style="padding:12px 16px; white-space:nowrap">
                            <span class="aims-pill" style="padding:2px 8px; background:{{ $expense->category->is_operational ? 'var(--badge-neutral-bg)' : 'var(--badge-warn-bg)' }}; color:{{ $expense->category->is_operational ? 'var(--text-main)' : 'var(--badge-warn-fg)' }}; font-size:11px; font-weight:500">
                                {{ $expense->category->name }}{{ !$expense->category->is_operational ? ' · Drawings' : '' }}
                            </span>
                        </td>
                        <td style="padding:12px 16px">
                            <div>{{ $expense->paymentMethod ? $expense->paymentMethod->name : '-' }}</div>
                            @if($expense->utr_number)
                                <div style="font-size:11px; color:var(--text-muted); font-family:'IBM Plex Mono',monospace; margin-top:2px">UTR: {{ $expense->utr_number }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 16px; max-width:300px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis">
                            @if($expense->vendor_name)
                                <div style="font-weight:500; font-size:12.5px">{{ $expense->vendor_name }}@if($expense->invoice_reference) <span style="font-family:'IBM Plex Mono',monospace; font-size:11px; color:var(--text-muted)">({{ $expense->invoice_reference }})</span>@endif</div>
                            @endif
                            <div>{{ $expense->notes ?? ($expense->vendor_name ? '' : '-') }}</div>
                        </td>
                        <td style="padding:12px 16px; text-align:right; font-weight:500; font-variant-numeric:tabular-nums">
                            <div>₹{{ number_format($expense->amount, 2) }}</div>
                            @if((float) ($expense->gst_amount ?? 0) > 0)
                                <div style="font-size:10.5px; color:var(--color-info); font-weight:600">ITC ₹{{ number_format($expense->gst_amount, 2) }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 16px; white-space:nowrap">
                            @if(!empty($expense->zoho_expense_id))
                                <span class="aims-pill" title="Zoho ID: {{ $expense->zoho_expense_id }} ({{ $expense->zoho_sync_type ?? 'expense' }})" style="padding:2px 8px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Synced</span>
                            @elseif(!empty($expense->zoho_sync_error))
                                <div style="display:flex; align-items:center; gap:6px">
                                    <span class="aims-pill" title="{{ $expense->zoho_sync_error }}" style="padding:2px 8px; font-size:11px; background:var(--badge-danger-bg); color:var(--badge-danger-fg)">Failed</span>
                                    @if(($zohoConfigured ?? false) && auth()->user()?->canWriteOperations())
                                        <form action="{{ route('expenses.sync-zoho', $expense) }}" method="POST" style="margin:0">
                                            @csrf
                                            <button type="submit" style="padding:2px 8px; font-size:11px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer">Retry</button>
                                        </form>
                                    @endif
                                </div>
                            @elseif(($zohoConfigured ?? false) && auth()->user()?->canWriteOperations())
                                <form action="{{ route('expenses.sync-zoho', $expense) }}" method="POST" style="margin:0">
                                    @csrf
                                    <button type="submit" style="padding:2px 8px; font-size:11px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer">Sync</button>
                                </form>
                            @else
                                <span style="font-size:12px; color:var(--text-muted)">-</span>
                            @endif
                        </td>
                        <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                            <div style="display:flex; gap:8px; justify-content:flex-end; align-items:center">
                                @if($expense->receipt_image)
                                    <a href="{{ Storage::url($expense->receipt_image) }}" target="_blank" style="color:var(--accent); text-decoration:none; font-size:12px">Receipt</a>
                                @endif
                                @if(auth()->user()?->canWriteOperations())
                                    <a href="{{ route('expenses.edit', $expense) }}" style="color:var(--accent); text-decoration:none; font-size:12px">Edit</a>
                                    <form action="{{ route('expenses.destroy', $expense) }}" method="POST" onsubmit="return confirm('Delete this expense?');" style="margin:0">
                                        @csrf @method('DELETE')
                                        <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                    </form>
                                @elseif(!$expense->receipt_image)
                                    <span style="font-size:12px; color:var(--text-muted)">View Only</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" style="padding:32px 16px; text-align:center; color:var(--text-muted)">
                            No expenses recorded yet. <a href="{{ route('expenses.create') }}" style="color:var(--accent); text-decoration:none">Create one</a>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        @if($expenses->hasPages())
            <div style="margin-top:10px">
                {{ $expenses->links() }}
            </div>
        @endif
        
        <form id="bulk-delete-form" action="{{ route('expenses.bulk-delete') }}" method="POST" style="display:none">
            @csrf
        </form>

        <form id="bulk-category-form" action="{{ route('expenses.bulk-category') }}" method="POST" style="display:none">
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
                document.getElementById('bulk-actions-bar').style.display = anyChecked ? 'flex' : 'none';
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

            function submitBulkCategory() {
                const categoryId = document.getElementById('bulk-category-select').value;
                if (!categoryId) {
                    alert('Please select a category first.');
                    return;
                }

                const form = document.getElementById('bulk-category-form');
                form.innerHTML = '@csrf';

                const catInput = document.createElement('input');
                catInput.type = 'hidden';
                catInput.name = 'expense_category_id';
                catInput.value = categoryId;
                form.appendChild(catInput);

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
