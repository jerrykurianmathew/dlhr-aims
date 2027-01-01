<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Review</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Reports</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap" class="noprint">
            <a href="{{ route('reports.export-ca-pack', ['period' => $period, 'ref_date' => $refDate, 'start_date' => $startDate, 'end_date' => $endDate]) }}" style="padding:8px 14px; background:var(--accent); color:white; text-decoration:none; font-size:12.5px; font-weight:500; letter-spacing:0.01em; border-radius:2px">Download CA GST Pack (ZIP)</a>
            <button onclick="window.print()" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px">Print Report</button>
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px" class="print-container">
        <!-- Filter Form -->
        <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; padding:16px" class="noprint">
            
            @if($period == 'custom')
            <form method="GET" action="{{ route('reports.index') }}" id="report-filter-form" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap">
                <input type="hidden" name="period" value="custom">
                <div style="display:flex; flex-direction:column; gap:6px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Start Date</label>
                    <input type="date" name="start_date" id="start_date" value="{{ $startDate }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                </div>
                <div style="display:flex; flex-direction:column; gap:6px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">End Date</label>
                    <input type="date" name="end_date" id="end_date" value="{{ $endDate }}" style="padding:8px 12px; border:1px solid var(--border-color); border-radius:2px; font-size:13px; background:var(--bg-app); color:var(--text-main)">
                </div>
                <button type="submit" style="padding:8px 16px; height:37px; background:var(--text-main); color:var(--bg-card); border:none; border-radius:2px; font-size:13px; font-weight:500; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Filter</button>
            </form>
            @else
            <div style="display:flex; align-items:flex-end; gap:20px; flex-wrap:wrap">
                <div style="display:flex; align-items:center; gap:10px;">
                    <a href="{{ route('reports.index', ['period' => $period, 'ref_date' => $prevDate]) }}" style="padding:8px 12px; background:var(--bg-app); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer; text-decoration:none; display:flex; align-items:center;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
                    </a>
                    
                    <div style="font-weight:600; font-size:15px; min-width:140px; text-align:center; color:var(--text-main);">{{ $label }}</div>

                    <a href="{{ route('reports.index', ['period' => $period, 'ref_date' => $nextDate]) }}" style="padding:8px 12px; background:var(--bg-app); color:var(--text-main); border:1px solid var(--border-color); border-radius:2px; cursor:pointer; text-decoration:none; display:flex; align-items:center;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18l6-6-6-6"/></svg>
                    </a>
                </div>
            </div>
            @endif

            <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:{{ $period == 'custom' ? '12px' : '16px' }}">
                <a href="{{ route('reports.index', ['period' => 'daily', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'daily' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'daily' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'daily' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Daily</a>
                <a href="{{ route('reports.index', ['period' => 'weekly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'weekly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'weekly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'weekly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Weekly</a>
                <a href="{{ route('reports.index', ['period' => 'monthly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'monthly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'monthly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'monthly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Monthly</a>
                <a href="{{ route('reports.index', ['period' => 'fy', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'fy' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'fy' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'fy' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">FY (Apr–Mar)</a>
                <a href="{{ route('reports.index', ['period' => 'yearly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'yearly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'yearly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'yearly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Calendar Year</a>
                <a href="{{ route('reports.index', ['period' => 'custom', 'start_date' => $startDate, 'end_date' => $endDate]) }}" style="padding:6px 12px; background:{{ $period == 'custom' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'custom' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'custom' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Custom</a>
            </div>
        </div>

        @if(!empty($periodLockDate) && $startDate <= $periodLockDate)
            <div style="padding:10px 14px; border:1px solid var(--alert-warn-bd); background:var(--alert-warn-bg); color:var(--alert-warn-fg); font-size:12.5px; border-radius:2px" class="noprint">
                <strong>Books Locked up to {{ \Carbon\Carbon::parse($periodLockDate)->format('d M Y') }}:</strong> Entries on or before this date are frozen against accidental edits or deletions.
            </div>
        @endif

        <div class="print-only" style="display:none; margin-bottom:20px">
            <h2 style="font-family:'Source Serif 4',serif; font-size:20px; margin:0 0 4px 0">Financial Report</h2>
            <p style="margin:0; font-size:13px; color:var(--text-muted)">Period: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} to {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</p>
        </div>

        <!-- Accrual P&L Summary Cards -->
        <div style="display:flex; flex-direction:column; gap:10px">
            <div style="font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.08em; color:var(--text-muted)">Resort Profitability (Accrual P&L — Excl. GST & Advances)</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Total Invoices</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--text-main)">{{ number_format($invoiceCount) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Billed in selected period</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">True Revenue (Excl. GST)</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-positive)">₹{{ number_format($actualRevenue, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Gross Billed: ₹{{ number_format($totalIncome, 2) }}</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">GST Liability (Reserved)</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-purple)">₹{{ number_format($gstLiability, 2) }}</div>
                    @if(($advanceGstReceived ?? 0) > 0 || ($advanceGstAdjusted ?? 0) > 0)
                        <div style="font-size:11px; color:var(--text-muted)">Inv: ₹{{ number_format($invoiceGstLiability, 2) }} + Adv: ₹{{ number_format($advanceGstReceived, 2) }} − Adj: ₹{{ number_format($advanceGstAdjusted, 2) }}</div>
                    @else
                        <div style="font-size:11px; color:var(--text-muted)">Tax collected for Govt filing</div>
                    @endif
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Operational Expenses</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-negative)">₹{{ number_format($totalExpenses, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Excludes personal drawings</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px; border-left:4px solid var(--text-main)">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Net Operational Profit (P&L)</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--text-main)">₹{{ number_format($netIncome, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">True Revenue − Operational Expenses</div>
                </div>
            </div>
        </div>

        <!-- Strict Cash Flow Summary Cards -->
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:4px">
            <div style="font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.08em; color:var(--text-muted)">Strict Cash Flow (Actual Cash/Bank In vs. Out — No Advance Double-Counting)</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Cash Collected from Invoices</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-positive)">₹{{ number_format($invoiceCashCollected, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Checkout + post-invoice payments</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Advances Received</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-info)">₹{{ number_format($totalAdvances, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">New booking deposits in period</div>
                </div>
                @if(auth()->user()?->canViewDrawings())
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Owner Withdrawals (Drawings)</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-warning)">₹{{ number_format($totalDrawings, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Personal / non-operational outflows</div>
                </div>
                @endif
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px; border-left:4px solid var(--color-positive)">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">True Cash Flow (Net Cash/Bank)</div>
                    <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--text-main)">₹{{ number_format($trueCashFlow, 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">(Invoice Cash + Advances) − All Outflows</div>
                </div>
            </div>
        </div>
        
        @if(!empty($hospitalityKpis))
        <!-- Hospitality Performance KPIs -->
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:4px">
            <div style="font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:0.08em; color:var(--text-muted)">Hospitality Performance (Room Revenue Only — Excl. Add-ons &amp; GST)</div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 20px; border-radius:2px; display:flex; flex-direction:column; gap:4px; min-width:0">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Occupancy Rate</div>
                    <div style="font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--accent)">{{ number_format($hospitalityKpis['occupancy_pct'], 1) }}%</div>
                    <div style="font-size:11px; color:var(--text-muted)">{{ $hospitalityKpis['room_nights_sold'] }} / {{ $hospitalityKpis['available_room_nights'] }} room-nights</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 20px; border-radius:2px; display:flex; flex-direction:column; gap:4px; min-width:0">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">ADR (Avg Daily Rate)</div>
                    <div style="font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--text-main)">₹{{ number_format($hospitalityKpis['adr'], 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Room Rev: ₹{{ number_format($hospitalityKpis['room_revenue'], 2) }}</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 20px; border-radius:2px; display:flex; flex-direction:column; gap:4px; min-width:0">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">RevPAR</div>
                    <div style="font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-info)">₹{{ number_format($hospitalityKpis['revpar'], 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Per available room-night</div>
                </div>
                <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:16px 20px; border-radius:2px; display:flex; flex-direction:column; gap:4px; min-width:0">
                    <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Add-on Revenue</div>
                    <div style="font-size:clamp(18px, 4.5vw, 22px); font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--color-positive)">₹{{ number_format($hospitalityKpis['addon_revenue'], 2) }}</div>
                    <div style="font-size:11px; color:var(--text-muted)">Extra beds, campfire, food, etc.</div>
                </div>
            </div>
        </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5" style="margin-top:10px">
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px">
                <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted); margin-bottom:12px">Selected Period Snapshot</div>
                <div style="height:280px"><canvas id="financialChart"></canvas></div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px">
                <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.06em; color:var(--text-muted); margin-bottom:12px">6-Month Trend (Revenue vs. Expenses vs. Net Profit)</div>
                <div style="height:280px"><canvas id="trendChart"></canvas></div>
            </div>
        </div>

        <!-- Booking Source / Channel Revenue Breakdown -->
        <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
            <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                <h2 style="margin:0; font-size:15px; font-weight:600">Booking Source / Channel Revenue</h2>
                <div style="font-size:11.5px; color:var(--text-muted)">Invoiced revenue grouped by booking channel for selected period</div>
            </div>
            <div style="overflow-x:auto">
                <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                    <thead>
                        <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                            <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Channel</th>
                            <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Invoices</th>
                            <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Revenue Excl. GST (₹)</th>
                            <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Gross Billed (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($channelBreakdown ?? [] as $ch)
                            <tr style="border-bottom:1px solid var(--border-color)">
                                <td style="padding:10px 16px; font-weight:500">{{ $ch->channel }}</td>
                                <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $ch->invoice_count }}</td>
                                <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($ch->revenue, 2) }}</td>
                                <td style="padding:10px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($ch->gross_total, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" style="padding:20px 16px; text-align:center; color:var(--text-muted)">No invoices in this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                const ctx = document.getElementById('financialChart').getContext('2d');
                
                // Chart colors to match our theme
                const colors = {
                    revenue: 'rgba(46, 204, 113, 0.8)',
                    gst: 'rgba(155, 89, 182, 0.8)',
                    invoiceCash: 'rgba(26, 188, 156, 0.8)',
                    advances: 'rgba(52, 152, 219, 0.8)',
                    expenses: 'rgba(231, 76, 60, 0.8)',
                    drawings: 'rgba(230, 126, 34, 0.8)',
                    border: 'rgba(150, 150, 150, 0.2)'
                };

                // Detect if we are in dark mode to adjust text color
                const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                const textColor = isDark ? '#e0e0e0' : '#333333';
                const gridColor = isDark ? 'rgba(255,255,255,0.1)' : 'rgba(0,0,0,0.1)';

                Chart.defaults.color = textColor;

                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: ['True Revenue (Excl. GST)', 'GST Liability', 'Invoice Cash Collected', 'Advances Received', 'Operational Expenses', 'Owner Withdrawals'],
                        datasets: [{
                            label: 'Amount (₹)',
                            data: [{{ $actualRevenue }}, {{ $gstLiability }}, {{ $invoiceCashCollected }}, {{ $totalAdvances }}, {{ $totalExpenses }}, {{ $totalDrawings }}],
                            backgroundColor: [
                                colors.revenue,
                                colors.gst,
                                colors.invoiceCash,
                                colors.advances,
                                colors.expenses,
                                colors.drawings
                            ],
                            borderColor: [
                                colors.revenue,
                                colors.gst,
                                colors.invoiceCash,
                                colors.advances,
                                colors.expenses,
                                colors.drawings
                            ],
                            borderWidth: 1,
                            borderRadius: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) {
                                            label += ': ';
                                        }
                                        if (context.parsed.y !== null) {
                                            label += new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format(context.parsed.y);
                                        }
                                        return label;
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                grid: {
                                    color: gridColor
                                },
                                ticks: {
                                    callback: function(value, index, values) {
                                        return '₹' + new Intl.NumberFormat('en-IN').format(value);
                                    }
                                }
                            },
                            x: {
                                grid: {
                                    display: false
                                }
                            }
                        }
                    }
                });

                const trendData = @json($monthlyTrend ?? []);
                const trendCanvas = document.getElementById('trendChart');
                if (trendCanvas && trendData.length > 0) {
                    new Chart(trendCanvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: trendData.map(r => r.label),
                            datasets: [
                                {
                                    label: 'Revenue (Excl. GST)',
                                    data: trendData.map(r => r.revenue),
                                    borderColor: 'rgba(46, 204, 113, 0.95)',
                                    backgroundColor: 'rgba(46, 204, 113, 0.12)',
                                    tension: 0.25,
                                    fill: false
                                },
                                {
                                    label: 'Operational Expenses',
                                    data: trendData.map(r => r.expenses),
                                    borderColor: 'rgba(231, 76, 60, 0.9)',
                                    backgroundColor: 'rgba(231, 76, 60, 0.1)',
                                    tension: 0.25,
                                    fill: false
                                },
                                {
                                    label: 'Net Profit',
                                    data: trendData.map(r => r.net_profit),
                                    borderColor: 'rgba(52, 152, 219, 0.95)',
                                    backgroundColor: 'rgba(52, 152, 219, 0.12)',
                                    borderDash: [4, 4],
                                    tension: 0.25,
                                    fill: false
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    grid: { color: gridColor },
                                    ticks: { callback: (v) => '₹' + new Intl.NumberFormat('en-IN').format(v) }
                                },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            });
        </script>

        @php
            $exportParams = ['period' => $period, 'ref_date' => $refDate, 'start_date' => $startDate, 'end_date' => $endDate];
            $isAdmin = auth()->user()?->canViewDrawings() ?? true;
        @endphp

        <!-- CA Compliance Tabs -->
        <div x-data="{ caTab: 'gst' }" style="display:flex; flex-direction:column; gap:20px; margin-top:10px">
            <div style="display:flex; gap:4px 10px; border-bottom:1px solid var(--border-color); flex-wrap:wrap" class="noprint">
                <button type="button" @click="caTab = 'gst'" :style="caTab === 'gst' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:9px 12px; text-align:left; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:13.5px; margin-bottom:-1px">
                    1. GST Export (GSTR-1 & 3B)
                </button>
                <button type="button" @click="caTab = 'audit'" :style="caTab === 'audit' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:9px 12px; text-align:left; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:13.5px; margin-bottom:-1px">
                    2. Tax Audit (Sec 44AB Cash vs. Digital)
                </button>
                @if($isAdmin)
                <button type="button" @click="caTab = 'drawings'" :style="caTab === 'drawings' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:9px 12px; text-align:left; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:13.5px; margin-bottom:-1px">
                    3. Proprietor's Drawings Ledger
                </button>
                @endif
                <button type="button" @click="caTab = 'expenses'" :style="caTab === 'expenses' ? 'border-bottom:2px solid var(--text-main); font-weight:600; color:var(--text-main)' : 'color:var(--text-muted)'" style="padding:9px 12px; text-align:left; background:none; border:none; border-bottom:2px solid transparent; cursor:pointer; font-size:13.5px; margin-bottom:-1px">
                    4. Operational Expense Summary (TDS / 43B)
                </button>
            </div>

            <!-- TAB 1: GST Return Filing Section (GSTR-1 & 3B Prep) -->
            <div x-show="caTab === 'gst'" style="display:flex; flex-direction:column; gap:20px">
                <!-- Quick Export Bar -->
                <div class="noprint" style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); padding:12px 18px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                    <div style="font-size:12.5px; color:var(--text-muted)">
                        Complete monthly CA exports for <strong>{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} – {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</strong>
                    </div>
                    <div style="display:flex; gap:8px; flex-wrap:wrap">
                        <a href="{{ route('reports.export', array_merge(['type' => 'sales-register'], $exportParams)) }}" style="padding:6px 12px; background:var(--bg-button); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export Full Sales Register CSV</a>
                        <a href="{{ route('reports.export-ca-pack', $exportParams) }}" style="padding:6px 12px; background:var(--accent); color:white; text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Download CA GST Pack (ZIP)</a>
                    </div>
                </div>

                <!-- 1.0 GSTR-3B Table 3.1 — Net Output Tax Summary -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">GSTR-3B Table 3.1 — Net Output Tax Summary</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Invoices + Advances Received (11A) &minus; Advances Adjusted (11B) = Net Payable Tax</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr3b-summary'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export 3B CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">GSTR-3B Line Item</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Taxable Value (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Total Tax (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $s3b = $gstr3bSummary; @endphp
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:10px 16px; font-weight:500">3.1(a) Outward Taxable Invoices (B2B + B2C)</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['invoices_taxable']['taxable'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['invoices_taxable']['igst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['invoices_taxable']['cgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['invoices_taxable']['sgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['invoices_taxable']['total_tax'], 2) }}</td>
                                </tr>
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:10px 16px; color:var(--text-muted)">+ Add: Table 11A Advances Received</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11a']['taxable'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11a']['igst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11a']['cgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11a']['sgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11a']['total_tax'], 2) }}</td>
                                </tr>
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:10px 16px; color:var(--text-muted)">&minus; Less: Table 11B Advances Adjusted</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11b']['taxable'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11b']['igst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11b']['cgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11b']['sgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['advances_11b']['total_tax'], 2) }}</td>
                                </tr>
                                <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); border-bottom:1px solid var(--border-color); font-weight:600">
                                    <td style="padding:11px 16px">Net Table 3.1(a) Output Tax Payable</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_3_1_a']['taxable'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_3_1_a']['igst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_3_1_a']['cgst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_3_1_a']['sgst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-purple); white-space:nowrap">₹{{ number_format($s3b['net_3_1_a']['total_tax'], 2) }}</td>
                                </tr>
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:10px 16px; color:var(--text-muted)">3.1(c) Nil-Rated / Exempt Supplies (0% GST)</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['nil_exempt_3_1_c'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; color:var(--text-muted)">0.00</td>
                                    <td style="padding:10px 16px; text-align:right; color:var(--text-muted)">0.00</td>
                                    <td style="padding:10px 16px; text-align:right; color:var(--text-muted)">0.00</td>
                                    <td style="padding:10px 16px; text-align:right; color:var(--text-muted)">0.00</td>
                                </tr>
                                @if(isset($s3b['itc_4_a']))
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:10px 16px; color:var(--text-muted)">&minus; Less: Table 4(A) Eligible Input Tax Credit (ITC)</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['itc_4_a']['taxable'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['itc_4_a']['igst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['itc_4_a']['cgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['itc_4_a']['sgst'], 2) }}</td>
                                    <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; color:var(--color-positive); white-space:nowrap">&minus; ₹{{ number_format($s3b['itc_4_a']['total_tax'], 2) }}</td>
                                </tr>
                                <tr style="background:var(--bg-app); font-weight:600">
                                    <td style="padding:11px 16px">Estimated Net GST Payable in Cash</td>
                                    <td style="padding:11px 16px; text-align:right; color:var(--text-muted)">-</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_cash_payable']['igst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_cash_payable']['cgst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($s3b['net_cash_payable']['sgst'], 2) }}</td>
                                    <td style="padding:11px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--accent); white-space:nowrap">₹{{ number_format($s3b['net_cash_payable']['total_tax'], 2) }}</td>
                                </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 1.0B GSTR-3B Table 4 — Input Tax Credit (ITC) Register -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Input Tax Credit Register (GSTR-3B Table 4 — Expense ITC)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">
                                Operational expenses with Input GST recorded (cross-verify against GSTR-2B before claiming)
                                @if(($itcSummary['missing_gstin_count'] ?? 0) > 0)
                                    · <span style="color:var(--color-negative); font-weight:600">{{ $itcSummary['missing_gstin_count'] }} bill(s) missing Vendor GSTIN</span>
                                @endif
                            </div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr3b-itc'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export ITC CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Date</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Vendor / Bill</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">GSTIN</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Taxable (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Total ITC (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse(($itcSummary['items'] ?? collect()) as $itc)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:9px 14px; white-space:nowrap">{{ \Carbon\Carbon::parse($itc->date)->format('d M Y') }}</td>
                                        <td style="padding:9px 14px">
                                            <div style="font-weight:500">{{ $itc->vendor_name }}</div>
                                            <div style="font-size:11px; color:var(--text-muted)">{{ $itc->category_name }}@if($itc->invoice_reference) · {{ $itc->invoice_reference }}@endif</div>
                                        </td>
                                        <td style="padding:9px 14px; font-family:'IBM Plex Mono',monospace; font-size:12px; white-space:nowrap">
                                            @if($itc->missing_gstin)
                                                <span style="color:var(--color-negative); font-family:'IBM Plex Sans',sans-serif; font-weight:600">Missing GSTIN</span>
                                            @else
                                                {{ $itc->vendor_gstin }}
                                            @endif
                                        </td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itc->taxable_value, 2) }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itc->igst, 2) }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itc->cgst, 2) }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itc->sgst, 2) }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($itc->total_tax, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No Input GST (ITC) recorded on expenses in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(($itcSummary['count'] ?? 0) > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="3" style="padding:10px 14px">Table 4(A) Totals</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itcSummary['taxable'], 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itcSummary['igst'], 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itcSummary['cgst'], 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($itcSummary['sgst'], 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">₹{{ number_format($itcSummary['total_tax'], 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <!-- 1A. B2B Sales Register (Table 4A of GSTR-1) -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">B2B Sales Register (Table 4A of GSTR-1)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Invoice-level register for registered recipients with GSTIN</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-b2b'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export B2B CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Client GSTIN</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Client Name</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Invoice No</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Invoice Date</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Place of Supply</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Rate</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Taxable (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Invoice Total (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($gstr1B2b as $row)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 14px; font-family:'IBM Plex Mono',monospace; font-weight:500; white-space:nowrap">{{ $row->gst_number }}</td>
                                        <td style="padding:10px 14px">{{ $row->recipient_name }}</td>
                                        <td style="padding:10px 14px; font-weight:500; white-space:nowrap">{{ $row->invoice_number }}</td>
                                        <td style="padding:10px 14px; white-space:nowrap">{{ \Carbon\Carbon::parse($row->invoice_date)->format('d M Y') }}</td>
                                        <td style="padding:10px 14px; color:var(--text-muted)">{{ $row->place_of_supply }}</td>
                                        <td style="padding:10px 14px; text-align:right">{{ $row->rate_percentage }}%</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->taxable_value, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->igst ?? 0, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->cgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->sgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($row->invoice_value, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No B2B invoices (with Client GSTIN) in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($gstr1B2b->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="6" style="padding:10px 14px">B2B Totals</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2b->sum('taxable_value'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2b->sum('igst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2b->sum('cgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2b->sum('sgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2b->unique('invoice_id')->sum('invoice_value'), 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <!-- 1B. B2C Sales Register (Table 7 of GSTR-1) -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">B2C Sales Register (Table 7 of GSTR-1)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Aggregated rate-wise summary for unregistered guests</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-b2c'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export B2C CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Place of Supply (State)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Tax Rate</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Taxable Value (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Total Value (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($gstr1B2c as $row)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 16px">{{ $row->place_of_supply }}</td>
                                        <td style="padding:10px 16px; font-weight:500">{{ $row->rate_percentage }}%</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->taxable_value, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->cgst, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->sgst, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($row->total_value, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" style="padding:20px 16px; text-align:center; color:var(--text-muted)">No B2C sales in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($gstr1B2c->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="2" style="padding:10px 16px">B2C Totals</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2c->sum('taxable_value'), 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2c->sum('cgst'), 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2c->sum('sgst'), 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1B2c->sum('total_value'), 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <!-- 1C. HSN/SAC Summary (Table 12 of GSTR-1 — Split B2B & B2C) -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">HSN / SAC Summary (Table 12 of GSTR-1 — B2B &amp; B2C)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">SAC 996311 — Room Accommodation Services split into Table 12A (B2B) and Table 12B (B2C)</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-hsn'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export HSN/SAC CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Type</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">SAC Code</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Description</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">UQC</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Total Qty (Nights)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Rate</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Taxable Value (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Total Value (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($gstr1Hsn as $row)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 14px; white-space:nowrap">
                                            <span class="aims-pill" style="padding:2px 8px; font-size:11px; background:{{ $row->supply_type === 'B2B' ? 'var(--badge-info-bg)' : 'var(--badge-neutral-bg)' }}; color:{{ $row->supply_type === 'B2B' ? 'var(--badge-info-fg)' : 'var(--badge-neutral-fg)' }}">{{ $row->supply_type }}</span>
                                        </td>
                                        <td style="padding:10px 14px; font-family:'IBM Plex Mono',monospace; font-weight:600; white-space:nowrap">{{ $row->sac_code }}</td>
                                        <td style="padding:10px 14px">{{ $row->description }}</td>
                                        <td style="padding:10px 14px; color:var(--text-muted)">{{ $row->uqc }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ $row->total_quantity }}</td>
                                        <td style="padding:10px 14px; text-align:right">{{ $row->rate_percentage }}%</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->taxable_value, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->igst ?? 0, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->cgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($row->sgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($row->total_value, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No SAC data available for this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($gstr1Hsn->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="4" style="padding:10px 14px">HSN / SAC Grand Totals (Invoices Only)</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ $gstr1Hsn->sum('total_quantity') }}</td>
                                        <td style="padding:10px 14px"></td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Hsn->sum('taxable_value'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Hsn->sum('igst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Hsn->sum('cgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Hsn->sum('sgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Hsn->sum('total_value'), 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <!-- 1D. GSTR-1 Table 11A (Advances Received) -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Advances Received (Table 11A of GSTR-1)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Booking advances collected in this period under Section 13(2) (excludes cancelled)</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-11a'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export 11A CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Voucher No</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Receipt Date</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Customer</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Place of Supply</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Scope</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Rate</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Gross (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Taxable (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($gstr1Advances11a ?? [] as $adv)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 14px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $adv->receipt_number ?: 'ADV-' . $adv->id }}</td>
                                        <td style="padding:10px 14px; white-space:nowrap">{{ \Carbon\Carbon::parse($adv->date)->format('d M Y') }}</td>
                                        <td style="padding:10px 14px">{{ $adv->customer_name }}</td>
                                        <td style="padding:10px 14px; color:var(--text-muted); white-space:nowrap">{{ $adv->place_of_supply }}</td>
                                        <td style="padding:10px 14px; white-space:nowrap">
                                            <span class="aims-pill" style="padding:2px 8px; font-size:10.5px; background:{{ $adv->adjusted_same_period ? 'var(--badge-neutral-bg)' : 'var(--badge-info-bg)' }}; color:{{ $adv->adjusted_same_period ? 'var(--badge-neutral-fg)' : 'var(--badge-info-fg)' }}">{{ $adv->period_scope }}</span>
                                        </td>
                                        <td style="padding:10px 14px; text-align:right">{{ $adv->rate_percentage }}%</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->amount, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->taxable_value, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->igst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->cgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->sgst, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No advances received in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(($gstr1Advances11a ?? collect())->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="6" style="padding:10px 14px">Table 11A Totals (All Received)</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11a->sum('amount'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11a->sum('taxable_value'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11a->sum('igst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11a->sum('cgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11a->sum('sgst'), 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if(($gstr1Advances11aPortal ?? collect())->count() > 0)
                        <div style="border-top:1px dashed var(--border-color); padding:12px 18px; background:var(--bg-app)">
                            <div style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:8px">GSTR-1 Portal Summary — Unadjusted at Month-End (POS &amp; Rate-Wise)</div>
                            <div style="overflow-x:auto">
                            <table style="width:100%; min-width:600px; border-collapse:collapse; text-align:left; font-size:12px">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color); color:var(--text-muted)">
                                        <th style="padding:6px 10px">Place of Supply</th>
                                        <th style="padding:6px 10px; text-align:right">Rate</th>
                                        <th style="padding:6px 10px; text-align:right">Vouchers</th>
                                        <th style="padding:6px 10px; text-align:right">Gross (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">Taxable (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">IGST (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">CGST (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">SGST (₹)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($gstr1Advances11aPortal as $pr)
                                        <tr style="border-bottom:1px solid var(--border-color)">
                                            <td style="padding:6px 10px; white-space:nowrap">{{ $pr->place_of_supply }}</td>
                                            <td style="padding:6px 10px; text-align:right; white-space:nowrap">{{ $pr->rate_percentage }}%</td>
                                            <td style="padding:6px 10px; text-align:right; white-space:nowrap">{{ $pr->voucher_count }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->gross_amount, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->taxable_value, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->igst, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->cgst, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->sgst, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- 1E. GSTR-1 Table 11B (Advances Adjusted) -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Advances Adjusted (Table 11B of GSTR-1)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Prior advances adjusted against tax invoices issued in this period</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-11b'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export 11B CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Voucher No</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Invoice No</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Customer</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Place of Supply</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Scope</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Rate</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Gross (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Taxable (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">IGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($gstr1Advances11b ?? [] as $adv)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 14px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $adv->receipt_number ?: 'ADV-' . $adv->id }}</td>
                                        <td style="padding:10px 14px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $adv->invoice?->invoice_number ?? '-' }}</td>
                                        <td style="padding:10px 14px">{{ $adv->customer_name }}</td>
                                        <td style="padding:10px 14px; color:var(--text-muted); white-space:nowrap">{{ $adv->place_of_supply }}</td>
                                        <td style="padding:10px 14px; white-space:nowrap">
                                            <span class="aims-pill" style="padding:2px 8px; font-size:10.5px; background:{{ $adv->received_same_period ? 'var(--badge-neutral-bg)' : 'var(--badge-success-bg)' }}; color:{{ $adv->received_same_period ? 'var(--badge-neutral-fg)' : 'var(--badge-success-fg)' }}">{{ $adv->period_scope }}</span>
                                        </td>
                                        <td style="padding:10px 14px; text-align:right">{{ $adv->rate_percentage }}%</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->amount, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->taxable_value, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->igst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->cgst, 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($adv->sgst, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="11" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No advances adjusted on invoices in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if(($gstr1Advances11b ?? collect())->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="6" style="padding:10px 14px">Table 11B Totals (All Adjusted)</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11b->sum('amount'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11b->sum('taxable_value'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11b->sum('igst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11b->sum('cgst'), 2) }}</td>
                                        <td style="padding:10px 14px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gstr1Advances11b->sum('sgst'), 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if(($gstr1Advances11bPortal ?? collect())->count() > 0)
                        <div style="border-top:1px dashed var(--border-color); padding:12px 18px; background:var(--bg-app)">
                            <div style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); margin-bottom:8px">GSTR-1 Portal Summary — Prior-Period Adjusted (POS &amp; Rate-Wise)</div>
                            <div style="overflow-x:auto">
                            <table style="width:100%; min-width:600px; border-collapse:collapse; text-align:left; font-size:12px">
                                <thead>
                                    <tr style="border-bottom:1px solid var(--border-color); color:var(--text-muted)">
                                        <th style="padding:6px 10px">Place of Supply</th>
                                        <th style="padding:6px 10px; text-align:right">Rate</th>
                                        <th style="padding:6px 10px; text-align:right">Vouchers</th>
                                        <th style="padding:6px 10px; text-align:right">Gross (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">Taxable (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">IGST (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">CGST (₹)</th>
                                        <th style="padding:6px 10px; text-align:right">SGST (₹)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($gstr1Advances11bPortal as $pr)
                                        <tr style="border-bottom:1px solid var(--border-color)">
                                            <td style="padding:6px 10px; white-space:nowrap">{{ $pr->place_of_supply }}</td>
                                            <td style="padding:6px 10px; text-align:right; white-space:nowrap">{{ $pr->rate_percentage }}%</td>
                                            <td style="padding:6px 10px; text-align:right; white-space:nowrap">{{ $pr->voucher_count }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->gross_amount, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->taxable_value, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->igst, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->cgst, 2) }}</td>
                                            <td style="padding:6px 10px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($pr->sgst, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            </div>
                        </div>
                    @endif
                </div>

                <!-- 1F. GSTR-1 Table 13 — Documents Issued Summary -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Documents Issued Summary (Table 13 of GSTR-1)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Mandatory serial range &amp; cancellation counts for Tax Invoices and Receipt Vouchers</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'gstr1-docs'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export Table 13 CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Nature of Document</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Sr. No. From</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Sr. No. To</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Total Number</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Cancelled</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Net Issued</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Sequence Check</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($gstr1Documents as $doc)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 16px; font-weight:500">{{ $doc->nature }}</td>
                                        <td style="padding:10px 16px; font-family:'IBM Plex Mono',monospace; font-size:12px; white-space:nowrap">{{ $doc->from_serial }}</td>
                                        <td style="padding:10px 16px; font-family:'IBM Plex Mono',monospace; font-size:12px; white-space:nowrap">{{ $doc->to_serial }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ $doc->total_count }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ $doc->cancelled_count }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums; white-space:nowrap">{{ $doc->net_issued }}</td>
                                        <td style="padding:10px 16px; font-size:12px">
                                            @if(!empty($doc->sequence_gaps))
                                                <span style="color:var(--color-negative)">Gap(s): {{ implode(', ', array_slice($doc->sequence_gaps, 0, 5)) }}{{ count($doc->sequence_gaps) > 5 ? ' (+' . (count($doc->sequence_gaps) - 5) . ' more)' : '' }}</span>
                                            @else
                                                <span style="color:var(--accent)">Continuous</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @if(!empty($doc->sub_ranges) && count($doc->sub_ranges) > 1)
                                        @foreach(array_values($doc->sub_ranges) as $rIdx => $range)
                                            <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-app); font-size:12px; color:var(--text-muted)">
                                                <td style="padding:7px 16px 7px 32px">&rdsh; Continuous Sub-Range {{ $rIdx + 1 }}</td>
                                                <td style="padding:7px 16px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $range->from_serial }}</td>
                                                <td style="padding:7px 16px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $range->to_serial }}</td>
                                                <td style="padding:7px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $range->total_count }}</td>
                                                <td style="padding:7px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $range->cancelled_count }}</td>
                                                <td style="padding:7px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ $range->net_issued }}</td>
                                                <td style="padding:7px 16px; color:var(--accent)">Ready for GSTR-1 Table 13</td>
                                            </tr>
                                        @endforeach
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- 1G. Advance Opening / Closing Roll-Forward -->
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Advance Roll-Forward (Opening &rarr; Closing Unadjusted Balance)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Opening + Received (11A) &minus; Adjusted (11B) &minus; Prior Cancelled = Closing Open Liability</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'advance-rollforward'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export Roll-Forward CSV</a>
                    </div>
                    @php $rf = $advanceRollForward; @endphp
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3" style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-app)">
                        <div>
                            <div style="font-size:10.5px; text-transform:uppercase; color:var(--text-muted); font-weight:600">Opening Open ({{ $rf['opening_count'] }})</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:15px; font-weight:600; margin-top:2px">₹{{ number_format($rf['opening_total'], 2) }}</div>
                        </div>
                        <div>
                            <div style="font-size:10.5px; text-transform:uppercase; color:var(--text-muted); font-weight:600">+ Received ({{ $rf['received_count'] }})</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:15px; font-weight:600; margin-top:2px; color:var(--color-info)">₹{{ number_format($rf['received_total'], 2) }}</div>
                        </div>
                        <div>
                            <div style="font-size:10.5px; text-transform:uppercase; color:var(--text-muted); font-weight:600">&minus; Adjusted ({{ $rf['adjusted_count'] }})</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:15px; font-weight:600; margin-top:2px; color:var(--color-positive)">₹{{ number_format($rf['adjusted_total'], 2) }}</div>
                        </div>
                        <div>
                            <div style="font-size:10.5px; text-transform:uppercase; color:var(--text-muted); font-weight:600">&minus; Prior Cancelled ({{ $rf['prior_cancelled_count'] }})</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:15px; font-weight:600; margin-top:2px; color:{{ $rf['prior_cancelled_total'] > 0 ? 'var(--color-negative)' : 'var(--text-muted)' }}">₹{{ number_format($rf['prior_cancelled_total'], 2) }}</div>
                        </div>
                        <div>
                            <div style="font-size:10.5px; text-transform:uppercase; color:var(--text-muted); font-weight:600">= Closing Open ({{ $rf['closing_count'] }})</div>
                            <div style="font-family:'IBM Plex Mono',monospace; font-size:15px; font-weight:600; margin-top:2px">₹{{ number_format($rf['closing_total'], 2) }}</div>
                            <div style="font-size:10.5px; color:var(--text-muted)">incl. ₹{{ number_format($rf['closing_gst_total'], 2) }} GST</div>
                        </div>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:12.5px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Voucher No</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Receipt Date</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Customer</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Rooms</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted)">Booking Date</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">Gross (₹)</th>
                                    <th style="padding:10px 14px; font-weight:500; color:var(--text-muted); text-align:right">GST Incl. (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rf['closing_list'] as $adv)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:9px 14px; font-family:'IBM Plex Mono',monospace; white-space:nowrap">{{ $adv->receipt_number ?: 'ADV-' . $adv->id }}</td>
                                        <td style="padding:9px 14px; white-space:nowrap">{{ \Carbon\Carbon::parse($adv->date)->format('d M Y') }}</td>
                                        <td style="padding:9px 14px">{{ $adv->customer_name }}</td>
                                        <td style="padding:9px 14px; color:var(--text-muted)">{{ $adv->roomNumbersLabel() }}</td>
                                        <td style="padding:9px 14px; white-space:nowrap">{{ $adv->booking_date ? \Carbon\Carbon::parse($adv->booking_date)->format('d M Y') : '-' }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($adv->amount, 2) }}</td>
                                        <td style="padding:9px 14px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($adv->gst_amount ?? 0, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="padding:20px 14px; text-align:center; color:var(--text-muted)">No unadjusted advances open as of {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($rf['same_period_cancelled_count'] > 0)
                        <div style="padding:8px 16px; border-top:1px solid var(--border-color); font-size:11.5px; color:var(--text-muted)">
                            Info: {{ $rf['same_period_cancelled_count'] }} advance(s) totalling ₹{{ number_format($rf['same_period_cancelled_total'], 2) }} were both received and cancelled within this period (excluded from Opening, Received, and Closing above).
                        </div>
                    @endif
                </div>
            </div>

            <!-- TAB 2: Tax Audit Threshold Report (Section 44AB — Cash vs. Digital Turnover & Payments) -->
            <div x-show="caTab === 'audit'" style="display:none; flex-direction:column; gap:20px">
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <h2 style="margin:0; font-size:15px; font-weight:600">Section 44AB Tax Audit Threshold Report (Cash vs. Digital)</h2>
                        <div style="font-size:11.5px; color:var(--text-muted)">Both Cash Receipts and Cash Payments must be &lt; 5% of totals to qualify for the enhanced ₹10 Crore Tax Audit limit</div>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; min-width:680px; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); white-space:nowrap">Category</th>
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right; white-space:nowrap">Total Gross (₹)</th>
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right">Digital / Bank (NEFT/UPI) (₹)</th>
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right; white-space:nowrap">Cash Channel (₹)</th>
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right; white-space:nowrap">Cash %</th>
                                    <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:center; white-space:nowrap">Sec 44AB Status (&lt; 5% Limit)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:12px 16px; font-weight:600; white-space:nowrap">Gross Receipts (Invoices + Advances)</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; font-weight:600; white-space:nowrap">{{ number_format($totalGrossReceipts, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-positive); white-space:nowrap">{{ number_format($digitalReceipts, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-negative); white-space:nowrap">{{ number_format($cashReceipts, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; font-weight:600; white-space:nowrap">{{ number_format($cashReceiptPercentage, 2) }}%</td>
                                    <td style="padding:12px 16px; text-align:center; white-space:nowrap">
                                        @if($cashReceiptPercentage <= 5.0)
                                            <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Eligible (&le; 5%)</span>
                                        @else
                                            <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-danger-bg); color:var(--badge-danger-fg)">Exceeds 5% ({{ number_format($cashReceiptPercentage, 1) }}%)</span>
                                        @endif
                                    </td>
                                </tr>
                                <tr style="border-bottom:1px solid var(--border-color)">
                                    <td style="padding:12px 16px; font-weight:600; white-space:nowrap">Gross Payments (Expenses + Drawings)</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; font-weight:600; white-space:nowrap">{{ number_format($totalGrossPayments, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-positive); white-space:nowrap">{{ number_format($digitalPayments, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-negative); white-space:nowrap">{{ number_format($cashPayments, 2) }}</td>
                                    <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; font-weight:600; white-space:nowrap">{{ number_format($cashPaymentPercentage, 2) }}%</td>
                                    <td style="padding:12px 16px; text-align:center; white-space:nowrap">
                                        @if($cashPaymentPercentage <= 5.0)
                                            <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-success-bg); color:var(--badge-success-fg)">Eligible (&le; 5%)</span>
                                        @else
                                            <span class="aims-pill" style="padding:3px 10px; font-size:11px; background:var(--badge-danger-bg); color:var(--badge-danger-fg)">Exceeds 5% ({{ number_format($cashPaymentPercentage, 1) }}%)</span>
                                        @endif
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: Proprietor's Capital & Drawings Ledger -->
            @if($isAdmin)
            <div x-show="caTab === 'drawings'" style="display:none; flex-direction:column; gap:20px">
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Proprietor's Capital & Drawings Ledger</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Personal obligations & withdrawals isolated from resort P&L (`is_operational = false`)</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'drawings-ledger'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export Drawings CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Date</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Category</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Description / Notes</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Payment Method</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Bank UTR / Reference</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Amount (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($drawingsLedger as $drawing)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 16px; white-space:nowrap">{{ \Carbon\Carbon::parse($drawing->date)->format('d M Y') }}</td>
                                        <td style="padding:10px 16px; font-weight:500">{{ $drawing->category->name ?? 'Owner Drawings' }}</td>
                                        <td style="padding:10px 16px">{{ $drawing->notes ?? '-' }}</td>
                                        <td style="padding:10px 16px; color:var(--text-muted); white-space:nowrap">{{ $drawing->paymentMethod->name ?? '-' }}</td>
                                        <td style="padding:10px 16px; font-family:'IBM Plex Mono',monospace; font-size:12px; white-space:nowrap">{{ $drawing->utr_number ?: 'Missing UTR' }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($drawing->amount, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" style="padding:24px 16px; text-align:center; color:var(--text-muted)">No proprietor drawings recorded in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($drawingsLedger->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td colspan="5" style="padding:12px 16px">Total Proprietor Drawings for Period</td>
                                        <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-warning); white-space:nowrap">₹{{ number_format($totalDrawings, 2) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
            @endif

            <!-- TAB 4: Operational Expense Summary with Section 43B / TDS Flags -->
            <div x-show="caTab === 'expenses'" style="display:none; flex-direction:column; gap:20px">
                <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden">
                    <div style="padding:14px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px">
                        <div>
                            <h2 style="margin:0; font-size:15px; font-weight:600">Operational Expense Summary (Section 43B(h) / TDS / 40A(3) Review)</h2>
                            <div style="font-size:11.5px; color:var(--text-muted)">Category-wise operational outflows with automated flags for TDS & cash payment limits</div>
                        </div>
                        <a href="{{ route('reports.export', array_merge(['type' => 'operational-expenses'], $exportParams)) }}" class="noprint" style="padding:6px 12px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12px; font-weight:500; border-radius:2px">Export Operational Expenses CSV</a>
                    </div>
                    <div style="overflow-x:auto">
                        <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                            <thead>
                                <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">Expense Category</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:center">Txns</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Digital Outflow (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Cash Outflow (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Max Single Txn (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted); text-align:right">Total Amount (₹)</th>
                                    <th style="padding:10px 16px; font-weight:500; color:var(--text-muted)">CA Audit / TDS Flags</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($operationalExpenseSummary as $expRow)
                                    <tr style="border-bottom:1px solid var(--border-color)">
                                        <td style="padding:10px 16px; font-weight:600">{{ $expRow->category_name }}</td>
                                        <td style="padding:10px 16px; text-align:center; color:var(--text-muted)">{{ $expRow->tx_count }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($expRow->digital_amount, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($expRow->cash_amount, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap">{{ number_format($expRow->max_single, 2) }}</td>
                                        <td style="padding:10px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums; white-space:nowrap">₹{{ number_format($expRow->total_amount, 2) }}</td>
                                        <td style="padding:10px 16px">
                                            @if(count($expRow->flags) > 0)
                                                <div style="display:flex; flex-wrap:wrap; gap:4px">
                                                    @foreach($expRow->flags as $flag)
                                                        <span class="aims-pill" style="padding:2px 8px; font-size:11px; font-weight:500; background:var(--badge-warn-bg); color:var(--badge-warn-fg)">{{ $flag }}</span>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span style="font-size:11.5px; color:var(--text-muted)">Normal</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="padding:24px 16px; text-align:center; color:var(--text-muted)">No operational expenses recorded in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($operationalExpenseSummary->count() > 0)
                                <tfoot>
                                    <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color); font-weight:600">
                                        <td style="padding:12px 16px">Total Operational Expenses</td>
                                        <td style="padding:12px 16px; text-align:center">{{ $operationalExpenseSummary->sum('tx_count') }}</td>
                                        <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($operationalExpenseSummary->sum('digital_amount'), 2) }}</td>
                                        <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($operationalExpenseSummary->sum('cash_amount'), 2) }}</td>
                                        <td style="padding:12px 16px"></td>
                                        <td style="padding:12px 16px; text-align:right; font-family:'IBM Plex Mono',monospace; color:var(--color-negative); white-space:nowrap">₹{{ number_format($totalExpenses, 2) }}</td>
                                        <td style="padding:12px 16px"></td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
