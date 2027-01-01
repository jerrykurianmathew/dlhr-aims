<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Dream Land Hill Residency') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Source+Serif+4:opsz,wght@8..60,400;8..60,600;8..60,700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <script>
            // Immediately apply the theme to prevent FOUC (Flash of Unstyled Content)
            const savedTheme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', savedTheme);
        </script>
        <style>
            :root {
                color-scheme: light;
                accent-color: var(--accent);
                --bg-app: oklch(0.96 0.005 250); /* Softer, cooler light gray */
                --bg-sidebar: oklch(0.98 0.003 250);
                --bg-card: oklch(1 0 0);
                --bg-header: oklch(0.98 0.003 250);
                --text-main: oklch(0.3 0.015 250);
                --text-main-hover: oklch(0.2 0.015 250);
                --text-muted: oklch(0.5 0.01 250);
                --border-color: oklch(0.3 0.01 250 / 0.15);
                --border-light: oklch(0.3 0.01 250 / 0.06);
                --hover-bg: oklch(0.3 0.01 250 / 0.05);
                --accent: oklch(0.55 0.1 220); /* Sleek blueish tone instead of harsh green/brown */
                --accent-hover: oklch(0.45 0.1 220);
                --bg-button: var(--bg-card);
                --bg-button-hover: oklch(0.95 0.01 250);
                --badge-success-bg: oklch(0.93 0.05 150);
                --badge-success-fg: oklch(0.36 0.12 150);
                --badge-danger-bg: oklch(0.94 0.05 20);
                --badge-danger-fg: oklch(0.45 0.16 20);
                --badge-info-bg: oklch(0.93 0.04 235);
                --badge-info-fg: oklch(0.38 0.13 235);
                --badge-warn-bg: oklch(0.95 0.06 75);
                --badge-warn-fg: oklch(0.42 0.13 55);
                --badge-neutral-bg: var(--border-light);
                --badge-neutral-fg: var(--text-muted);
                --alert-success-bg: oklch(0.95 0.05 150);
                --alert-success-bd: oklch(0.75 0.1 150 / 0.6);
                --alert-success-fg: oklch(0.35 0.11 150);
                --alert-danger-bg: oklch(0.95 0.05 20);
                --alert-danger-bd: oklch(0.7 0.14 20 / 0.6);
                --alert-danger-fg: oklch(0.4 0.15 20);
                --alert-warn-bg: oklch(0.96 0.04 85);
                --alert-warn-bd: oklch(0.75 0.1 70 / 0.6);
                --alert-warn-fg: oklch(0.36 0.1 65);
                --color-positive: oklch(0.40 0.12 145);
                --color-negative: oklch(0.50 0.16 20);
                --color-warning: oklch(0.50 0.14 55);
                --color-info: oklch(0.45 0.14 245);
                --color-purple: oklch(0.48 0.14 285);
                --cal-today-th-bg: oklch(0.92 0.04 220);
                --cal-today-td-bg: oklch(0.97 0.02 220);
                --cal-overlap-bg: oklch(0.95 0.05 20);
                --cal-active-bg: #e3f2fd;
                --cal-active-fg: #0d47a1;
                --cal-active-bd: #90caf9;
                --cal-consumed-bg: #e8f5e9;
                --cal-consumed-fg: #1b5e20;
                --cal-consumed-bd: #a5d6a7;
            }
            :root[data-theme="dark"] {
                color-scheme: dark;
                --bg-app: oklch(0.18 0.01 250); /* Deep cool gray */
                --bg-sidebar: oklch(0.22 0.01 250);
                --bg-card: oklch(0.25 0.01 250);
                --bg-header: oklch(0.22 0.01 250);
                --text-main: oklch(0.95 0.01 250);
                --text-main-hover: oklch(0.98 0.01 250);
                --text-muted: oklch(0.7 0.01 250);
                --border-color: oklch(0.9 0.01 250 / 0.15);
                --border-light: oklch(0.9 0.01 250 / 0.08);
                --hover-bg: oklch(0.9 0.01 250 / 0.05);
                --accent: oklch(0.65 0.12 220);
                --accent-hover: oklch(0.75 0.12 220);
                --bg-button: oklch(0.3 0.01 250);
                --bg-button-hover: oklch(0.35 0.01 250);
                --badge-success-bg: oklch(0.32 0.07 150 / 0.45);
                --badge-success-fg: oklch(0.82 0.12 150);
                --badge-danger-bg: oklch(0.32 0.09 20 / 0.5);
                --badge-danger-fg: oklch(0.82 0.14 20);
                --badge-info-bg: oklch(0.32 0.07 235 / 0.5);
                --badge-info-fg: oklch(0.82 0.11 235);
                --badge-warn-bg: oklch(0.34 0.08 70 / 0.5);
                --badge-warn-fg: oklch(0.85 0.12 75);
                --badge-neutral-bg: oklch(0.9 0.01 250 / 0.09);
                --badge-neutral-fg: var(--text-muted);
                --alert-success-bg: oklch(0.28 0.06 150 / 0.45);
                --alert-success-bd: oklch(0.55 0.12 150 / 0.45);
                --alert-success-fg: oklch(0.85 0.11 150);
                --alert-danger-bg: oklch(0.28 0.08 20 / 0.45);
                --alert-danger-bd: oklch(0.58 0.15 20 / 0.5);
                --alert-danger-fg: oklch(0.86 0.12 20);
                --alert-warn-bg: oklch(0.3 0.07 75 / 0.45);
                --alert-warn-bd: oklch(0.65 0.12 75 / 0.45);
                --alert-warn-fg: oklch(0.88 0.1 80);
                --color-positive: oklch(0.75 0.14 148);
                --color-negative: oklch(0.74 0.16 22);
                --color-warning: oklch(0.80 0.14 65);
                --color-info: oklch(0.76 0.13 240);
                --color-purple: oklch(0.78 0.13 285);
                --cal-today-th-bg: oklch(0.34 0.07 230 / 0.55);
                --cal-today-td-bg: oklch(0.28 0.04 230 / 0.35);
                --cal-overlap-bg: oklch(0.32 0.09 20 / 0.45);
                --cal-active-bg: oklch(0.32 0.08 235 / 0.55);
                --cal-active-fg: oklch(0.86 0.1 235);
                --cal-active-bd: oklch(0.55 0.12 235 / 0.55);
                --cal-consumed-bg: oklch(0.32 0.08 150 / 0.55);
                --cal-consumed-fg: oklch(0.86 0.11 150);
                --cal-consumed-bd: oklch(0.55 0.12 150 / 0.55);
            }
            :root[data-theme="dark"] .theme-logo {
                filter: brightness(0) invert(1);
            }
            html, body { background: var(--bg-app); color: var(--text-main); overflow-x: clip; }
            body { font-family: 'IBM Plex Sans', sans-serif; }
            .aims-pill {
                display: inline-flex;
                align-items: center;
                white-space: nowrap;
                line-height: 1.25;
                border-radius: 9999px;
                font-weight: 600;
            }
            input, select, textarea { color: var(--text-main); }
            select option { background: var(--bg-card); color: var(--text-main); }
            @media print {
                .noprint { display: none !important; }
                .print-only { display: block !important; }
                body { background: var(--bg-card) !important; color: black !important; }
                .print-container { padding: 0 !important; border: none !important; box-shadow: none !important; background: transparent !important; }
                aside { display: none !important; }
                header { display: none !important; }
                div[style*="grid-template-columns"] { display: block !important; }
                * { color: black !important; }
            }
        </style>
    </head>
    <body>
        <div x-data="{ sidebarOpen: false }" class="min-h-screen flex flex-col md:flex-row bg-[var(--bg-app)]">
            
            @include('layouts.sidebar')

            <main class="flex-1 flex flex-col min-w-0">
                <!-- Mobile Header -->
                <div class="md:hidden flex items-center justify-between p-4 border-b border-[var(--border-color)] bg-[var(--bg-header)] sticky top-0 z-30">
                    <div class="flex items-center gap-3">
                        @php $logo = \App\Models\Setting::get('property_logo'); @endphp
                        @if($logo)
                            <img src="{{ asset($logo) }}" alt="Logo" class="h-12 w-auto object-contain theme-logo">
                        @else
                            <img src="{{ asset('images/logo.png') }}" alt="Logo" class="h-12 w-auto object-contain theme-logo">
                        @endif
                        <div class="font-['Source_Serif_4'] font-semibold text-lg leading-tight tracking-tight text-[var(--text-main)] truncate max-w-[200px]">
                            {{ \App\Models\Setting::get('property_name', config('app.name')) }}
                        </div>
                    </div>
                    <button @click="sidebarOpen = true" class="p-2 -mr-2 text-[var(--text-muted)] hover:text-[var(--text-main)]">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                </div>

                @if (isset($header))
                    <header class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 p-4 md:px-7 md:pt-5 md:pb-3 border-b border-[var(--border-color)] bg-[var(--bg-header)] md:sticky md:top-0 z-20">
                        {{ $header }}
                    </header>
                @endif

                <div class="p-4 md:p-7 md:pb-14 min-w-0 max-w-full">
                    @if(session('success'))
                        <div style="margin-bottom:20px; padding:12px 16px; background:var(--alert-success-bg); border:1px solid var(--alert-success-bd); color:var(--alert-success-fg); border-radius:2px; font-size:14px">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if($errors->any())
                        <div style="margin-bottom:20px; padding:12px 16px; background:var(--alert-danger-bg); border:1px solid var(--alert-danger-bd); color:var(--alert-danger-fg); border-radius:2px; font-size:14px">
                            <ul style="margin:0; padding-left:20px">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
