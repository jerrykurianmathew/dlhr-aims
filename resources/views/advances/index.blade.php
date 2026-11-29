<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Advances & Bookings</h1>
        </div>
        @if(auth()->user()?->canWriteOperations())
        <div style="display:flex; align-items:center; gap:10px">
            <button id="delete-selected-btn" onclick="submitBulkDelete()" style="display:none; padding:8px 14px; background:oklch(0.6 0.15 20); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; letter-spacing:0.01em; border-radius:2px;">Delete Selected</button>
            <a href="{{ route('advances.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New Advance</a>
        </div>
        @endif
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <!-- Search and filters -->
        <div style="display:flex; gap:10px; align-items:center">
            <input type="text" placeholder="Search customer..." style="width:280px; padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
        </div>

        <!-- Table -->
        <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <th style="width:40px; padding:12px 16px;"><input type="checkbox" id="select-all" onclick="toggleAll(this)"></th>
                        <x-sortable-header column="date" title="Dates" defaultDirection="desc" :isDefault="true" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Room</th>
                        <x-sortable-header column="customer_name" title="Customer Name" />
                        <x-sortable-header column="amount" title="Amount & Method" align="right" defaultDirection="desc" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; text-align:right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($advances as $advance)
                    <tr style="border-bottom:1px solid var(--border-color)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
                        <td style="padding:12px 16px;"><input type="checkbox" class="row-checkbox" value="{{ $advance->id }}" onclick="toggleRow()"></td>
                        <td style="padding:12px 16px">
                            <div style="font-size:11px; color:var(--text-muted)">Booked: {{ $advance->booking_date ? \Carbon\Carbon::parse($advance->booking_date)->format('d M Y') : 'N/A' }}</div>
                            <div>Paid: {{ \Carbon\Carbon::parse($advance->date)->format('d M Y') }}</div>
                        </td>
                        <td style="padding:12px 16px">
                            <span style="display:inline-block; padding:2px 8px; border-radius:12px; background:var(--border-light); font-size:11px; font-weight:500">
                                Rooms: {{ $advance->rooms->pluck('room_number')->implode(', ') ?: 'N/A' }}
                            </span>
                        </td>
                        <td style="padding:12px 16px; font-weight:500">
                            <div style="display:flex; align-items:center; gap:8px">
                                <span>{{ $advance->customer_name }}</span>
                                @if($advance->is_consumed)
                                    <span style="padding:2px 6px; border-radius:10px; background:#e8f5e9; color:#2e7d32; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.02em">Consumed</span>
                                @else
                                    <span style="padding:2px 6px; border-radius:10px; background:#e3f2fd; color:#1565c0; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.02em">Active</span>
                                @endif
                            </div>
                        </td>
                        <td style="padding:12px 16px; text-align:right">
                            <div style="font-weight:500; font-variant-numeric:tabular-nums; color:var(--accent); font-size:14px">₹{{ number_format($advance->amount, 2) }}</div>
                            @if($advance->paymentMethod)
                                <div style="font-size:11px; color:var(--text-muted); margin-top:4px">{{ $advance->paymentMethod->name }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 16px; text-align:right">
                            @if(auth()->user()?->canWriteOperations())
                            <div style="display:flex; gap:8px; justify-content:flex-end">
                                <a href="{{ route('advances.edit', $advance) }}" style="color:var(--text-muted); text-decoration:none; font-size:12px">Edit</a>
                                <form action="{{ route('advances.destroy', $advance) }}" method="POST" onsubmit="return confirm('Delete this advance?');" style="margin:0">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                </form>
                            </div>
                            @else
                                <span style="font-size:12px; color:var(--text-muted)">View Only</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" style="padding:32px 16px; text-align:center; color:var(--text-muted)">
                            No advances recorded. <a href="{{ route('advances.create') }}" style="color:var(--accent); text-decoration:none">Record one now</a>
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
