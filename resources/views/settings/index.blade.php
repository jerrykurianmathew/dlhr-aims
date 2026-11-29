<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">System</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">{{ auth()->user()?->isAdmin() ? 'Masters, Users & Profile' : 'My Profile' }}</h1>
        </div>
    </x-slot>

    <div x-data="{ tab: '{{ auth()->user()?->isAdmin() ? 'property' : 'admin' }}' }" style="display:flex; flex-direction:column; gap:24px; max-width:960px">
        
        <!-- Tabs Navigation -->
        <div style="display:flex; gap:16px; border-bottom:1px solid var(--border-color); flex-wrap:wrap">
            @if(auth()->user()?->isAdmin())
                <button type="button" @click="tab = 'property'" :style="tab === 'property' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Property Details</button>
                <button type="button" @click="tab = 'financial'" :style="tab === 'financial' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Financial Settings</button>
                <button type="button" @click="tab = 'users'" :style="tab === 'users' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Users &amp; Access Levels</button>
            @endif
            <button type="button" @click="tab = 'admin'" :style="tab === 'admin' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">My Profile</button>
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

        @if(auth()->user()?->isAdmin())
        <!-- Users & Access Levels Management -->
        <div x-show="tab === 'users'" style="display:none; flex-direction:column; gap:20px">
            <!-- Role Permission Matrix Summary -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px; border-radius:2px">
                    <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.05em; color:var(--accent); margin-bottom:6px">1. Admin</div>
                    <div style="font-size:12.5px; color:var(--text-muted); line-height:1.45">Full access to all operations, total sums, financial/GST reports, Owner Drawings, and system/user settings.</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px; border-radius:2px">
                    <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.05em; color:oklch(0.45 0.12 150); margin-bottom:6px">2. Manager</div>
                    <div style="font-size:12.5px; color:var(--text-muted); line-height:1.45">Can create &amp; edit Invoices, Payments, Operational Expenses, Advances, Clients &amp; Rooms. <strong>No access</strong> to Reports, Total Sums, or Owner Drawings.</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px; border-radius:2px">
                    <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.05em; color:oklch(0.5 0.12 280); margin-bottom:6px">3. CA / Auditor</div>
                    <div style="font-size:12.5px; color:var(--text-muted); line-height:1.45">Full access to all Reports &amp; GSTR-1/3B/Audit CSV Exports + <strong>view-only access</strong> to Invoices, PDFs, Receipts, Expenses &amp; Advances.</div>
                </div>
            </div>

            <!-- Add New User Card -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Create New User</h2>
                </div>
                <div style="padding:20px">
                    <form action="{{ route('settings.users.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 items-end">
                        @csrf
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Full Name *</label>
                            <input type="text" name="name" placeholder="e.g. Resort Manager" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Login Email *</label>
                            <input type="email" name="email" placeholder="manager@dlhr.com" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Password (min 8 chars) *</label>
                            <input type="password" name="password" minlength="8" placeholder="••••••••" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Access Role *</label>
                            <select name="role" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                                <option value="manager">Manager (Operations Only)</option>
                                <option value="ca">CA / Auditor (Reports &amp; View Only)</option>
                                <option value="admin">Admin (Full Access)</option>
                            </select>
                        </div>
                        <div>
                            <button type="submit" style="width:100%; padding:9px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Create User</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Existing Users List -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Existing Users ({{ $users->count() }})</h2>
                </div>
                <div style="overflow-x:auto">
                    <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                        <thead>
                            <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Name</th>
                                <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Email</th>
                                <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Role</th>
                                <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($users as $u)
                                <tr x-data="{ editingUser: false }" style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:12px 16px; font-weight:500">
                                        <span x-show="!editingUser">{{ $u->name }} @if($u->id === auth()->id()) <span style="font-size:11px; color:var(--text-muted)">(You)</span> @endif</span>
                                        <input x-show="editingUser" type="text" form="edit-user-{{ $u->id }}" name="name" value="{{ $u->name }}" required style="display:none; width:100%; padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                    </td>
                                    <td style="padding:12px 16px; color:var(--text-muted)">
                                        <span x-show="!editingUser">{{ $u->email }}</span>
                                        <input x-show="editingUser" type="email" form="edit-user-{{ $u->id }}" name="email" value="{{ $u->email }}" required style="display:none; width:100%; padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                    </td>
                                    <td style="padding:12px 16px">
                                        <span x-show="!editingUser" style="padding:3px 10px; border-radius:12px; font-size:11px; font-weight:600; text-transform:uppercase; background:var(--border-light); color:var(--accent)">
                                            {{ $u->roleLabel() }}
                                        </span>
                                        <div x-show="editingUser" style="display:none; gap:8px; align-items:center; flex-wrap:wrap">
                                            <select form="edit-user-{{ $u->id }}" name="role" required style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-app); color:var(--text-main)">
                                                <option value="admin" {{ $u->normalizedRole() === 'admin' ? 'selected' : '' }}>Admin</option>
                                                <option value="manager" {{ $u->normalizedRole() === 'manager' ? 'selected' : '' }}>Manager</option>
                                                <option value="ca" {{ $u->normalizedRole() === 'ca' ? 'selected' : '' }}>CA / Auditor</option>
                                            </select>
                                            <input type="password" form="edit-user-{{ $u->id }}" name="password" placeholder="New password (optional)" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-app); color:var(--text-main)">
                                        </div>
                                    </td>
                                    <td style="padding:12px 16px; text-align:right">
                                        <form id="edit-user-{{ $u->id }}" action="{{ route('settings.users.update', $u) }}" method="POST" style="display:none">
                                            @csrf
                                            @method('PATCH')
                                        </form>
                                        <div x-show="!editingUser" style="display:flex; justify-content:flex-end; gap:10px; align-items:center">
                                            <button type="button" @click="editingUser = true" style="color:var(--accent); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Edit</button>
                                            @if($u->id !== auth()->id())
                                                <form action="{{ route('settings.users.destroy', $u) }}" method="POST" onsubmit="return confirm('Delete user {{ $u->name }}?');" style="margin:0">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                                </form>
                                            @endif
                                        </div>
                                        <div x-show="editingUser" style="display:none; justify-content:flex-end; gap:8px; align-items:center">
                                            <button type="button" @click="editingUser = false" style="padding:4px 10px; background:transparent; border:1px solid var(--border-color); color:var(--text-muted); font-size:12px; border-radius:2px; cursor:pointer">Cancel</button>
                                            <button type="submit" form="edit-user-{{ $u->id }}" style="padding:4px 10px; background:var(--text-main); color:var(--bg-card); border:none; font-size:12px; font-weight:500; border-radius:2px; cursor:pointer">Save</button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif
    </div>
</x-app-layout>
