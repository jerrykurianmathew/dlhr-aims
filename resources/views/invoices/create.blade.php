<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('invoices.index') }}">Invoices</a> / Builder
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">New Invoice</h1>
        </div>
    </x-slot>

    <div x-data="invoiceBuilder()" style="max-width:1000px">
        <form action="{{ route('invoices.store') }}" method="POST" id="invoiceForm" style="display:flex; flex-direction:column; gap:24px">
            @csrf

            <div class="flex flex-col lg:flex-row gap-5">
                <!-- Left Column: Primary Details -->
                <div style="flex:2; display:flex; flex-direction:column; gap:20px">
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); padding:24px; display:flex; flex-direction:column; gap:16px">
                        <div style="font-size:14px; font-weight:600; border-bottom:1px solid var(--border-color); padding-bottom:8px; margin-bottom:8px">Billing Details</div>
                        
                        <div class="flex flex-col md:flex-row gap-4">
                            <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                                <label style="font-size:12px; font-weight:500">Invoice Number <span style="font-size:10.5px; color:var(--text-muted); font-weight:400">(auto-updates by month)</span></label>
                                <input type="text" name="invoice_number" x-model="invoice_number" readonly style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-muted); font-family:'IBM Plex Mono',monospace">
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                                <label style="font-size:12px; font-weight:500">Invoice Date *</label>
                                <input type="date" name="invoice_date" x-model="invoice_date" @change="fetchAdvances(); calculateTotals()" required style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main)">
                            </div>
                        </div>

                        <div class="flex flex-col md:flex-row gap-4">
                            <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                                <label style="font-size:12px; font-weight:500">Check-in Date</label>
                                <input type="date" name="check_in_date" x-model="check_in_date" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main)">
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                                <label style="font-size:12px; font-weight:500">Check-out Date</label>
                                <input type="date" name="check_out_date" x-model="check_out_date" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main)">
                            </div>
                            <div style="display:flex; flex-direction:column; gap:6px; flex:1">
                                <label style="font-size:12px; font-weight:500">Booking Source</label>
                                <select name="source" x-model="source" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main)">
                                    <option value="">Unspecified</option>
                                    @foreach(\App\Support\IndianMoney::BOOKING_SOURCES as $src)
                                        <option value="{{ $src }}">{{ $src }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div style="display:flex; flex-direction:column; gap:8px">
                            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px">
                                <label style="font-size:12px; font-weight:500">Client *</label>
                                <div style="display:flex; gap:8px; font-size:11px">
                                    <button type="button" @click="clientMode = 'select'" :style="clientMode === 'select' ? 'font-weight:600; color:var(--text-main); text-decoration:underline' : 'color:var(--text-muted)'" style="background:none; border:none; padding:0; cursor:pointer">Select Existing</button>
                                    <span style="color:var(--border-color)">|</span>
                                    <button type="button" @click="clientMode = 'custom'" :style="clientMode === 'custom' ? 'font-weight:600; color:var(--text-main); text-decoration:underline' : 'color:var(--text-muted)'" style="background:none; border:none; padding:0; cursor:pointer">+ Quick One-Time Client</button>
                                </div>
                            </div>

                            <div x-show="clientMode === 'select'">
                                <select name="client_id" x-model="selectedClientId" :disabled="clientMode !== 'select'" :required="clientMode === 'select'" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main); width:100%">
                                    <option value="">Select a client...</option>
                                    @foreach($clients as $client)
                                        <option value="{{ $client->id }}" {{ old('client_id') == $client->id ? 'selected' : '' }}>{{ $client->name }} ({{ $client->phone ?? $client->email }})</option>
                                    @endforeach
                                </select>
                                <div x-show="isInterStateClient()" style="margin-top:4px; font-size:11.5px; color:var(--color-info); font-weight:500">
                                    Inter-state GSTIN detected (outside Kerala 32) — saved invoice will charge <strong>IGST</strong> instead of CGST + SGST.
                                </div>
                            </div>

                            <div x-show="clientMode === 'custom'" style="display:flex; flex-direction:column; gap:4px">
                                <input type="text" name="client_name" x-model="customClientName" :disabled="clientMode !== 'custom'" :required="clientMode === 'custom'" placeholder="Enter client / guest name" value="{{ old('client_name') }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main); width:100%">
                                <span style="font-size:11px; color:var(--text-muted)">One-time client name for this invoice. Will not be saved into client directory.</span>
                            </div>
                        </div>
                    </div>

                    <div style="border:1px solid var(--border-color); background:var(--bg-card)">
                        <div style="padding:16px 24px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px">
                            <div style="font-size:14px; font-weight:600">Line Items</div>
                            <div style="display:flex; gap:8px">
                                <button type="button" @click="addAddonItem" style="padding:4px 10px; background:var(--bg-app); color:var(--text-main); border:1px solid var(--border-color); font-size:11px; font-weight:500; cursor:pointer; border-radius:2px">+ Add Charge / Extra</button>
                                <button type="button" @click="addItem" style="padding:4px 10px; background:var(--text-main); color:var(--bg-card); font-size:11px; font-weight:500; cursor:pointer; border:none; border-radius:2px">+ Add Room</button>
                            </div>
                        </div>
                        <datalist id="addon-presets">
                            @foreach(\App\Support\IndianMoney::ADDON_PRESETS as $preset)
                                <option value="{{ $preset['description'] }}">SAC {{ $preset['sac_code'] }}</option>
                            @endforeach
                        </datalist>
                        
                        <div style="padding:24px; display:flex; flex-direction:column; gap:20px">
                            <template x-for="(item, index) in items" :key="index">
                                <div style="display:flex; flex-direction:column; gap:12px; padding:16px; border:1px dashed var(--border-color); border-radius:4px; position:relative">
                                    <input type="hidden" :name="'items['+index+'][item_type]'" :value="item.item_type || 'room'">
                                    <button type="button" @click="removeItem(index)" style="position:absolute; top:12px; right:12px; background:transparent; border:none; color:oklch(0.6 0.15 20); font-size:18px; cursor:pointer; line-height:1" title="Remove">&times;</button>
                                    
                                    <div class="flex flex-col md:flex-row gap-3 md:items-end w-full">
                                        <div style="display:flex; flex-direction:column; gap:4px; flex:1" x-show="(item.item_type || 'room') === 'room'">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Room *</label>
                                            <select x-model="item.room_id" :name="'items['+index+'][room_id]'" :disabled="(item.item_type || 'room') !== 'room'" :required="(item.item_type || 'room') === 'room'" @change="updateBaseRate(index, $event.target.value)" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                                <option value="">Select room</option>
                                                @foreach($rooms as $room)
                                                    <option value="{{ $room->id }}" data-rate="{{ $room->base_rate }}">Room {{ $room->room_number }} ({{ $room->room_type }})</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:4px; flex:1.5" x-show="item.item_type === 'addon'">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Charge Description *</label>
                                            <input type="text" list="addon-presets" x-model="item.description" :name="'items['+index+'][description]'" :disabled="item.item_type !== 'addon'" :required="item.item_type === 'addon'" @input="applyAddonPreset(index, $event.target.value)" placeholder="e.g. Extra Bed, Campfire, Breakfast" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                        </div>
                                        <div class="flex flex-col gap-1 w-full md:w-[105px] shrink-0" x-show="item.item_type === 'addon'">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">SAC Code</label>
                                            <input type="text" x-model="item.sac_code" :name="'items['+index+'][sac_code]'" :disabled="item.item_type !== 'addon'" placeholder="996311" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; font-family:'IBM Plex Mono',monospace; background:var(--bg-card); color:var(--text-main); width:100%">
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:4px; flex:0.7">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)" x-text="item.item_type === 'addon' ? 'Qty *' : 'Nights *'"></label>
                                            <input type="number" min="1" x-model="item.nights" :name="'items['+index+'][nights]'" @input="calculateTotals()" required style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:4px; flex:0.9">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Rate (₹) *</label>
                                            <input type="number" step="0.01" min="0" x-model="item.base_rate" :name="'items['+index+'][base_rate]'" @input="calculateTotals()" required style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                        </div>
                                    </div>

                                    <div class="flex flex-col md:flex-row gap-3 w-full">
                                        <div class="flex flex-col gap-1 flex-1">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Discount Type</label>
                                            <select x-model="item.discount_type" :name="'items['+index+'][discount_type]'" @change="calculateTotals()" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                                <option value="">None</option>
                                                <option value="percentage">Percentage (%)</option>
                                                <option value="fixed">Fixed Amount (₹)</option>
                                            </select>
                                        </div>
                                        <div class="flex flex-col gap-1 flex-1">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Discount Value</label>
                                            <input type="number" step="0.01" min="0" x-model="item.discount_value" :name="'items['+index+'][discount_value]'" @input="calculateTotals()" style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%" :disabled="!item.discount_type">
                                        </div>
                                        <div class="flex flex-col gap-1 flex-1">
                                            <label style="font-size:11px; font-weight:500; color:var(--text-muted)">GST Rate *</label>
                                            <select x-model="item.gst_rate_id" :name="'items['+index+'][gst_rate_id]'" @change="calculateTotals()" required style="padding:6px 8px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main); width:100%">
                                                @foreach($gstRates as $rate)
                                                    <option value="{{ $rate->id }}" data-percent="{{ $rate->rate_percentage }}">{{ $rate->name }} ({{ $rate->rate_percentage }}%)</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    
                                    <div style="display:flex; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--border-color); margin-top:4px">
                                        <div style="font-size:12px; color:var(--text-muted)">Item Total: <strong style="color:var(--text-main); font-family:'Source Serif 4',serif; font-size:15px">₹<span x-text="formatMoney(itemTotal(index))"></span></strong></div>
                                    </div>
                                </div>
                            </template>
                            
                            <div x-show="items.length === 0" style="text-align:center; padding:20px; color:var(--text-muted); font-size:13px">
                                No items added. Click "Add Room" to begin.
                            </div>
                        </div>
                    </div>
                    
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); padding:24px; display:flex; flex-direction:column; gap:16px">
                        <div style="font-size:14px; font-weight:600; border-bottom:1px solid var(--border-color); padding-bottom:8px">Customer Notes</div>
                        <textarea name="customer_notes" rows="3" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main); resize:vertical" placeholder="Any terms, conditions, or remarks for the customer..."></textarea>
                    </div>
                </div>

                <!-- Right Column: Summary & Payment -->
                <div style="flex:1; display:flex; flex-direction:column; gap:20px">
                    <div style="border:1px solid var(--border-color); background:var(--bg-sidebar); position:sticky; top:80px">
                        <div style="padding:16px 20px; border-bottom:1px solid var(--border-color)">
                            <div style="font-size:14px; font-weight:600">Invoice Summary</div>
                        </div>
                        <div style="padding:20px; display:flex; flex-direction:column; gap:12px; font-size:13px">
                            <div style="display:flex; justify-content:space-between">
                                <span style="color:var(--text-muted)">Subtotal</span>
                                <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums">₹<span x-text="formatMoney(summary.subtotal)"></span></span>
                            </div>
                            <div style="display:flex; justify-content:space-between">
                                <span style="color:var(--text-muted)">Discount</span>
                                <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums; color:oklch(0.6 0.15 20)">-₹<span x-text="formatMoney(summary.discount)"></span></span>
                            </div>
                            <div style="display:flex; justify-content:space-between">
                                <span style="color:var(--text-muted)">Taxable Amount</span>
                                <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums">₹<span x-text="formatMoney(summary.taxable)"></span></span>
                            </div>
                            <div style="display:flex; justify-content:space-between">
                                <span style="color:var(--text-muted)">Total GST</span>
                                <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums">₹<span x-text="formatMoney(summary.gst)"></span></span>
                            </div>
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-top: 4px;">
                                <span style="color:var(--text-muted)">Adjustment</span>
                                <div style="display:flex; align-items:center;">
                                    <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums; margin-right:4px;">₹</span>
                                    <input type="number" step="0.01" name="adjustment" x-model="summary.adjustment" @input="calculateTotals()" style="width:70px; padding:4px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; font-family:'Source Serif 4',serif; text-align:right; background:var(--bg-card); color:var(--text-main);" placeholder="0.00">
                                </div>
                            </div>
                            <div style="height:1px; background:var(--border-color); margin:4px 0"></div>
                            <div style="display:flex; justify-content:space-between; font-weight:600; font-size:16px">
                                <span>Grand Total</span>
                                <span style="font-family:'Source Serif 4',serif; font-variant-numeric:tabular-nums; letter-spacing:-0.01em">₹<span x-text="formatMoney(summary.total)"></span></span>
                            </div>
                        </div>
                        
                        <div style="padding:20px; border-top:1px dashed var(--border-color); display:flex; flex-direction:column; gap:12px; background:var(--bg-card)">
                            <div style="font-size:13px; font-weight:600; margin-bottom:12px">Payment Details</div>
                            
                            <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:16px">
                                <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Advance Amount Applied (₹)</label>
                                <input type="number" step="0.01" min="0" name="advance_paid" x-model="summary.advance" readonly style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-app); color:var(--text-muted)">
                            </div>

                            <div x-show="applicableAdvances.length > 0" style="display:flex; flex-direction:column; gap:8px; margin-bottom:16px; padding:12px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px;">
                                <div style="font-size:11px; font-weight:600; color:var(--text-muted); text-transform:uppercase;">Applicable Advances</div>
                                <template x-for="adv in applicableAdvances" :key="adv.id">
                                    <label style="display:flex; align-items:flex-start; gap:8px; font-size:13px; cursor:pointer;">
                                        <input type="checkbox" :value="adv.id" x-model="appliedAdvanceIds" @change="fetchAdvances(); calculateTotals()" style="margin-top:2px;">
                                        <div>
                                            <div style="font-weight:500; color:var(--text-main)">₹<span x-text="formatMoney(adv.amount)"></span> - <span x-text="adv.customer_name"></span> <span x-show="adv.receipt_number" style="font-family:'IBM Plex Mono',monospace; font-size:10.5px; color:var(--accent)" x-text="'(' + adv.receipt_number + ')'"></span></div>
                                            <div style="font-size:11px; color:var(--text-muted)">Paid on: <span x-text="adv.date"></span> <span x-show="adv.booking_date">| Booking: <span x-text="adv.booking_date"></span></span> <span x-show="parseFloat(adv.gst_amount || 0) > 0">| incl. ₹<span x-text="formatMoney(adv.gst_amount)"></span> GST</span></div>
                                            <div x-show="hasClientMismatch(adv)" style="font-size:10.5px; color:var(--color-warning); margin-top:2px; font-weight:500">Client mismatch with invoice — match the advance's Client before Zoho sync.</div>
                                        </div>
                                    </label>
                                </template>
                            </div>

                            <!-- Hidden inputs for applied advances -->
                            <template x-for="id in appliedAdvanceIds" :key="id">
                                <input type="hidden" name="applied_advance_ids[]" :value="id">
                            </template>

                            <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:12px">
                                <label style="font-size:11px; font-weight:500; color:var(--text-muted)">Payment Date</label>
                                <input type="date" name="payment_date" x-model="payment_date" @input="paymentDateManuallyEdited = true" @change="paymentDateManuallyEdited = true" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main)">
                            </div>
                            
                            <div style="overflow-x:auto">
                            <table style="width:100%; border-collapse:collapse; margin-bottom:12px; font-size:11px">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <th style="text-align:left; padding:6px 4px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Deposit To</th>
                                        <th style="text-align:right; padding:6px 4px; font-weight:600; color:var(--text-muted); text-transform:uppercase">Amount Received</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td style="padding:6px 4px">
                                            <select name="payment_method_id" style="width:100%; padding:8px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                                <option value="">Pending / To be paid</option>
                                                @foreach($accounts as $account)
                                                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="padding:6px 4px">
                                            <input type="number" step="0.01" min="0" name="payment_amount" x-model="summary.paymentAmount" @input="calculateTotals()" style="width:100%; padding:8px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main); text-align:right" placeholder="0.00">
                                        </td>
                                    </tr>
                                    <tr x-show="showSplitPayment">
                                        <td style="padding:6px 4px">
                                            <select name="split_payment_method_id" style="width:100%; padding:8px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-card); color:var(--text-main)">
                                                <option value="">Select Account</option>
                                                @foreach($accounts as $account)
                                                    <option value="{{ $account->id }}">{{ $account->name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td style="padding:6px 4px">
                                            <input type="number" step="0.01" min="0" name="split_payment_amount" x-model="summary.splitAmount" @input="calculateTotals()" style="width:100%; padding:8px 10px; border:1px solid var(--border-color); border-radius:2px; font-size:14px; background:var(--bg-card); color:var(--text-main); text-align:right" placeholder="0.00">
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                            
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; padding:0 8px">
                                <div>
                                    <button type="button" @click="showSplitPayment = true" x-show="!showSplitPayment" style="background:transparent; border:none; color:var(--text-main); font-size:12px; font-weight:500; cursor:pointer; display:flex; align-items:center; gap:4px; padding:4px 0">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                                        Add Split Payment
                                    </button>
                                    <button type="button" @click="showSplitPayment = false; summary.splitAmount = ''; document.querySelector('input[name=split_payment_amount]').value = ''; document.querySelector('select[name=split_payment_method_id]').value = ''; calculateTotals()" x-show="showSplitPayment" style="background:transparent; border:none; color:oklch(0.6 0.15 20); font-size:12px; font-weight:500; cursor:pointer; display:flex; align-items:center; gap:4px; padding:4px 0">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                                        Remove Split Payment
                                    </button>
                                </div>
                                <div style="display:flex; flex-direction:column; gap:8px; text-align:right; font-size:12px">
                                    <div style="display:flex; justify-content:space-between; gap:20px; color:var(--text-main)">
                                        <div style="font-weight:600">Total (₹) :</div>
                                        <div style="font-variant-numeric:tabular-nums" x-text="formatMoney((parseFloat(summary.paymentAmount) || 0) + (parseFloat(summary.splitAmount) || 0))">0.00</div>
                                    </div>
                                    <div style="display:flex; justify-content:space-between; gap:20px; color:oklch(0.6 0.15 20)">
                                        <div>Balance Amount (₹) :</div>
                                        <div style="font-variant-numeric:tabular-nums" x-text="formatMoney(Math.max(0, summary.total - summary.advance - (parseFloat(summary.paymentAmount) || 0) - (parseFloat(summary.splitAmount) || 0)))">0.00</div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div style="padding:16px 20px; border-top:1px solid var(--border-color)">
                            <button type="submit" style="width:100%; padding:12px 16px; background:var(--accent); color:white; font-size:14px; font-weight:600; cursor:pointer; border:none; border-radius:2px; text-align:center" onmouseover="this.style.background='var(--accent-hover)'" onmouseout="this.style.background='var(--accent)'" :disabled="items.length === 0">
                                Save Invoice
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Pass PHP GST Rates to JS -->
    <script>
        window.gstRatesMap = {
            @foreach($gstRates as $rate)
                "{{ $rate->id }}": {{ $rate->rate_percentage }},
            @endforeach
        };
        
        window.unconsumedAdvancesMap = @json($unconsumedAdvances);
        window.prefillAdvance = @json($prefillAdvance ?? null);
        window.clientGstMap = @json($clients->mapWithKeys(fn ($c) => [(string) $c->id => (string) ($c->gst_number ?? '')]));
        window.addonPresets = @json(\App\Support\IndianMoney::ADDON_PRESETS);

        function invoiceBuilder() {
            const pf = window.prefillAdvance;
            const defaultGstId = '{{ $gstRates->first()->id ?? "" }}';
            const initialItems = (pf && pf.rooms && pf.rooms.length > 0)
                ? pf.rooms.map(r => ({
                    item_type: 'room',
                    room_id: String(r.room_id),
                    description: '',
                    sac_code: '996311',
                    nights: r.nights || 1,
                    base_rate: r.base_rate || 0,
                    discount_type: 'fixed',
                    discount_value: 0,
                    amount: 0,
                    gst_rate_id: String(pf.gst_rate_id || defaultGstId),
                    cgst: 0,
                    sgst: 0,
                    total: 0
                }))
                : [{ item_type: 'room', room_id: '', description: '', sac_code: '996311', nights: 1, base_rate: 0, discount_type: 'fixed', discount_value: 0, amount: 0, gst_rate_id: defaultGstId, cgst: 0, sgst: 0, total: 0 }];

            return {
                invoice_number: @js(old('invoice_number', $invoiceNumber)),
                lastNumberYm: '{{ \Carbon\Carbon::parse(old('invoice_date', date('Y-m-d')))->format('ym') }}',
                clientMode: pf ? (pf.client_id ? 'select' : 'custom') : '{{ old('client_name') ? 'custom' : 'select' }}',
                selectedClientId: pf && pf.client_id ? String(pf.client_id) : '{{ old('client_id', '') }}',
                customClientName: pf && !pf.client_id ? (pf.customer_name || '') : @js(old('client_name', '')),
                invoice_date: '{{ old('invoice_date', date('Y-m-d')) }}',
                check_in_date: pf ? (pf.check_in_date || '') : '{{ old('check_in_date', '') }}',
                check_out_date: pf ? (pf.check_out_date || '') : '{{ old('check_out_date', '') }}',
                source: pf && pf.source ? pf.source : @js(old('source', 'Direct')),
                payment_date: '{{ old('payment_date', old('invoice_date', date('Y-m-d'))) }}',
                paymentDateManuallyEdited: {{ old('payment_date') && old('payment_date') !== old('invoice_date', date('Y-m-d')) ? 'true' : 'false' }},
                applicableAdvances: [],
                appliedAdvanceIds: pf ? [String(pf.id)] : [],
                items: initialItems,
                showSplitPayment: false,
                summary: {
                    subtotal: 0,
                    discount: 0,
                    taxable: 0,
                    gst: 0,
                    adjustment: '',
                    total: 0,
                    advance: 0,
                    balance: 0,
                    paymentAmount: '',
                    splitAmount: ''
                },
                
                init() {
                    this.$watch('invoice_date', (value) => {
                        if (!this.paymentDateManuallyEdited) {
                            this.payment_date = value;
                        }
                        if (value && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
                            const ym = value.slice(2, 4) + value.slice(5, 7);
                            if (ym !== this.lastNumberYm) {
                                this.lastNumberYm = ym;
                                fetch(`{{ route('invoices.next-number') }}?date=${encodeURIComponent(value)}`)
                                    .then(r => r.ok ? r.json() : null)
                                    .then(d => { if (d && d.invoice_number) this.invoice_number = d.invoice_number; })
                                    .catch(() => {});
                            }
                        }
                    });
                    this.fetchAdvances();
                    this.calculateTotals();
                },

                hasClientMismatch(adv) {
                    const invClient = this.clientMode === 'select' ? (this.selectedClientId ? parseInt(this.selectedClientId) : 0) : 0;
                    const advClient = adv.client_id ? parseInt(adv.client_id) : 0;
                    const isChecked = this.appliedAdvanceIds.includes(String(adv.id)) || this.appliedAdvanceIds.includes(Number(adv.id));
                    return isChecked && invClient !== advClient;
                },

                isInterStateClient() {
                    if (this.clientMode !== 'select' || !this.selectedClientId) return false;
                    const gst = (window.clientGstMap[String(this.selectedClientId)] || '').trim();
                    return gst.length >= 2 && /^\d{2}/.test(gst) && gst.substring(0, 2) !== '32';
                },

                addItem() {
                    this.items.push({ item_type: 'room', room_id: '', description: '', sac_code: '996311', nights: 1, base_rate: 0, discount_type: 'fixed', discount_value: 0, gst_rate_id: '{{ $gstRates->first()->id ?? "" }}' });
                    this.calculateTotals();
                },

                addAddonItem() {
                    this.items.push({ item_type: 'addon', room_id: '', description: '', sac_code: '996311', nights: 1, base_rate: 0, discount_type: 'fixed', discount_value: 0, gst_rate_id: '{{ $gstRates->first()->id ?? "" }}' });
                    this.calculateTotals();
                },

                applyAddonPreset(index, val) {
                    const match = (window.addonPresets || []).find(p => p.description === val);
                    if (match) {
                        this.items[index].sac_code = match.sac_code;
                    }
                },

                removeItem(index) {
                    this.items.splice(index, 1);
                    this.fetchAdvances();
                    this.calculateTotals();
                },

                updateBaseRate(index, roomId) {
                    if(!roomId) return;
                    // Simple hack to get data-rate from the selected option
                    const selectEl = document.querySelector(`select[name="items[${index}][room_id]"]`);
                    const option = selectEl.options[selectEl.selectedIndex];
                    if(option && option.dataset.rate) {
                        this.items[index].base_rate = parseFloat(option.dataset.rate);
                    }
                    this.fetchAdvances();
                    this.calculateTotals();
                },
                
                fetchAdvances() {
                    let selectedRoomIds = this.items.map(i => parseInt(i.room_id)).filter(id => !isNaN(id));
                    let invoiceDate = this.invoice_date;
                    
                    this.applicableAdvances = window.unconsumedAdvancesMap.filter(adv => {
                        // Check if advance rooms intersect with selected rooms
                        let intersects = adv.room_ids.some(r => selectedRoomIds.includes(parseInt(r)));
                        if (!intersects) return false;
                        
                        // Check booking date condition
                        if (adv.booking_date) {
                            return invoiceDate >= adv.booking_date;
                        }
                        return true;
                    });
                    
                    // Filter out appliedAdvanceIds that are no longer applicable
                    this.appliedAdvanceIds = this.appliedAdvanceIds.filter(id => 
                        this.applicableAdvances.some(a => a.id == id)
                    );
                    
                    // Calculate sum of applied advances
                    let sum = 0;
                    this.applicableAdvances.forEach(adv => {
                        if (this.appliedAdvanceIds.includes(String(adv.id)) || this.appliedAdvanceIds.includes(Number(adv.id))) {
                            sum += parseFloat(adv.amount);
                        }
                    });
                    this.summary.advance = sum;
                },

                itemTotal(index) {
                    const item = this.items[index];
                    let base = (parseFloat(item.nights) || 0) * (parseFloat(item.base_rate) || 0);
                    let discount = 0;
                    
                    if (item.discount_type === 'percentage') {
                        discount = base * ((parseFloat(item.discount_value) || 0) / 100);
                    } else if (item.discount_type === 'fixed') {
                        discount = parseFloat(item.discount_value) || 0;
                    }
                    
                    let taxable = Math.max(0, base - discount);
                    let gstPercent = window.gstRatesMap[item.gst_rate_id] || 0;
                    let gst = taxable * (gstPercent / 100);
                    
                    return taxable + gst;
                },

                calculateTotals() {
                    let subtotal = 0;
                    let totalDiscount = 0;
                    let totalTaxable = 0;
                    let totalGst = 0;

                    this.items.forEach(item => {
                        let base = (parseFloat(item.nights) || 0) * (parseFloat(item.base_rate) || 0);
                        let discount = 0;
                        
                        if (item.discount_type === 'percentage') {
                            discount = base * ((parseFloat(item.discount_value) || 0) / 100);
                        } else if (item.discount_type === 'fixed') {
                            discount = parseFloat(item.discount_value) || 0;
                        }
                        
                        let taxable = Math.max(0, base - discount);
                        let gstPercent = window.gstRatesMap[item.gst_rate_id] || 0;
                        let gst = taxable * (gstPercent / 100);

                        subtotal += base;
                        totalDiscount += discount;
                        totalTaxable += taxable;
                        totalGst += gst;
                    });

                    this.summary.subtotal = subtotal;
                    this.summary.discount = totalDiscount;
                    this.summary.taxable = totalTaxable;
                    this.summary.gst = totalGst;
                    
                    let adjustment = parseFloat(this.summary.adjustment) || 0;
                    this.summary.total = totalTaxable + totalGst + adjustment;
                    this.summary.balance = Math.max(0, this.summary.total - (parseFloat(this.summary.advance) || 0));
                },

                formatMoney(amount) {
                    return parseFloat(amount).toFixed(2);
                }
            }
        }
    </script>
</x-app-layout>
