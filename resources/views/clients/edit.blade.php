<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('clients.index') }}" style="color:inherit; text-decoration:none">Clients</a> / Edit
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Edit Client</h1>
        </div>
    </x-slot>

    <div style="max-width:600px">
        <form action="{{ route('clients.update', $client) }}" method="POST" style="display:flex; flex-direction:column; gap:20px; border:1px solid var(--border-color); background:var(--bg-card); padding:24px; border-radius:2px">
            @csrf
            @method('PUT')

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="name" style="font-size:12px; font-weight:500; color:var(--text-muted)">Client Name <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <input type="text" name="name" id="name" value="{{ old('name', $client->name) }}" required style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                @error('name') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                    <label for="phone" style="font-size:12px; font-weight:500; color:var(--text-muted)">Phone Number</label>
                    <input type="text" name="phone" id="phone" value="{{ old('phone', $client->phone) }}" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    @error('phone') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
                <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                    <label for="email" style="font-size:12px; font-weight:500; color:var(--text-muted)">Email Address</label>
                    <input type="email" name="email" id="email" value="{{ old('email', $client->email) }}" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    @error('email') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                    <label for="company_name" style="font-size:12px; font-weight:500; color:var(--text-muted)">Company Name</label>
                    <input type="text" name="company_name" id="company_name" value="{{ old('company_name', $client->company_name) }}" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    @error('company_name') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
                <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                    <label for="gst_number" style="font-size:12px; font-weight:500; color:var(--text-muted)">GST Number</label>
                    <input type="text" name="gst_number" id="gst_number" value="{{ old('gst_number', $client->gst_number) }}" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    @error('gst_number') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:6px">
                <label for="address" style="font-size:12px; font-weight:500; color:var(--text-muted)">Billing Address</label>
                <textarea name="address" id="address" rows="3" style="padding:10px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); resize:vertical">{{ old('address', $client->address) }}</textarea>
                @error('address') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="display:flex; justify-content:flex-end; gap:12px; margin-top:10px; padding-top:20px; border-top:1px solid var(--border-color)">
                <a href="{{ route('clients.index') }}" style="padding:10px 16px; font-size:13px; font-weight:500; cursor:pointer; text-decoration:none; color:var(--text-muted); border:1px solid var(--border-color); border-radius:2px">Cancel</a>
                <button type="submit" style="padding:10px 24px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; cursor:pointer; border:none; border-radius:2px" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Client</button>
            </div>
        </form>
    </div>
</x-app-layout>
