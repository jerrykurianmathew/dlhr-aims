<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">System</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Masters & Profile</h1>
        </div>
    </x-slot>

    <div x-data="{ tab: 'property' }" style="display:flex; flex-direction:column; gap:24px; max-width:900px">
        
        <!-- Tabs Navigation -->
        <div style="display:flex; gap:16px; border-bottom:1px solid var(--border-color);">
            <button type="button" @click="tab = 'property'" :style="tab === 'property' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Property Details</button>
            <button type="button" @click="tab = 'admin'" :style="tab === 'admin' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Admin Profile</button>
            <button type="button" @click="tab = 'financial'" :style="tab === 'financial' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Financial Settings</button>
        </div>

        <!-- Property Settings -->
        <div x-show="tab === 'property'" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
            <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                <h2 style="margin:0; font-size:15px; font-weight:600">Property Details</h2>
            </div>
            <div style="padding:20px">
                <form action="{{ route('settings.property') }}" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:16px">
                    @csrf
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Property Name</label>
                        <input type="text" name="property_name" value="{{ old('property_name', $propertySettings['property_name']) }}" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Property Address</label>
                        <textarea name="property_address" rows="3" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); resize:vertical">{{ old('property_address', $propertySettings['property_address']) }}</textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Contact Number</label>
                            <input type="text" name="property_phone" value="{{ old('property_phone', $propertySettings['property_phone']) }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Email Address</label>
                            <input type="email" name="property_email" value="{{ old('property_email', $propertySettings['property_email']) }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Property GST Number</label>
                        <input type="text" name="property_gst" value="{{ old('property_gst', $propertySettings['property_gst']) }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Property Logo</label>
                        @if(!empty($propertySettings['property_logo']))
                            <div style="margin-bottom:10px">
                                <img src="{{ asset($propertySettings['property_logo']) }}" alt="Current Logo" style="height:40px; object-fit:contain; border-radius:2px" class="theme-logo">
                            </div>
                        @endif
                        <input type="file" name="property_logo" accept="image/*" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    
                    <div style="display:flex; justify-content:flex-end">
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Property Settings</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Profile Settings -->
        <div x-show="tab === 'admin'" style="display:none; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
            <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                <h2 style="margin:0; font-size:15px; font-weight:600">Admin Profile</h2>
            </div>
            <div style="padding:20px">
                <form action="{{ route('settings.profile') }}" method="POST" style="display:flex; flex-direction:column; gap:16px">
                    @csrf
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Name</label>
                        <input type="text" name="name" value="{{ auth()->user()->name }}" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Email</label>
                        <input type="email" name="email" value="{{ auth()->user()->email }}" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">New Password (leave blank to keep current)</label>
                        <input type="password" name="password" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; flex-direction:column; gap:6px">
                        <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Confirm New Password</label>
                        <input type="password" name="password_confirmation" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                    </div>
                    <div style="display:flex; justify-content:flex-end">
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Profile</button>
                    </div>
                </form>
            </div>
        </div>

        <div x-show="tab === 'financial'" style="display:none;" class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <!-- GST Rates Master -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">GST Rates</h2>
                </div>
                <div style="padding:20px; display:flex; flex-direction:column; gap:16px">
                    <form action="{{ route('settings.gst') }}" method="POST" style="display:flex; gap:10px">
                        @csrf
                        <input type="number" step="0.01" name="rate_percentage" placeholder="e.g. 12.00" required style="flex:1; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); min-width:0">
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Add</button>
                    </form>
                    <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:8px">
                        @foreach($gstRates as $rate)
                            <li style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px">
                                <span>{{ $rate->rate_percentage }}%</span>
                                <form action="{{ route('settings.gst.destroy', $rate) }}" method="POST" style="margin:0">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <!-- Expense Categories Master -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Expense Categories</h2>
                </div>
                <div style="padding:20px; display:flex; flex-direction:column; gap:16px">
                    <form action="{{ route('settings.expense-category') }}" method="POST" style="display:flex; flex-direction:column; gap:10px">
                        @csrf
                        <input type="text" name="name" placeholder="e.g. Electricity, Owner Drawings" required style="width:100%; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                        <div style="display:flex; gap:10px">
                            <select name="is_operational" required style="flex:1; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); min-width:0">
                                <option value="1">Operational (Resort P&L)</option>
                                <option value="0">Personal / Owner Drawings</option>
                            </select>
                            <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Add</button>
                        </div>
                    </form>
                    <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:8px">
                        @foreach($expenseCategories as $category)
                            <li x-data="{ editing: false }" style="padding:8px 12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px">
                                <div x-show="!editing" style="display:flex; justify-content:space-between; align-items:center; gap:8px">
                                    <div>
                                        <div style="font-size:14px">{{ $category->name }}</div>
                                        <div style="font-size:11px; color:{{ $category->is_operational ? 'var(--text-muted)' : 'oklch(0.55 0.15 50)' }}; text-transform:uppercase">
                                            {{ $category->is_operational ? 'Operational' : 'Owner Drawings' }}
                                        </div>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:10px">
                                        <button type="button" @click="editing = true" style="color:var(--accent); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Edit</button>
                                        <form action="{{ route('settings.expense-category.destroy', $category) }}" method="POST" style="margin:0">
                                            @csrf @method('DELETE')
                                            <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                        </form>
                                    </div>
                                </div>

                                <form x-show="editing" style="display:none; flex-direction:column; gap:8px" action="{{ route('settings.expense-category.update', $category) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="name" value="{{ $category->name }}" required style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                    <select name="is_operational" required style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                        <option value="1" {{ $category->is_operational ? 'selected' : '' }}>Operational (Resort P&L)</option>
                                        <option value="0" {{ !$category->is_operational ? 'selected' : '' }}>Personal / Owner Drawings</option>
                                    </select>
                                    <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:2px">
                                        <button type="button" @click="editing = false" style="padding:4px 10px; background:transparent; border:1px solid var(--border-color); color:var(--text-muted); font-size:12px; border-radius:2px; cursor:pointer">Cancel</button>
                                        <button type="submit" style="padding:4px 10px; background:var(--text-main); color:var(--bg-card); border:none; font-size:12px; font-weight:500; border-radius:2px; cursor:pointer">Save</button>
                                    </div>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <!-- Accounts / Payment Methods -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Accounts & Methods</h2>
                </div>
                <div style="padding:20px; display:flex; flex-direction:column; gap:16px">
                    <form action="{{ route('settings.account') }}" method="POST" style="display:flex; flex-direction:column; gap:10px">
                        @csrf
                        <input type="text" name="name" placeholder="e.g. HDFC Bank, GPay" required style="width:100%; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                        <div style="display:flex; gap:10px">
                            <select name="type" required style="flex:1; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); min-width:0">
                                <option value="payment_method">Payment Method (Bank / Cash)</option>
                                <option value="income">Income Account</option>
                            </select>
                            <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Add</button>
                        </div>
                    </form>
                    <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:8px">
                        @foreach($accounts as $account)
                            <li style="display:flex; justify-content:space-between; align-items:center; padding:8px 12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px">
                                <div>
                                    <div style="font-size:14px">{{ $account->name }}</div>
                                    <div style="font-size:11px; color:var(--text-muted); text-transform:uppercase">{{ str_replace('_', ' ', $account->type) }}</div>
                                </div>
                                <form action="{{ route('settings.account.destroy', $account) }}" method="POST" style="margin:0">
                                    @csrf @method('DELETE')
                                    <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
