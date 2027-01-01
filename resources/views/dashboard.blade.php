<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Dashboard</h1>
        </div>
        @php
            $fyStartYear = (int) date('n') >= 4 ? (int) date('Y') : (int) date('Y') - 1;
            $fyLabel = substr((string) $fyStartYear, -2) . '-' . substr((string) ($fyStartYear + 1), -2);
        @endphp
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
            <div style="display:flex; align-items:center; gap:8px; padding:6px 10px; border:1px solid var(--border-color); background:var(--bg-card)">
                <span style="font-size:9.5px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">FY</span>
                <span style="font-family:'Source Serif 4',serif; font-size:13.5px; font-variant-numeric:tabular-nums">{{ $fyLabel }}</span>
            </div>
            @if(auth()->user()?->canWriteOperations())
                <a href="{{ route('invoices.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; text-decoration:none" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">New invoice</a>
            @endif
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px" x-data="{ layout: 'A' }">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap">
            <div style="display:flex; align-items:baseline; gap:10px">
                <span style="font-size:12.5px; color:var(--text-muted)">Position as on</span>
                <span style="font-family:'Source Serif 4',serif; font-size:14px; font-variant-numeric:tabular-nums">{{ date('d/m/Y') }}</span>
            </div>
            @if(auth()->user()?->canViewTotals())
            <div style="display:flex; align-items:center; gap:8px">
                <span style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Layout</span>
                <div style="display:flex; border:1px solid var(--border-color)">
                    <div @click="layout = 'A'" style="position:relative; padding:5px 13px; cursor:pointer; font-size:11.5px; font-weight:500">
                        <div x-show="layout === 'A'" style="position:absolute; inset:0; background:var(--text-main)"></div>
                        <span :style="layout === 'A' ? 'position:relative; color:var(--bg-card)' : 'position:relative'">A · Overview</span>
                    </div>
                    <div @click="layout = 'B'" style="position:relative; padding:5px 13px; cursor:pointer; font-size:11.5px; font-weight:500; border-left:1px solid var(--border-color)">
                        <div x-show="layout === 'B'" style="position:absolute; inset:0; background:var(--text-main)"></div>
                        <span :style="layout === 'B' ? 'position:relative; color:var(--bg-card)' : 'position:relative'">B · Day book</span>
                    </div>
                </div>
            </div>
            @endif
        </div>

        @if(($zohoSyncIssues['configured'] ?? false) && ($zohoSyncIssues['total'] ?? 0) > 0 && auth()->user()?->canViewReports())
            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; padding:10px 14px; border:1px solid var(--alert-warn-bd); background:var(--alert-warn-bg); color:var(--alert-warn-fg); font-size:12.5px; border-radius:2px">
                <div>
                    <strong>Zoho Sync Attention:</strong>
                    {{ $zohoSyncIssues['advances'] }} advance(s), {{ $zohoSyncIssues['invoices'] }} invoice(s), {{ $zohoSyncIssues['expenses'] }} expense(s) pending or failed.
                </div>
                <a href="{{ route('zoho.reconcile') }}" style="padding:5px 10px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:11.5px; font-weight:500; border-radius:2px">Open Zoho Reconcile &rarr;</a>
            </div>
        @endif

        <!-- Live Occupancy Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <a href="{{ route('bookings.calendar') }}" style="text-decoration:none; background:var(--bg-card); border:1px solid var(--border-color); padding:12px 16px; border-radius:2px; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
                <div>
                    <div style="font-size:10px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">Arrivals Today</div>
                    <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; color:var(--accent); margin-top:2px">{{ $liveOccupancy['arrivals_today'] ?? 0 }}</div>
                </div>
                <span style="font-size:11px; color:var(--text-muted)">Check-in</span>
            </a>
            <a href="{{ route('bookings.calendar') }}" style="text-decoration:none; background:var(--bg-card); border:1px solid var(--border-color); padding:12px 16px; border-radius:2px; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
                <div>
                    <div style="font-size:10px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">In-House Rooms</div>
                    <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; color:var(--color-info); margin-top:2px">{{ $liveOccupancy['in_house_rooms'] ?? 0 }}</div>
                </div>
                <span style="font-size:11px; color:var(--text-muted)">of {{ $totalRooms }}</span>
            </a>
            <a href="{{ route('bookings.calendar') }}" style="text-decoration:none; background:var(--bg-card); border:1px solid var(--border-color); padding:12px 16px; border-radius:2px; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
                <div>
                    <div style="font-size:10px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">Departures Today</div>
                    <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; color:var(--color-warning); margin-top:2px">{{ $liveOccupancy['departures_today'] ?? 0 }}</div>
                </div>
                <span style="font-size:11px; color:var(--text-muted)">Check-out</span>
            </a>
            <a href="{{ route('bookings.calendar') }}" style="text-decoration:none; background:var(--bg-card); border:1px solid var(--border-color); padding:12px 16px; border-radius:2px; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap">
                <div>
                    <div style="font-size:10px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">Available Today</div>
                    <div style="font-family:'IBM Plex Mono',monospace; font-size:20px; font-weight:600; color:var(--color-positive); margin-top:2px">{{ $liveOccupancy['available_today'] ?? $totalRooms }}</div>
                </div>
                <span style="font-size:11px; color:var(--text-muted)">Calendar &rarr;</span>
            </a>
        </div>

        <!-- Dashboard A -->
        <div x-show="layout === 'A'" style="display:flex; flex-direction:column; gap:20px">
            @if(auth()->user()?->canViewTotals())
            <div class="grid grid-cols-2 lg:grid-cols-4 border border-[var(--border-color)] bg-[var(--bg-card)] *:p-4 *:flex *:flex-col *:gap-2 *:min-w-0">
                <div>
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Monthly Revenue (Excl. GST)</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--color-positive)">
                        ₹{{ number_format($monthlyIncome, 2) }}
                    </div>
                    <div style="font-size:11px; color:var(--text-muted)">
                        GST Liability: <span style="font-variant-numeric:tabular-nums; font-weight:500">₹{{ number_format($monthlyGst, 2) }}</span>
                    </div>
                </div>
                
                <div class="border-l border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Monthly Expenses (Operational)</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--color-negative)">
                        ₹{{ number_format($monthlyExpenses, 2) }}
                    </div>
                    @if(auth()->user()?->canViewDrawings())
                        <div style="font-size:11px; color:var(--text-muted)">
                            Owner Withdrawals: <span style="font-variant-numeric:tabular-nums; font-weight:500; color:var(--color-warning)">₹{{ number_format($monthlyDrawings, 2) }}</span>
                        </div>
                    @endif
                </div>
                
                <div class="border-t lg:border-t-0 lg:border-l border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Today's Revenue (Excl. GST)</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--color-info)">
                        ₹{{ number_format($todayIncome, 2) }}
                    </div>
                    <div style="font-size:11px; color:var(--text-muted)">
                        GST Collected: <span style="font-variant-numeric:tabular-nums; font-weight:500">₹{{ number_format($todayGst, 2) }}</span>
                    </div>
                </div>
                
                <div class="border-t border-l lg:border-t-0 border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Total Clients</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--text-main)">
                        {{ $totalClients }}
                    </div>
                </div>
            </div>
            @else
            <!-- Operational Summary Cards for Manager (No Financial Total Sums) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 border border-[var(--border-color)] bg-[var(--bg-card)] *:p-4 *:flex *:flex-col *:gap-2 *:min-w-0">
                <div>
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Today's Invoices</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--accent)">
                        {{ $todayInvoicesCount }}
                    </div>
                </div>
                <div class="border-l border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Available Rooms</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--color-positive)">
                        {{ max(0, $totalRooms - $occupiedRooms) }} / {{ $totalRooms }}
                    </div>
                </div>
                <div class="border-t lg:border-t-0 lg:border-l border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Occupied Rooms</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--color-negative)">
                        {{ $occupiedRooms }}
                    </div>
                </div>
                <div class="border-t border-l lg:border-t-0 border-[var(--border-color)]">
                    <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Total Clients</div>
                    <div style="font-family:'Source Serif 4',serif; font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.01em; color:var(--text-main)">
                        {{ $totalClients }}
                    </div>
                </div>
            </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-[1.55fr_1fr] gap-5">
                <div style="display:flex; flex-direction:column; gap:20px">
                    <!-- Today's Bookings -->
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); display:flex; flex-direction:column">
                        <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:center; justify-content:space-between; gap:10px">
                            <div style="display:flex; align-items:center; gap:8px">
                                <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Today's Bookings</div>
                                <span class="aims-pill" style="padding:1px 7px; background:var(--badge-neutral-bg); font-size:11px; color:var(--text-main)">{{ $todayBookings->count() }}</span>
                            </div>
                            <a href="{{ route('advances.index', ['sort' => 'booking_date', 'direction' => 'desc']) }}" style="font-size:12px; color:var(--text-muted); text-decoration:none">View all &rarr;</a>
                        </div>
                        <div class="overflow-x-auto">
                            @if($todayBookings->count() > 0)
                                <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px; min-width: 400px;">
                                    <thead>
                                        <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Voucher</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Room</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Customer</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted); text-align:right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($todayBookings as $booking)
                                            @php
                                                $bookingRooms = $booking->roomNumbersLabel();
                                                $waPhone = $booking->whatsappPhone();
                                                $publicPdfUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('advances.receipt.public', now()->addDays(30), ['advance' => $booking->id]);
                                                $waText = "Hi " . $booking->customer_name . ", looking forward to welcoming you today for Room(s) " . $bookingRooms . ". Receipt Voucher: " . $publicPdfUrl;
                                            @endphp
                                            <tr style="border-bottom:1px solid var(--border-color)">
                                                <td style="padding:12px 18px; font-family:'IBM Plex Mono',monospace; font-size:12px; color:var(--accent)">{{ $booking->receipt_number ?: 'ADV-' . $booking->id }}</td>
                                                <td style="padding:12px 18px; font-weight:500">{{ $bookingRooms }}</td>
                                                <td style="padding:12px 18px; color:var(--text-muted)">
                                                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                                                        <span style="color:var(--text-main); font-weight:500">{{ $booking->customer_name }}</span>
                                                        @if($booking->is_consumed)
                                                            <span class="aims-pill" style="padding:2px 6px; background:var(--badge-success-bg); color:var(--badge-success-fg); font-size:9px; text-transform:uppercase">Consumed</span>
                                                        @else
                                                            <span class="aims-pill" style="padding:2px 6px; background:var(--badge-info-bg); color:var(--badge-info-fg); font-size:9px; text-transform:uppercase">Active</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td style="padding:12px 18px; text-align:right; white-space:nowrap">
                                                    <div style="display:inline-flex; gap:8px; align-items:center">
                                                        @if(auth()->user()?->canWriteOperations() && !$booking->is_consumed)
                                                            <a href="{{ route('invoices.create', ['advance_id' => $booking->id]) }}" style="padding:2px 7px; background:var(--accent); color:white; font-size:11px; text-decoration:none; border-radius:2px">Invoice</a>
                                                        @endif
                                                        <a href="https://wa.me/{{ $waPhone ?? '' }}?text={{ urlencode($waText) }}" target="_blank" rel="noopener" style="font-size:11.5px; color:oklch(0.42 0.14 150); text-decoration:none">WA</a>
                                                        <a href="{{ route('advances.receipt', $booking) }}" style="font-size:11.5px; color:var(--accent); text-decoration:none">PDF</a>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div style="padding: 24px; text-align:center; color:var(--text-muted); font-size:13px">No bookings scheduled for today.</div>
                            @endif
                        </div>
                    </div>

                    <!-- Recent Invoices -->
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); display:flex; flex-direction:column">
                        <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:baseline; justify-content:space-between">
                            <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Recent Invoices</div>
                            <a href="{{ route('invoices.index') }}" style="font-size:12px; color:var(--text-muted); text-decoration:none">View all &rarr;</a>
                        </div>
                        <div class="overflow-x-auto">
                            @if($recentInvoices->count() > 0)
                                <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px; min-width: 400px;">
                                    <thead>
                                        <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Invoice #</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Client</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($recentInvoices as $invoice)
                                            <tr style="border-bottom:1px solid var(--border-color)">
                                                <td style="padding:12px 18px"><a href="{{ route('invoices.show', $invoice) }}" style="color:var(--text-main); font-weight:500">{{ $invoice->invoice_number }}</a></td>
                                                <td style="padding:12px 18px; color:var(--text-muted)">{{ $invoice->client?->name ?? $invoice->client_name ?? '-' }}</td>
                                                <td style="padding:12px 18px; font-family:'IBM Plex Mono',monospace; font-weight:500">₹{{ number_format($invoice->total_amount, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div style="padding: 40px; text-align:center; color:var(--text-muted); font-size:13px">No recent invoices.</div>
                            @endif
                        </div>
                    </div>
                    
                    <!-- Upcoming Bookings -->
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); display:flex; flex-direction:column">
                        <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:baseline; justify-content:space-between">
                            <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Upcoming Bookings</div>
                            <a href="{{ route('advances.index') }}" style="font-size:12px; color:var(--text-muted); text-decoration:none">View all &rarr;</a>
                        </div>
                        <div class="overflow-x-auto">
                            @if($upcomingBookings->count() > 0)
                                <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px; min-width: 400px;">
                                    <thead>
                                        <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Date</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Room</th>
                                            <th style="padding:10px 18px; font-weight:500; color:var(--text-muted)">Customer</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($upcomingBookings as $booking)
                                            @php
                                                $upcomingRooms = $booking->rooms->pluck('room_number')->filter()->implode(', ');
                                                if ($upcomingRooms === '') {
                                                    $upcomingRooms = $booking->room->room_number ?? 'N/A';
                                                }
                                            @endphp
                                            <tr style="border-bottom:1px solid var(--border-color)">
                                                <td style="padding:12px 18px; font-weight:500">{{ \Carbon\Carbon::parse($booking->booking_date)->format('d M Y') }}</td>
                                                <td style="padding:12px 18px; color:var(--text-muted)">{{ $upcomingRooms }}</td>
                                                <td style="padding:12px 18px; color:var(--text-muted)">
                                                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
                                                        <span>{{ $booking->customer_name }}</span>
                                                        @if($booking->is_consumed)
                                                            <span class="aims-pill" style="padding:2px 6px; background:var(--badge-success-bg); color:var(--badge-success-fg); font-size:9px; text-transform:uppercase">Consumed</span>
                                                        @else
                                                            <span class="aims-pill" style="padding:2px 6px; background:var(--badge-info-bg); color:var(--badge-info-fg); font-size:9px; text-transform:uppercase">Active</span>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @else
                                <div style="padding: 40px; text-align:center; color:var(--text-muted); font-size:13px">No upcoming bookings.</div>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Quick Actions & Operational Alerts -->
                <div style="display:flex; flex-direction:column; gap:20px">
                    <!-- Open Receivables (Unpaid Invoices) -->
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); display:flex; flex-direction:column">
                        <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:center; justify-content:space-between; gap:8px">
                            <div style="display:flex; align-items:center; gap:8px">
                                <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Open Receivables</div>
                                <span class="aims-pill" style="padding:1px 7px; background:{{ ($unpaidInvoices ?? collect())->count() > 0 ? 'var(--badge-danger-bg)' : 'var(--badge-neutral-bg)' }}; font-size:11px; color:{{ ($unpaidInvoices ?? collect())->count() > 0 ? 'var(--badge-danger-fg)' : 'var(--text-main)' }}">{{ ($unpaidInvoices ?? collect())->count() }}</span>
                            </div>
                            @if(auth()->user()?->canViewTotals() && ($openReceivablesTotal ?? 0) > 0)
                                <span style="font-family:'IBM Plex Mono',monospace; font-size:13px; font-weight:600; color:var(--color-negative)">₹{{ number_format($openReceivablesTotal, 2) }}</span>
                            @endif
                        </div>
                        @if(($unpaidInvoices ?? collect())->count() > 0)
                            <div style="display:flex; flex-direction:column">
                                @foreach($unpaidInvoices->take(6) as $uInv)
                                    @php
                                        $uPhone = $uInv->whatsappPhone();
                                        $uMsg = "Hi " . $uInv->client_display_name . ", a gentle reminder regarding balance due of ₹" . number_format($uInv->balance_due, 2) . " on Invoice " . $uInv->invoice_number . ". Thank you!";
                                    @endphp
                                    <div style="padding:10px 18px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; gap:10px; font-size:12.5px">
                                        <div style="min-width:0">
                                            <a href="{{ route('invoices.show', $uInv) }}" style="font-family:'IBM Plex Mono',monospace; color:var(--accent); text-decoration:none; font-weight:600">{{ $uInv->invoice_number }}</a>
                                            <div style="color:var(--text-muted); white-space:nowrap; overflow:hidden; text-overflow:ellipsis">{{ $uInv->client_display_name }} · {{ \Carbon\Carbon::parse($uInv->invoice_date)->format('d M') }}</div>
                                        </div>
                                        <div style="text-align:right; flex-shrink:0">
                                            <div style="font-family:'IBM Plex Mono',monospace; font-weight:600; color:var(--color-negative)">₹{{ number_format($uInv->balance_due, 2) }}</div>
                                            <a href="https://wa.me/{{ $uPhone ?? '' }}?text={{ urlencode($uMsg) }}" target="_blank" rel="noopener" style="font-size:11px; color:oklch(0.42 0.14 150); text-decoration:none">WA Remind</a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <a href="{{ route('invoices.index', ['status' => 'unpaid']) }}" style="padding:10px 18px; font-size:12px; color:var(--accent); text-decoration:none; text-align:right">View all unpaid invoices &rarr;</a>
                        @else
                            <div style="padding:20px 18px; text-align:center; color:var(--text-muted); font-size:12.5px">All active invoices are settled.</div>
                        @endif
                    </div>

                    @if(($dueRecurringExpenses ?? collect())->count() > 0)
                        <div style="border:1px solid oklch(0.75 0.1 70 / 0.5); background:var(--bg-card); display:flex; flex-direction:column">
                            <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap">
                                <div style="display:flex; align-items:center; gap:8px">
                                    <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Due Bills ({{ date('M') }})</div>
                                    <span class="aims-pill" style="padding:1px 7px; background:var(--badge-warn-bg); font-size:11px; color:var(--badge-warn-fg)">{{ $dueRecurringExpenses->count() }}</span>
                                </div>
                                @if(auth()->user()?->canWriteOperations())
                                    <form action="{{ route('recurring-expenses.log-due') }}" method="POST" style="margin:0">
                                        @csrf
                                        <button type="submit" style="padding:4px 10px; background:var(--text-main); color:var(--bg-card); border:none; border-radius:2px; font-size:11px; font-weight:500; cursor:pointer">Log All Due</button>
                                    </form>
                                @endif
                            </div>
                            <div style="display:flex; flex-direction:column">
                                @foreach($dueRecurringExpenses->take(5) as $rec)
                                    <div style="padding:10px 18px; border-bottom:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center; gap:10px; font-size:12.5px">
                                        <div style="min-width:0">
                                            <div style="font-weight:500">{{ $rec->name }}</div>
                                            <div style="font-size:11px; color:var(--text-muted)">Day {{ $rec->day_of_month }} · ₹{{ number_format($rec->amount, 2) }}</div>
                                        </div>
                                        @if(auth()->user()?->canWriteOperations())
                                            <form action="{{ route('recurring-expenses.log', $rec) }}" method="POST" style="margin:0; flex-shrink:0">
                                                @csrf
                                                <button type="submit" style="padding:3px 9px; background:var(--bg-app); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; font-size:11px; cursor:pointer">Log</button>
                                            </form>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if(auth()->user()?->canWriteOperations())
                                <a href="{{ route('recurring-expenses.index') }}" style="padding:10px 18px; font-size:12px; color:var(--accent); text-decoration:none; text-align:right">Manage templates &rarr;</a>
                            @endif
                        </div>
                    @endif

                    <div style="border:1px solid var(--border-color); background:var(--bg-card); display:flex; flex-direction:column">
                    <div style="padding:14px 18px; border-bottom:1px solid var(--border-color);">
                        <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Quick Actions</div>
                    </div>
                    <div style="padding:18px; display:flex; flex-direction:column; gap:10px">
                        @if(auth()->user()?->canWriteOperations())
                            <a href="{{ route('expenses.create') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">Record Expense</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                            <a href="{{ route('advances.create') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">Record Advance</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                            <a href="{{ route('bookings.calendar') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">Room Availability Calendar</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                            <a href="{{ route('rooms.create') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">Add Room</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                        @else
                            <a href="{{ route('invoices.index') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">View Invoices</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                            <a href="{{ route('expenses.index') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">View Expenses</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                        @endif
                        @if(auth()->user()?->canViewReports())
                            <a href="{{ route('reports.index') }}" style="display:flex; justify-content:space-between; align-items:center; padding:12px 16px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; color:var(--text-main); background:var(--bg-app)" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='var(--bg-app)'">
                                <span style="font-weight:500; font-size:13px">View Reports &amp; GST Exports</span>
                                <span style="color:var(--text-muted)">&rarr;</span>
                            </a>
                        @endif
                    </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dashboard B -->
        <div x-show="layout === 'B'" style="display:none; flex-direction:column; gap:16px">
            @if(($accountBalances ?? collect())->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    @foreach($accountBalances as $bal)
                        <a href="{{ route('account-transfers.index') }}" style="text-decoration:none; border:1px solid var(--border-color); background:var(--bg-card); padding:12px 16px; border-radius:2px; display:flex; flex-direction:column; gap:4px">
                            <div style="font-size:10px; letter-spacing:0.1em; text-transform:uppercase; color:var(--text-muted)">{{ $bal->account->name }}</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:18px; font-weight:600; color:{{ $bal->current_balance >= 0 ? 'var(--text-main)' : 'oklch(0.5 0.15 20)' }}">₹{{ number_format($bal->current_balance, 2) }}</div>
                            <div style="font-size:10.5px; color:var(--text-muted)">Transfers &amp; Opening Balance &rarr;</div>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_288px] gap-5 items-start">
            <div style="border:1px solid var(--border-color); background:var(--bg-card)">
                <div style="padding:14px 18px; border-bottom:1px solid var(--border-color); display:flex; align-items:baseline; justify-content:space-between; flex-wrap:wrap; gap:10px">
                    <div style="display:flex; flex-direction:column; gap:3px">
                        <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:600">Day book ({{ date('M Y') }})</div>
                        <div style="font-size:11.5px; color:var(--text-muted)">Cash &amp; bank movements, newest first</div>
                    </div>
                    <div style="display:flex; align-items:baseline; gap:8px">
                        <span style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Month Net</span>
                        <span style="font-family:'Source Serif 4',serif; font-size:20px; font-weight:600; font-variant-numeric:tabular-nums; color:{{ ($dayBookClosing ?? 0) >= 0 ? 'var(--color-positive)' : 'var(--color-negative)' }}">₹{{ number_format($dayBookClosing ?? 0, 2) }}</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    @if(($dayBookEntries ?? collect())->count() > 0)
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px; min-width:520px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted)">Date</th>
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted)">Particulars</th>
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted)">Type</th>
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted); text-align:right">In (₹)</th>
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted); text-align:right">Out (₹)</th>
                                    <th style="padding:9px 14px; font-weight:500; color:var(--text-muted); text-align:right">Running (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dayBookEntries as $entry)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:9px 14px; white-space:nowrap">{{ \Carbon\Carbon::parse($entry['date'])->format('d M') }}</td>
                                        <td style="padding:9px 14px; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                                            <a href="{{ $entry['url'] }}" style="color:var(--text-main); text-decoration:none">{{ $entry['label'] }}</a>
                                            <span style="font-size:11px; color:var(--text-muted)"> · {{ $entry['method'] }}</span>
                                        </td>
                                        <td style="padding:9px 14px; font-size:11px; color:var(--text-muted)">{{ $entry['category'] }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums; color:var(--color-positive)">{{ $entry['in'] > 0 ? number_format($entry['in'], 2) : '-' }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums; color:var(--color-negative)">{{ $entry['out'] > 0 ? number_format($entry['out'], 2) : '-' }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums; font-weight:600">{{ number_format($entry['balance'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <div style="padding: 40px; text-align:center; color:var(--text-muted); font-size:13px">No cash or bank entries recorded this month.</div>
                    @endif
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:14px">
                @foreach ($dayBookSummary ?? [] as $label => $val)
                    <div style="border:1px solid var(--border-color); background:var(--bg-card); padding:13px 15px; display:flex; flex-direction:column; gap:8px">
                        <div style="display:flex; align-items:center; justify-content:space-between">
                            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">{{ $label }} (Net Cash)</div>
                        </div>
                        <div style="font-family:'Source Serif 4',serif; font-size:24px; font-weight:600; font-variant-numeric:tabular-nums; letter-spacing:-0.015em; line-height:1; color:{{ $val >= 0 ? 'var(--text-main)' : 'var(--color-negative)' }}">₹{{ number_format($val, 2) }}</div>
                    </div>
                @endforeach
            </div>
            </div>
        </div>
    </div>
</x-app-layout>
