<!-- Mobile Overlay -->
<div x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-black/50 md:hidden" @click="sidebarOpen = false" style="display: none;"></div>

<!-- Sidebar -->
<aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed md:static inset-y-0 left-0 z-50 w-[236px] transform transition-transform duration-200 ease-in-out md:translate-x-0 bg-[var(--bg-sidebar)] border-r border-[var(--border-color)] flex flex-col h-screen shrink-0">
    <div class="md:hidden flex justify-end p-2 border-b border-[var(--border-color)]">
        <button @click="sidebarOpen = false" class="p-2 text-[var(--text-muted)] hover:text-[var(--text-main)]">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>
    <div style="padding:22px 20px 18px; border-bottom:1px solid var(--border-color)">
        <div style="display:flex; flex-direction:column; align-items:center; text-align:center; gap:12px">
            @php $logo = \App\Models\Setting::get('property_logo'); @endphp
            @if($logo)
                <img src="{{ asset($logo) }}" alt="Logo" style="max-height:64px; max-width:100%; object-fit:contain" class="theme-logo">
            @else
                <img src="{{ asset('images/logo.png') }}" alt="Logo" style="max-height:64px; max-width:100%; object-fit:contain" class="theme-logo">
            @endif
            <div style="display:flex; flex-direction:column; gap:4px; width:100%">
                <div style="font-family:'Source Serif 4',serif; font-size:16px; font-weight:700; line-height:1.2; letter-spacing:-0.01em">{{ \App\Models\Setting::get('property_name', config('app.name')) }}</div>
                <div style="font-size:10px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Accounts &amp; Invoicing</div>
            </div>
        </div>
    </div>

    <nav style="display:flex; flex-direction:column; padding:12px 10px; gap:1px; flex:1; overflow-y:auto">
        <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted); padding:8px 10px 6px">Daily</div>

        <a href="{{ route('dashboard') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('dashboard'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px; box-shadow:0 1px 0 var(--border-light)"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Dashboard</span>
        </a>

        <a href="{{ route('invoices.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('invoices.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Invoices</span>
        </a>

        <a href="{{ route('expenses.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('expenses.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Expenses</span>
        </a>

        @if(auth()->user()?->canWriteOperations())
        <a href="{{ route('recurring-expenses.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('recurring-expenses.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Recurring Expenses</span>
        </a>
        @endif

        <a href="{{ route('advances.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('advances.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Advances &amp; Bookings</span>
        </a>

        <a href="{{ route('bookings.calendar') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('bookings.calendar'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Room Calendar</span>
        </a>

        <a href="{{ route('account-transfers.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('account-transfers.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Cash &amp; Bank Transfers</span>
        </a>

        <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted); padding:16px 10px 6px">Records</div>

        <a href="{{ route('clients.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('clients.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Clients</span>
        </a>

        <a href="{{ route('rooms.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('rooms.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Rooms</span>
        </a>

        <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted); padding:16px 10px 6px">Review</div>

        @if(auth()->user()?->canViewReports())
        <a href="{{ route('reports.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('reports.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Reports</span>
        </a>

        <a href="{{ route('zoho.reconcile') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('zoho.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Zoho Reconcile</span>
        </a>
        @endif

        <a href="{{ route('settings.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('settings.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">{{ auth()->user()?->isAdmin() ? 'Masters & Profile' : 'My Profile' }}</span>
        </a>

        @if(auth()->user()?->isAdmin())
        <a href="{{ route('event-logs.index') }}" style="position:relative; padding:8px 10px; cursor:pointer; display:flex; align-items:center; justify-content:space-between; border-radius:2px; text-decoration:none; color:inherit" onmouseover="this.style.background='var(--hover-bg)'" onmouseout="this.style.background='transparent'">
            @if(request()->routeIs('event-logs.*'))
                <div style="position:absolute; inset:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:2px"></div>
                <div style="position:absolute; left:0; top:6px; bottom:6px; width:2px; background:var(--accent)"></div>
            @endif
            <span style="position:relative; font-size:13px; font-weight:500">Event Log</span>
        </a>
        @endif
    </nav>

    <div style="padding:14px 20px; border-top:1px solid var(--border-color); display:flex; flex-direction:column; gap:8px">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px">
            <div style="font-size:12px; font-weight:600; color:var(--text-main); white-space:nowrap; overflow:hidden; text-overflow:ellipsis">
                {{ auth()->user()?->name }}
            </div>
            <span style="padding:2px 7px; border-radius:10px; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:0.04em; background:var(--border-light); color:var(--accent)">
                {{ auth()->user()?->roleLabel() }}
            </span>
        </div>
        <div style="display:flex; justify-content:space-between; align-items:center">
            <form method="POST" action="{{ route('logout') }}" style="margin:0">
                @csrf
                <button type="submit" style="font-size:11px; cursor:pointer; color:var(--text-muted); background:transparent; border:none; padding:0; text-align:left; font-weight:500">Log out</button>
            </form>
            <button onclick="toggleTheme()" style="font-size:11px; cursor:pointer; color:var(--accent); background:transparent; border:none; padding:4px 8px; border:1px solid var(--border-color); border-radius:4px; font-weight:500" title="Toggle Dark/Light Mode">
                Theme
            </button>
        </div>
        
        <script>
            function toggleTheme() {
                const current = document.documentElement.getAttribute('data-theme');
                const next = current === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-theme', next);
                localStorage.setItem('theme', next);
            }
        </script>
    </div>
</aside>
