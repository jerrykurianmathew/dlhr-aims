@php
    $gstRateMap = $gstRates->mapWithKeys(fn ($r) => [$r->id => (float) $r->rate_percentage]);
    $clientNameMap = $clients->mapWithKeys(fn ($c) => [$c->id => $c->name]);
@endphp
<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('advances.index') }}" style="color:inherit; text-decoration:none">Advances</a> / Edit
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">
                Edit Advance {{ $advance->receipt_number ? '(' . $advance->receipt_number . ')' : '#' . $advance->id }}
            </h1>
        </div>
    </x-slot>

    <div style="max-width:640px; display:flex; flex-direction:column; gap:16px"
         x-data="{
            amount: '{{ old('amount', $advance->amount) }}',
            gstRateId: '{{ old('gst_rate_id', $advance->gst_rate_id ?? '') }}',
            clientId: '{{ old('client_id', $advance->client_id ?? '') }}',
            customerName: @js(old('customer_name', $advance->customer_name)),
            gstRates: @js($gstRateMap),
            clientNames: @js($clientNameMap),
            onClientChange() {
                if (this.clientId && this.clientNames[this.clientId]) {
                    this.customerName = this.clientNames[this.clientId];
                }
            },
            get gstPercent() {
                return parseFloat(this.gstRates[this.gstRateId] || 0);
            },
            get totalAmount() {
                const val = parseFloat(this.amount);
                return isNaN(val) || val < 0 ? 0 : Math.round(val * 100) / 100;
            },
            get taxableAmount() {
                if (this.gstPercent <= 0) return this.totalAmount;
                return Math.round((this.totalAmount / (1 + this.gstPercent / 100)) * 100) / 100;
            },
            get gstAmount() {
                return Math.round((this.totalAmount - this.taxableAmount) * 100) / 100;
            },
            get halfGst() {
                return Math.round((this.gstAmount / 2) * 100) / 100;
            },
            money(v) {
                return Number(v || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
         }">

        @if(!empty($advance->zoho_payment_id))
            <div style="padding:12px 16px; border:1px solid var(--alert-warn-bd); background:var(--alert-warn-bg); color:var(--alert-warn-fg); font-size:12.5px; border-radius:2px">
                <strong>Already synced to Zoho Books</strong> (Payment ID: <code style="font-family:'IBM Plex Mono',monospace">{{ $advance->zoho_payment_id }}</code>).
                Changes to amount, receipt date, GST rate, client, or payment method here will <strong>not</strong> update the existing Zoho receipt voucher automatically.
            </div>
        @endif

        <form action="{{ route('advances.update', $advance) }}" method="POST" class="p-4 sm:p-8" style="display:flex; flex-direction:column; gap:24px; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Receipt Date <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="date" name="date" value="{{ old('date', $advance->date) }}" required style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Check-in / Booking Date</label>
                    <input type="date" name="booking_date" value="{{ old('booking_date', $advance->booking_date) }}" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('booking_date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Check-out Date <span style="font-weight:400">(for calendar)</span></label>
                    <input type="date" name="check_out_date" value="{{ old('check_out_date', $advance->check_out_date) }}" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('check_out_date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Guest Phone <span style="font-weight:400">(for WhatsApp)</span></label>
                    <input type="text" name="guest_phone" value="{{ old('guest_phone', $advance->guest_phone) }}" placeholder="e.g. 9876543210" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('guest_phone') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Total Amount Received, incl. GST (₹) <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="amount" x-model="amount" required placeholder="0.00" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('amount') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">GST Rate (Receipt Voucher)</label>
                    <select name="gst_rate_id" x-model="gstRateId" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">No GST / Exempt (0%)</option>
                        @foreach($gstRates as $rate)
                            <option value="{{ $rate->id }}">{{ $rate->name }} ({{ rtrim(rtrim(number_format($rate->rate_percentage, 2), '0'), '.') }}%)</option>
                        @endforeach
                    </select>
                    @error('gst_rate_id') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div x-show="totalAmount > 0" style="padding:12px 14px; border:1px dashed var(--border-color); background:var(--bg-app); border-radius:2px; font-size:12.5px; display:flex; flex-wrap:wrap; justify-content:space-between; gap:8px">
                <span style="color:var(--text-muted)">GST Split (Sec 13(2) Receipt Voucher):</span>
                <span style="font-family:'IBM Plex Mono',monospace; font-weight:500">
                    Base ₹<span x-text="money(taxableAmount)"></span>
                    <template x-if="gstPercent > 0">
                        <span>
                            + CGST ₹<span x-text="money(halfGst)"></span>
                            + SGST ₹<span x-text="money(gstAmount - halfGst)"></span>
                        </span>
                    </template>
                    = ₹<span x-text="money(totalAmount)"></span>
                </span>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Payment Method <span style="font-weight:400">(required for Zoho Books sync)</span></label>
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

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Client (Optional — B2B / GST)</label>
                    <select name="client_id" x-model="clientId" @change="onClientChange()" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">Walk-in Guest (One-time)</option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}">{{ $client->name }}@if($client->company_name) ({{ $client->company_name }})@endif</option>
                        @endforeach
                    </select>
                    @error('client_id') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Customer Name <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="text" name="customer_name" x-model="customerName" required placeholder="Customer's full name" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('customer_name') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Booking Source / Channel</label>
                    <select name="source" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">Unspecified</option>
                        @foreach(\App\Support\IndianMoney::BOOKING_SOURCES as $src)
                            <option value="{{ $src }}" {{ old('source', $advance->source) === $src ? 'selected' : '' }}>{{ $src }}</option>
                        @endforeach
                    </select>
                    @error('source') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px; justify-content:flex-end">
                    <label style="display:flex; align-items:flex-start; gap:8px; font-size:12.5px; color:var(--text-muted); cursor:pointer; padding-bottom:6px">
                        <input type="checkbox" name="allow_overlap" value="1" {{ old('allow_overlap') ? 'checked' : '' }} style="margin-top:2px">
                        <span>Allow intentional room overlap (double-booking override)</span>
                    </label>
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Notes <span style="font-weight:400">(optional)</span></label>
                <textarea name="notes" rows="2" placeholder="Driver contact, special requests, payment reference..." style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">{{ old('notes', $advance->notes) }}</textarea>
                @error('notes') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="margin-top:10px; padding-top:24px; border-top:1px solid var(--border-color); display:flex; justify-content:flex-end; gap:12px">
                <a href="{{ route('advances.index') }}" style="padding:10px 16px; font-size:13.5px; font-weight:500; color:var(--text-muted); text-decoration:none; border:1px solid var(--border-color); border-radius:2px">Cancel</a>
                <button type="submit" style="padding:10px 24px; font-size:13.5px; font-weight:500; color:var(--bg-card); background:var(--text-main); border:none; border-radius:2px; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Advance</button>
            </div>
        </form>
    </div>
</x-app-layout>
