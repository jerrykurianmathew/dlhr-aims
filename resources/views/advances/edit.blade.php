<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('advances.index') }}" style="color:inherit; text-decoration:none">Advances</a> / Edit
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Edit Advance</h1>
        </div>
    </x-slot>

    <div style="max-width:600px">
        <form action="{{ route('advances.update', $advance) }}" method="POST" style="display:flex; flex-direction:column; gap:24px; background:var(--bg-card); padding:32px; border:1px solid var(--border-color); border-radius:2px">
            @csrf
            @method('PUT')
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Receipt Date <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="date" name="date" value="{{ old('date', $advance->date) }}" required style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
                
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Booking Date</label>
                    <input type="date" name="booking_date" value="{{ old('booking_date', $advance->booking_date) }}" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('booking_date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Amount Received (₹) <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="number" step="0.01" name="amount" value="{{ old('amount', $advance->amount) }}" required placeholder="0.00" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('amount') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Payment Method</label>
                    <select name="payment_method_id" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">Select Payment Method</option>
                        @foreach($accounts as $account)
                            <option value="{{ $account->id }}" {{ old('payment_method_id', $advance->payment_method_id) == $account->id ? 'selected' : '' }}>
                                {{ $account->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('payment_method_id') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Rooms Booked <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <select name="room_ids[]" multiple required style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main); height:120px">
                    @foreach($rooms as $room)
                        <option value="{{ $room->id }}" {{ in_array($room->id, old('room_ids', $advance->rooms->pluck('id')->toArray())) ? 'selected' : '' }}>
                            Room {{ $room->room_number }} ({{ $room->room_type }})
                        </option>
                    @endforeach
                </select>
                <span style="font-size:11px; color:var(--text-muted); margin-top:-4px;">Hold Ctrl (Windows) or Command (Mac) to select multiple rooms</span>
                @error('room_ids') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Customer Name <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <input type="text" name="customer_name" value="{{ old('customer_name', $advance->customer_name) }}" required placeholder="Customer's full name" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                @error('customer_name') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>
            
            <div style="margin-top:10px; padding-top:24px; border-top:1px solid var(--border-color); display:flex; justify-content:flex-end; gap:12px">
                <a href="{{ route('advances.index') }}" style="padding:10px 16px; font-size:13.5px; font-weight:500; color:var(--text-muted); text-decoration:none; border:1px solid var(--border-color); border-radius:2px">Cancel</a>
                <button type="submit" style="padding:10px 24px; font-size:13.5px; font-weight:500; color:var(--bg-card); background:var(--text-main); border:none; border-radius:2px; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Advance</button>
            </div>
        </form>
    </div>
</x-app-layout>
