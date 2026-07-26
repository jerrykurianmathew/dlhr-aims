<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('rooms.index') }}" style="color:inherit; text-decoration:none">Rooms</a> / Edit
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Edit Room</h1>
        </div>
    </x-slot>

    <div style="max-width:500px">
        <form action="{{ route('rooms.update', $room) }}" method="POST" style="display:flex; flex-direction:column; gap:20px; border:1px solid var(--border-color); background:var(--bg-card); padding:24px; border-radius:2px">
            @csrf
            @method('PUT')

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="room_number" style="font-size:12px; font-weight:500; color:var(--text-muted)">Room Number / Name <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <input type="text" name="room_number" id="room_number" value="{{ old('room_number', $room->room_number) }}" required style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                @error('room_number') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="room_type" style="font-size:12px; font-weight:500; color:var(--text-muted)">Room Type <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <input type="text" name="room_type" id="room_type" value="{{ old('room_type', $room->room_type) }}" required placeholder="e.g. Standard, Deluxe, Suite" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                @error('room_type') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="base_rate" style="font-size:12px; font-weight:500; color:var(--text-muted)">Base Rate (₹) <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <input type="number" step="0.01" name="base_rate" id="base_rate" value="{{ old('base_rate', $room->base_rate) }}" required style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                @error('base_rate') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="status" style="font-size:12px; font-weight:500; color:var(--text-muted)">Status</label>
                <select name="status" id="status" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    <option value="available" {{ old('status', $room->status) == 'available' ? 'selected' : '' }}>Available</option>
                    <option value="occupied" {{ old('status', $room->status) == 'occupied' ? 'selected' : '' }}>Occupied</option>
                    <option value="maintenance" {{ old('status', $room->status) == 'maintenance' ? 'selected' : '' }}>Maintenance</option>
                </select>
                @error('status') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:10px; padding-top:20px; border-top:1px solid var(--border-color)">
                <a href="{{ route('rooms.index') }}" style="padding:10px 16px; font-size:13px; font-weight:500; cursor:pointer; text-decoration:none; color:var(--text-muted); border:1px solid var(--border-color); border-radius:2px">Cancel</a>
                <button type="submit" style="padding:10px 24px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; cursor:pointer; border:none; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Room</button>
            </div>
        </form>
    </div>
</x-app-layout>
