<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Review</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Reports</h1>
        </div>
        <div style="display:flex; align-items:center; gap:10px">
            <button onclick="window.print()" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); font-size:12.5px; font-weight:500; cursor:pointer; letter-spacing:0.01em; border-radius:2px">Print Report</button>
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px" class="print-container">
        <!-- Filter Form -->
        <div style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; padding:16px" class="noprint">
            
            @if($period == 'custom')
            <form method="GET" action="{{ route('reports.index') }}" id="report-filter-form" style="display:flex; gap:10px; align-items:flex-end">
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
            <div style="display:flex; align-items:flex-end; gap:20px;">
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

            <div style="display:flex; gap:8px; margin-top:{{ $period == 'custom' ? '12px' : '16px' }}">
                <a href="{{ route('reports.index', ['period' => 'daily', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'daily' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'daily' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'daily' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Daily</a>
                <a href="{{ route('reports.index', ['period' => 'weekly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'weekly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'weekly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'weekly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Weekly</a>
                <a href="{{ route('reports.index', ['period' => 'monthly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'monthly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'monthly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'monthly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Monthly</a>
                <a href="{{ route('reports.index', ['period' => 'yearly', 'ref_date' => $refDate]) }}" style="padding:6px 12px; background:{{ $period == 'yearly' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'yearly' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'yearly' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Yearly</a>
                <a href="{{ route('reports.index', ['period' => 'custom', 'start_date' => $startDate, 'end_date' => $endDate]) }}" style="padding:6px 12px; background:{{ $period == 'custom' ? 'var(--text-main)' : 'var(--bg-app)' }}; color:{{ $period == 'custom' ? 'var(--bg-card)' : 'var(--text-main)' }}; border:1px solid {{ $period == 'custom' ? 'var(--text-main)' : 'var(--border-color)' }}; border-radius:2px; font-size:12px; cursor:pointer; text-decoration:none;">Custom</a>
            </div>
        </div>

        <div class="print-only" style="display:none; margin-bottom:20px">
            <h2 style="font-family:'Source Serif 4',serif; font-size:20px; margin:0 0 4px 0">Financial Report</h2>
            <p style="margin:0; font-size:13px; color:var(--text-muted)">Period: {{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} to {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</p>
        </div>

        <!-- Summary Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:8px">
                <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Total Invoice Income</div>
                <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:oklch(0.4 0.1 140)">₹{{ number_format($totalIncome, 2) }}</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:8px">
                <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Advances Received</div>
                <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:oklch(0.5 0.15 250)">₹{{ number_format($totalAdvances, 2) }}</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:8px">
                <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Operational Expenses</div>
                <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:oklch(0.5 0.15 20)">₹{{ number_format($totalExpenses, 2) }}</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:8px; border-left:4px solid var(--text-main)">
                <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Net Position (P&L)</div>
                <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:var(--text-main)">₹{{ number_format($netIncome, 2) }}</div>
            </div>
            <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:20px; border-radius:2px; display:flex; flex-direction:column; gap:6px">
                <div style="font-size:11px; text-transform:uppercase; letter-spacing:0.05em; color:var(--text-muted); font-weight:600">Owner Withdrawals</div>
                <div style="font-size:22px; font-weight:600; font-family:'IBM Plex Mono',monospace; color:oklch(0.55 0.15 50)">₹{{ number_format($totalDrawings, 2) }}</div>
                <div style="font-size:11px; color:var(--text-muted)">
                    Closing Cash/Bank: <strong style="font-family:'IBM Plex Mono',monospace; color:var(--text-main)">₹{{ number_format($netIncome - $totalDrawings, 2) }}</strong>
                </div>
            </div>
        </div>
        
        <div style="background:var(--bg-card); border:1px solid var(--border-color); padding:30px; border-radius:2px; margin-top:10px">
            <canvas id="financialChart" style="max-height: 400px;"></canvas>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
            document.addEventListener("DOMContentLoaded", function() {
                const ctx = document.getElementById('financialChart').getContext('2d');
                
                // Chart colors to match our theme (Income: Green, Advances: Blue, Expenses: Red, Drawings: Amber)
                const colors = {
                    income: 'rgba(46, 204, 113, 0.8)',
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
                        labels: ['Total Income', 'Advances Received', 'Operational Expenses', 'Owner Withdrawals'],
                        datasets: [{
                            label: 'Amount (₹)',
                            data: [{{ $totalIncome }}, {{ $totalAdvances }}, {{ $totalExpenses }}, {{ $totalDrawings }}],
                            backgroundColor: [
                                colors.income,
                                colors.advances,
                                colors.expenses,
                                colors.drawings
                            ],
                            borderColor: [
                                colors.income,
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
            });
        </script>

        <!-- GST Filing Details (For CA) -->
        <div class="print-container" style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow:hidden; margin-top:20px">
            <div style="padding:16px 20px; border-bottom:1px solid var(--border-color); background:var(--bg-sidebar); display:flex; justify-content:space-between; align-items:center">
                <h2 style="margin:0; font-size:15px; font-weight:600">GST Filing Summary (For CA)</h2>
                <div class="print-only" style="display:none; font-size:12px; color:var(--text-muted)">{{ \Carbon\Carbon::parse($startDate)->format('d M Y') }} to {{ \Carbon\Carbon::parse($endDate)->format('d M Y') }}</div>
            </div>
            
            <div style="overflow-x:auto">
                <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                    <thead>
                        <tr style="border-bottom:1px solid var(--border-color); background:var(--hover-bg)">
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted)">Sale Type</th>
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted)">GST Rate</th>
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right">Taxable Value (₹)</th>
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right">CGST (₹)</th>
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right">SGST (₹)</th>
                            <th style="padding:12px 16px; font-weight:500; color:var(--text-muted); text-align:right">Total Value (₹)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $grandTaxable = 0;
                            $grandCgst = 0;
                            $grandSgst = 0;
                            $grandTotal = 0;
                        @endphp
                        @forelse($gstSummary as $gst)
                            @php
                                $grandTaxable += $gst->taxable_value;
                                $grandCgst += $gst->cgst;
                                $grandSgst += $gst->sgst;
                                $grandTotal += $gst->total_value;
                            @endphp
                            <tr style="border-bottom:1px solid var(--border-color)">
                                <td style="padding:12px 16px">
                                    <span style="padding:2px 8px; border-radius:12px; font-size:11px; font-weight:500; background:{{ $gst->sale_type == 'B2B' ? 'oklch(0.9 0.1 200)' : 'var(--border-light)' }}; color:{{ $gst->sale_type == 'B2B' ? 'oklch(0.4 0.1 200)' : 'var(--text-muted)' }}">
                                        {{ $gst->sale_type }}
                                    </span>
                                </td>
                                <td style="padding:12px 16px; font-weight:500">{{ $gst->rate_percentage }}%</td>
                                <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gst->taxable_value, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gst->cgst, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-variant-numeric:tabular-nums">{{ number_format($gst->sgst, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($gst->total_value, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="padding:24px 16px; text-align:center; color:var(--text-muted)">No GST data available for this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($gstSummary->count() > 0)
                        <tfoot>
                            <tr style="background:var(--hover-bg); border-top:2px solid var(--border-color)">
                                <td colspan="2" style="padding:12px 16px; font-weight:600">Grand Totals</td>
                                <td style="padding:12px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($grandTaxable, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($grandCgst, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($grandSgst, 2) }}</td>
                                <td style="padding:12px 16px; text-align:right; font-weight:600; font-variant-numeric:tabular-nums">{{ number_format($grandTotal, 2) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            
            <div style="padding:16px 20px; background:var(--bg-app); border-top:1px solid var(--border-color); display:flex; justify-content:space-between; align-items:center" class="noprint">
                <div style="font-size:12px; color:var(--text-muted)">
                    * B2B: Sales to registered persons (clients with GSTIN). B2C: Sales to unregistered persons.
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
