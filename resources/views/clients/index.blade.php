<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Records</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Clients</h1>
        </div>
        @if(auth()->user()?->canWriteOperations())
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            <button id="delete-selected-btn" onclick="submitBulkDelete()" style="display:none; padding:8px 14px; background:oklch(0.6 0.15 20); color:white; font-size:12.5px; font-weight:500; cursor:pointer; border:none; letter-spacing:0.01em; border-radius:2px;">Delete Selected</button>
            <a href="{{ route('clients.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; text-decoration:none" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New client</a>
        </div>
        @endif
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <div style="border:1px solid var(--border-color); background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13.5px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        @if(auth()->user()?->canWriteOperations())
                            <th style="width:40px; padding:12px 16px;"><input type="checkbox" id="select-all" onclick="toggleAll(this)"></th>
                        @endif
                        <x-sortable-header column="name" title="Name" :isDefault="true" />
                        <x-sortable-header column="contact" title="Contact" />
                        <x-sortable-header column="company" title="Company / GST" />
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clients as $client)
                        <tr style="border-bottom:1px solid var(--border-color)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
                            @if(auth()->user()?->canWriteOperations())
                                <td style="padding:12px 16px;"><input type="checkbox" class="row-checkbox" value="{{ $client->id }}" onclick="toggleRow()"></td>
                            @endif
                            <td style="padding:12px 16px; font-weight:500">{{ $client->name }}</td>
                            <td style="padding:12px 16px; color:var(--text-muted)">
                                <div style="display:flex; flex-direction:column; gap:2px">
                                    <span>{{ $client->phone ?? '-' }}</span>
                                    <span style="font-size:12px">{{ $client->email }}</span>
                                </div>
                            </td>
                            <td style="padding:12px 16px; color:var(--text-muted)">
                                <div style="display:flex; flex-direction:column; gap:2px">
                                    <span>{{ $client->company_name ?? '-' }}</span>
                                    <span style="font-size:12px">{{ $client->gst_number }}</span>
                                </div>
                            </td>
                            <td style="padding:12px 16px; text-align:right; white-space:nowrap">
                                @if(auth()->user()?->canWriteOperations())
                                    <a href="{{ route('clients.edit', $client) }}" style="font-size:12px; color:var(--accent); margin-right:10px">Edit</a>
                                    <form action="{{ route('clients.destroy', $client) }}" method="POST" style="display:inline" onsubmit="return confirm('Are you sure you want to delete this client?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" style="font-size:12px; color:oklch(0.6 0.15 20); background:transparent; border:none; padding:0; cursor:pointer">Delete</button>
                                    </form>
                                @else
                                    <span style="font-size:12px; color:var(--text-muted)">View Only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ auth()->user()?->canWriteOperations() ? 5 : 4 }}" style="padding:32px 16px; text-align:center; color:var(--text-muted)">No clients found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        @if ($clients->hasPages())
            <div style="margin-top:10px">
                {{ $clients->links() }}
            </div>
        @endif
        
        <form id="bulk-delete-form" action="{{ route('clients.bulk-delete') }}" method="POST" style="display:none">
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
