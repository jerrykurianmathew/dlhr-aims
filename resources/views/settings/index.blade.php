<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">System</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">{{ auth()->user()?->isAdmin() ? 'Masters, Users & Profile' : 'My Profile' }}</h1>
        </div>
    </x-slot>

    @php
        $initialTab = auth()->user()?->isAdmin()
            ? (session('settings_tab', request()->query('tab', 'property')))
            : 'admin';
        if (!in_array($initialTab, ['property', 'financial', 'users', 'zoho', 'admin'], true)) {
            $initialTab = auth()->user()?->isAdmin() ? 'property' : 'admin';
        }
    @endphp
    <div x-data="{ tab: '{{ $initialTab }}' }" style="display:flex; flex-direction:column; gap:24px; max-width:960px">
        
        <!-- Tabs Navigation -->
        <div style="display:flex; gap:16px; border-bottom:1px solid var(--border-color); flex-wrap:wrap">
            @if(auth()->user()?->isAdmin())
                <button type="button" @click="tab = 'property'" :style="tab === 'property' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Property Details</button>
                <button type="button" @click="tab = 'financial'" :style="tab === 'financial' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Financial Settings</button>
                <button type="button" @click="tab = 'zoho'" :style="tab === 'zoho' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Zoho Books</button>
                <button type="button" @click="tab = 'users'" :style="tab === 'users' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">Users &amp; Access Levels</button>
            @endif
            <button type="button" @click="tab = 'admin'" :style="tab === 'admin' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:12px 16px; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:14px; transition:all 0.2s; margin-bottom:-1px">My Profile</button>
        </div>

        <!-- Property Settings -->
        <div x-show="tab === 'property'" style="display:flex; flex-direction:column; gap:20px">
        <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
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
                    <div style="padding-top:12px; border-top:1px dashed var(--border-color); font-size:12px; font-weight:600; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.05em">
                        Invoice Bank &amp; UPI QR Payment Details
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">UPI ID <span style="font-weight:400">(prints dynamic QR on unpaid Invoice PDFs)</span></label>
                            <input type="text" name="property_upi_id" value="{{ old('property_upi_id', $propertySettings['property_upi_id'] ?? '') }}" placeholder="e.g. resort@upi" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Bank Name</label>
                            <input type="text" name="property_bank_name" value="{{ old('property_bank_name', $propertySettings['property_bank_name'] ?? '') }}" placeholder="e.g. Federal Bank, Munnar" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Bank Account Number</label>
                            <input type="text" name="property_bank_account" value="{{ old('property_bank_account', $propertySettings['property_bank_account'] ?? '') }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">IFSC Code</label>
                            <input type="text" name="property_bank_ifsc" value="{{ old('property_bank_ifsc', $propertySettings['property_bank_ifsc'] ?? '') }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                        </div>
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
        @if(auth()->user()?->isAdmin())
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; padding:16px 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px">
                <div>
                    <div style="font-size:14px; font-weight:600">Database Backup (Sanitized JSON)</div>
                    <div style="font-size:12px; color:var(--text-muted); margin-top:2px">Downloads invoices, advances, expenses, clients, rooms, recurring templates &amp; logs. Excludes passwords and Zoho OAuth secrets.</div>
                </div>
                <a href="{{ route('settings.backup') }}" style="padding:8px 14px; background:var(--accent); color:white; font-size:12.5px; font-weight:500; border-radius:2px; text-decoration:none">Download JSON Backup</a>
            </div>
        @endif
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

        <div x-show="tab === 'financial'" style="display:none; flex-direction:column; gap:20px">
            <!-- Accounting Period Lock (Filing Freeze) -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                    <div>
                        <h2 style="margin:0; font-size:15px; font-weight:600">Accounting Period Lock (GST Filing Freeze)</h2>
                        <div style="font-size:12px; color:var(--text-muted); margin-top:2px">Blocks creating, editing, cancelling, or deleting invoices, advances, expenses, and transfers on or before the lock date.</div>
                    </div>
                    @if(!empty($periodLockDate))
                        <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-warn-bg); color:var(--badge-warn-fg)">Locked up to {{ \Carbon\Carbon::parse($periodLockDate)->format('d M Y') }}</span>
                    @else
                        <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Unlocked</span>
                    @endif
                </div>
                <div style="padding:16px 20px; display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; justify-content:space-between">
                    <form action="{{ route('settings.period-lock') }}" method="POST" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap; margin:0">
                        @csrf
                        <div style="display:flex; flex-direction:column; gap:6px">
                            <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Lock Books Up To (Inclusive)</label>
                            <input type="date" name="books_locked_until" value="{{ old('books_locked_until', $periodLockDate ?? \Carbon\Carbon::now()->subMonthNoOverflow()->endOfMonth()->toDateString()) }}" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                        </div>
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Set Lock Date</button>
                    </form>
                    <div style="display:flex; gap:10px; flex-wrap:wrap">
                        <form action="{{ route('settings.period-lock') }}" method="POST" style="margin:0">
                            @csrf
                            <input type="hidden" name="books_locked_until" value="{{ \Carbon\Carbon::now()->subMonthNoOverflow()->endOfMonth()->toDateString() }}">
                            <button type="submit" style="padding:8px 12px; background:var(--bg-app); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; border-radius:2px; cursor:pointer">Lock Last Month ({{ \Carbon\Carbon::now()->subMonthNoOverflow()->format('M Y') }})</button>
                        </form>
                        @if(!empty($periodLockDate))
                            <form action="{{ route('settings.period-lock') }}" method="POST" onsubmit="return confirm('Unlock the accounting period? Filed months will become editable again.');" style="margin:0">
                                @csrf
                                <input type="hidden" name="unlock" value="1">
                                <button type="submit" style="padding:8px 12px; background:transparent; color:oklch(0.6 0.15 20); border:1px solid oklch(0.6 0.15 20 / 0.4); font-size:12.5px; font-weight:500; border-radius:2px; cursor:pointer">Unlock Books</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <!-- GST Rates Master -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">GST Rates</h2>
                </div>
                <div style="padding:20px; display:flex; flex-direction:column; gap:16px">
                    <form action="{{ route('settings.gst') }}" method="POST" style="display:flex; gap:10px; flex-wrap:wrap">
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
                        <div style="display:flex; gap:10px; flex-wrap:wrap">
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
                        <select name="type" required style="width:100%; padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-main); min-width:0">
                            <option value="payment_method">Payment Method (Bank / Cash)</option>
                            <option value="income">Income Account</option>
                        </select>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" step="0.01" name="opening_balance" placeholder="Opening Bal ₹" style="padding:7px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-app); color:var(--text-main); min-width:0">
                            <input type="date" name="opening_balance_date" title="Opening balance as-of date" style="padding:7px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-app); color:var(--text-main); min-width:0">
                        </div>
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Add Account</button>
                    </form>
                    <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:8px">
                        @foreach($accounts as $account)
                            <li x-data="{ editing: false }" style="padding:8px 12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px">
                                <div x-show="!editing" style="display:flex; justify-content:space-between; align-items:center; gap:8px">
                                    <div>
                                        <div style="font-size:14px">{{ $account->name }}</div>
                                        <div style="font-size:11px; color:var(--text-muted); text-transform:uppercase">
                                            {{ str_replace('_', ' ', $account->type) }}
                                            @if((float) ($account->opening_balance ?? 0) != 0)
                                                · Open ₹{{ number_format((float) $account->opening_balance, 2) }}
                                            @endif
                                        </div>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:10px">
                                        <button type="button" @click="editing = true" style="color:var(--accent); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Edit</button>
                                        <form action="{{ route('settings.account.destroy', $account) }}" method="POST" style="margin:0">
                                            @csrf @method('DELETE')
                                            <button type="submit" style="color:oklch(0.6 0.15 20); background:transparent; border:none; cursor:pointer; font-size:12px; padding:0">Delete</button>
                                        </form>
                                    </div>
                                </div>
                                <form x-show="editing" style="display:none; flex-direction:column; gap:8px" action="{{ route('settings.account.update', $account) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <input type="text" name="name" value="{{ $account->name }}" required style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                    <select name="type" required style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                        <option value="payment_method" {{ $account->type === 'payment_method' ? 'selected' : '' }}>Payment Method</option>
                                        <option value="income" {{ $account->type === 'income' ? 'selected' : '' }}>Income Account</option>
                                    </select>
                                    <input type="number" step="0.01" name="opening_balance" value="{{ $account->opening_balance ?? 0 }}" placeholder="Opening Bal ₹" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-card); color:var(--text-main)">
                                    <input type="date" name="opening_balance_date" value="{{ $account->opening_balance_date }}" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; background:var(--bg-card); color:var(--text-main)">
                                    <div style="display:flex; justify-content:flex-end; gap:8px">
                                        <button type="button" @click="editing = false" style="padding:4px 10px; background:transparent; border:1px solid var(--border-color); color:var(--text-muted); font-size:12px; border-radius:2px; cursor:pointer">Cancel</button>
                                        <button type="submit" style="padding:4px 10px; background:var(--text-main); color:var(--bg-card); border:none; font-size:12px; font-weight:500; border-radius:2px; cursor:pointer">Save</button>
                                    </div>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
        </div>

        @if(auth()->user()?->isAdmin())
        <!-- Zoho Books Integration -->
        <div x-show="tab === 'zoho'" style="display:none; flex-direction:column; gap:20px">
            <!-- Connection Status Banner -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 20px; border-radius:2px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px">
                <div>
                    <div style="font-size:14px; font-weight:600; display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                        Zoho Books Sync
                        @if($zohoSettings['connected'])
                            <span class="aims-pill" style="padding:2px 8px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Connected</span>
                        @else
                            <span class="aims-pill" style="padding:2px 8px; font-size:11px; background:var(--badge-warn-bg); color:var(--badge-warn-fg)">Not Connected</span>
                        @endif
                    </div>
                    <div style="font-size:12px; color:var(--text-muted); margin-top:4px">
                        Auto-syncs created invoices, payments (initial, split &amp; subsequent), operational expenses, and Owner Drawings to Zoho Books.
                    </div>
                </div>
                <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap">
                    @if($zohoSettings['has_client_credentials'])
                        <a href="{{ route('settings.zoho.connect') }}" style="padding:8px 14px; background:var(--accent); color:white; font-size:12.5px; font-weight:500; border-radius:2px; text-decoration:none">
                            {{ $zohoSettings['connected'] ? 'Reconnect Zoho OAuth' : 'Connect via Zoho OAuth' }}
                        </a>
                    @endif
                    @if($zohoSettings['connected'])
                        <form action="{{ route('settings.zoho.fetch-metadata') }}" method="POST" style="margin:0">
                            @csrf
                            <button type="submit" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); font-size:12.5px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Fetch Zoho Accounts &amp; Taxes</button>
                        </form>
                        <form action="{{ route('settings.zoho.disconnect') }}" method="POST" onsubmit="return confirm('Disconnect Zoho Books? Existing synced IDs are preserved.');" style="margin:0">
                            @csrf
                            <button type="submit" style="padding:8px 14px; background:transparent; color:oklch(0.6 0.15 20); border:1px solid oklch(0.6 0.15 20 / 0.3); font-size:12.5px; font-weight:500; border-radius:2px; cursor:pointer">Disconnect</button>
                        </form>
                    @endif
                </div>
            </div>

            <!-- API Credentials -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Zoho API Credentials</h2>
                </div>
                <div style="padding:20px; display:flex; flex-direction:column; gap:16px">
                    <div style="padding:10px 12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px; font-size:12px; color:var(--text-muted)">
                        <strong>Authorized Redirect URI</strong> (paste into Zoho API Console → Server-based Application):
                        <div style="font-family:'IBM Plex Mono',monospace; color:var(--text-main); margin-top:4px; word-break:break-all">{{ $zohoSettings['redirect_uri'] }}</div>
                    </div>

                    <form action="{{ route('settings.zoho.save') }}" method="POST" autocomplete="off" style="display:flex; flex-direction:column; gap:16px">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div style="display:flex; flex-direction:column; gap:6px">
                                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Client ID *</label>
                                <input type="text" name="client_id" autocomplete="off" value="{{ old('client_id', $zohoSettings['client_id']) }}" required placeholder="1000.XXXX..." style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px">
                                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Client Secret {{ $zohoSettings['has_client_secret'] ? '(saved — leave blank to keep)' : '*' }}</label>
                                <input type="password" name="client_secret" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" placeholder="{{ $zohoSettings['has_client_secret'] ? '••••••••••••••••' : 'Enter Zoho Client Secret' }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                                @if(!empty($zohoSettings['secret_corrupted']))
                                    <span style="font-size:11.5px; color:oklch(0.6 0.15 20)">Stored secret could not be decrypted — please re-enter and save it.</span>
                                @elseif(!empty($zohoSettings['client_secret_preview']))
                                    <span style="font-size:11.5px; color:var(--text-muted)">Saved: <code style="font-family:'IBM Plex Mono',monospace">{{ $zohoSettings['client_secret_preview'] }}</code></span>
                                @endif
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div style="display:flex; flex-direction:column; gap:6px">
                                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Organization ID *</label>
                                <input type="text" name="organization_id" autocomplete="off" value="{{ old('organization_id', $zohoSettings['organization_id']) }}" required placeholder="600XXXXXXXX" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px">
                                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Zoho Data Center *</label>
                                <select name="dc" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13.5px; background:var(--bg-app); color:var(--text-main)">
                                    <option value="in" {{ $zohoSettings['dc'] === 'in' ? 'selected' : '' }}>India (.in)</option>
                                    <option value="com" {{ $zohoSettings['dc'] === 'com' ? 'selected' : '' }}>US / Global (.com)</option>
                                    <option value="eu" {{ $zohoSettings['dc'] === 'eu' ? 'selected' : '' }}>Europe (.eu)</option>
                                    <option value="com.au" {{ $zohoSettings['dc'] === 'com.au' ? 'selected' : '' }}>Australia (.com.au)</option>
                                    <option value="jp" {{ $zohoSettings['dc'] === 'jp' ? 'selected' : '' }}>Japan (.jp)</option>
                                </select>
                            </div>
                        </div>

                        <label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer">
                            <input type="checkbox" name="auto_sync" value="1" {{ $zohoSettings['auto_sync'] ? 'checked' : '' }}>
                            <span>Automatically sync new invoices &amp; payments to Zoho Books on creation</span>
                        </label>

                        <div style="display:flex; justify-content:flex-end">
                            <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Save Zoho Credentials</button>
                        </div>
                    </form>

                    @if($zohoSettings['has_client_credentials'])
                        <div style="border-top:1px dashed var(--border-color); padding-top:16px">
                            <form action="{{ route('settings.zoho.grant-token') }}" method="POST" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap">
                                @csrf
                                <div style="flex:1; min-width:240px; display:flex; flex-direction:column; gap:6px">
                                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Or Connect via Self-Client Grant Code (<code style="font-size:11px">ZohoBooks.fullaccess.all</code>) — Self-Client only; for a Server-based Application use "Connect via Zoho OAuth" above</label>
                                    <input type="text" name="grant_code" required placeholder="1000.xxxxxxxxxxxxxxxxxxxx" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                                </div>
                                <button type="submit" style="padding:8px 16px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); font-size:13px; font-weight:500; border-radius:2px; cursor:pointer">Exchange Grant Code</button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Account & GST Mappings -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Account &amp; GST Tax Mappings</h2>
                </div>
                <form action="{{ route('settings.zoho.mappings') }}" method="POST" style="padding:20px; display:flex; flex-direction:column; gap:20px">
                    @csrf
                    <div>
                        <div style="font-size:13px; font-weight:600; margin-bottom:8px">Payment Accounts Mapping</div>
                        <div style="font-size:12px; color:var(--text-muted); margin-bottom:10px">Cash accounts default to <strong>Petty Cash (cash)</strong>; Bank accounts default to <strong>Dream Land Hill Residency (upi)</strong>.</div>
                        <div style="overflow-x:auto">
                            <table style="width:100%; border-collapse:collapse; font-size:13px; text-align:left">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">AIMS Account</th>
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">Zoho Books Account</th>
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">Zoho Payment Mode</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($accounts->where('type', 'payment_method') as $account)
                                        @php
                                            $defaultMode = preg_match('/cash/i', $account->name) ? 'cash' : 'upi';
                                            $selectedMode = $account->zoho_payment_mode ?: $defaultMode;
                                        @endphp
                                        <tr style="border-bottom:1px solid var(--border-color)">
                                            <td style="padding:10px 12px; font-weight:500">{{ $account->name }}</td>
                                            <td style="padding:10px 12px">
                                                @if(count($zohoSettings['cached_accounts']) > 0)
                                                    <select name="accounts[{{ $account->id }}][zoho_account_id]" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                                        <option value="">-- Not Mapped --</option>
                                                        @foreach($zohoSettings['cached_accounts'] as $za)
                                                            <option value="{{ $za['account_id'] }}" {{ $account->zoho_account_id === $za['account_id'] ? 'selected' : '' }}>
                                                                {{ $za['account_name'] }} ({{ strtoupper($za['account_type']) }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" name="accounts[{{ $account->id }}][zoho_account_id]" value="{{ $account->zoho_account_id }}" placeholder="Click Fetch Zoho Accounts above or enter ID" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                                                @endif
                                            </td>
                                            <td style="padding:10px 12px">
                                                <select name="accounts[{{ $account->id }}][zoho_payment_mode]" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                                    @foreach(['cash' => 'Cash', 'upi' => 'UPI', 'banktransfer' => 'Bank Transfer', 'bankremittance' => 'Bank Remittance', 'creditcard' => 'Credit Card', 'check' => 'Cheque', 'others' => 'Others'] as $modeVal => $modeLabel)
                                                        <option value="{{ $modeVal }}" {{ $selectedMode === $modeVal ? 'selected' : '' }}>{{ $modeLabel }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <div style="font-size:13px; font-weight:600; margin-bottom:8px">Expense Categories Mapping</div>
                        <div style="font-size:12px; color:var(--text-muted); margin-bottom:10px">Operational categories post to <strong>Zoho Expenses</strong>; non-operational categories post as <strong>Owner Drawings</strong> (Equity) via Zoho Banking.</div>
                        <div style="overflow-x:auto">
                            <table style="width:100%; border-collapse:collapse; font-size:13px; text-align:left">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">AIMS Category</th>
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">Zoho Books Expense / Equity Account</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($expenseCategories as $category)
                                        <tr style="border-bottom:1px solid var(--border-color)">
                                            <td style="padding:10px 12px; font-weight:500">
                                                {{ $category->name }}
                                                @if(!$category->is_operational)
                                                    <span class="aims-pill" style="margin-left:6px; padding:1px 6px; font-size:10.5px; background:var(--badge-warn-bg); color:var(--badge-warn-fg)">Owner Drawings</span>
                                                @endif
                                            </td>
                                            <td style="padding:10px 12px">
                                                @if(count($zohoSettings['cached_expense_accounts'] ?? []) > 0)
                                                    <select name="expense_categories[{{ $category->id }}][zoho_account_id]" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                                        <option value="">-- Not Mapped --</option>
                                                        @foreach($zohoSettings['cached_expense_accounts'] as $zea)
                                                            <option value="{{ $zea['account_id'] }}" {{ $category->zoho_account_id === $zea['account_id'] ? 'selected' : '' }}>
                                                                {{ $zea['account_name'] }} ({{ str_replace('_', ' ', strtoupper($zea['account_type'])) }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" name="expense_categories[{{ $category->id }}][zoho_account_id]" value="{{ $category->zoho_account_id }}" placeholder="Click Fetch Zoho Accounts above or enter ID" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <div style="font-size:13px; font-weight:600; margin-bottom:8px">GST Rates Mapping</div>
                        <div style="overflow-x:auto">
                            <table style="width:100%; border-collapse:collapse; font-size:13px; text-align:left">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">AIMS GST Rate</th>
                                        <th style="padding:8px 12px; color:var(--text-muted); font-weight:500">Zoho Books Tax / Tax Group</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($gstRates as $rate)
                                        <tr style="border-bottom:1px solid var(--border-color)">
                                            <td style="padding:10px 12px; font-weight:500">{{ $rate->name }} ({{ $rate->rate_percentage }}%)</td>
                                            <td style="padding:10px 12px">
                                                @if((float) $rate->rate_percentage <= 0)
                                                    <span style="font-size:12px; color:var(--text-muted)">0% (No tax needed)</span>
                                                    <input type="hidden" name="gst_rates[{{ $rate->id }}][zoho_tax_id]" value="">
                                                @elseif(count($zohoSettings['cached_taxes']) > 0)
                                                    <select name="gst_rates[{{ $rate->id }}][zoho_tax_id]" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                                                        <option value="">-- Not Mapped --</option>
                                                        @foreach($zohoSettings['cached_taxes'] as $zt)
                                                            <option value="{{ $zt['tax_id'] }}" {{ $rate->zoho_tax_id === $zt['tax_id'] ? 'selected' : '' }}>
                                                                {{ $zt['tax_name'] }} ({{ $zt['tax_percentage'] }}%{{ $zt['tax_type'] ? ' — ' . $zt['tax_type'] : '' }})
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input type="text" name="gst_rates[{{ $rate->id }}][zoho_tax_id]" value="{{ $rate->zoho_tax_id }}" placeholder="Click Fetch Zoho Taxes above or enter ID" style="width:100%; padding:6px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:12.5px; font-family:'IBM Plex Mono',monospace; background:var(--bg-app); color:var(--text-main)">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div style="font-size:11.5px; color:var(--text-muted)">
                            Walk-in Guest Zoho Contact ID: <code style="font-family:'IBM Plex Mono',monospace">{{ $zohoSettings['walkin_contact_id'] ?: 'Auto-created on first guest invoice' }}</code>
                        </div>
                        <button type="submit" style="padding:8px 16px; background:var(--text-main); color:var(--bg-card); font-size:13px; font-weight:500; border:none; border-radius:2px; cursor:pointer">Save Mappings</button>
                    </div>
                </form>
            </div>

            <!-- Recent Zoho Sync Events -->
            <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; overflow:hidden">
                <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap">
                    <h2 style="margin:0; font-size:15px; font-weight:600">Recent Zoho Sync Events</h2>
                    <a href="{{ route('event-logs.index', ['source' => 'zoho']) }}" style="font-size:12.5px; color:var(--accent); text-decoration:none; font-weight:500">View Full Event Log →</a>
                </div>
                <div style="overflow-x:auto">
                    <table style="width:100%; border-collapse:collapse; font-size:12.5px; text-align:left">
                        <thead>
                            <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                <th style="padding:8px 16px; color:var(--text-muted); font-weight:500">Time</th>
                                <th style="padding:8px 16px; color:var(--text-muted); font-weight:500">Status</th>
                                <th style="padding:8px 16px; color:var(--text-muted); font-weight:500">Event</th>
                                <th style="padding:8px 16px; color:var(--text-muted); font-weight:500">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentZohoEvents ?? [] as $ev)
                                @php
                                    $evBadge = match ($ev->level) {
                                        'success' => 'background:var(--badge-success-bg); color:var(--badge-success-fg);',
                                        'error' => 'background:var(--badge-danger-bg); color:var(--badge-danger-fg);',
                                        'warning' => 'background:var(--badge-warn-bg); color:var(--badge-warn-fg);',
                                        default => 'background:var(--badge-neutral-bg); color:var(--badge-neutral-fg);',
                                    };
                                @endphp
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:9px 16px; white-space:nowrap; font-family:'IBM Plex Mono',monospace; font-size:11.5px; color:var(--text-muted)">{{ $ev->created_at?->timezone(config('app.timezone'))->format('d M H:i:s') }}</td>
                                    <td style="padding:9px 16px"><span class="aims-pill" style="padding:2px 7px; font-size:10.5px; text-transform:uppercase; {{ $evBadge }}">{{ $ev->level }}</span></td>
                                    <td style="padding:9px 16px; font-family:'IBM Plex Mono',monospace; font-size:11.5px">{{ $ev->event }}</td>
                                    <td style="padding:9px 16px; word-break:break-word">{{ $ev->message }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="padding:20px 16px; text-align:center; color:var(--text-muted)">No Zoho sync events recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endif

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
                    <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.05em; color:var(--color-positive); margin-bottom:6px">2. Manager</div>
                    <div style="font-size:12.5px; color:var(--text-muted); line-height:1.45">Can create &amp; edit Invoices, Payments, Operational Expenses, Advances, Clients &amp; Rooms. <strong>No access</strong> to Reports, Total Sums, or Owner Drawings.</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px; border-radius:2px">
                    <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.05em; color:var(--color-purple); margin-bottom:6px">3. CA / Auditor</div>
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
                                        <span x-show="!editingUser" class="aims-pill" style="padding:3px 10px; font-size:11px; text-transform:uppercase; background:var(--badge-neutral-bg); color:var(--accent)">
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
