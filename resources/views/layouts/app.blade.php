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
            }
            :root[data-theme="dark"] {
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
            }
            :root[data-theme="dark"] .theme-logo {
                filter: brightness(0) invert(1);
            }
            body { font-family: 'IBM Plex Sans', sans-serif; color: var(--text-main); }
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
        <div style="display:grid; grid-template-columns:236px minmax(0,1fr); min-height:100vh; background:var(--bg-app)">
            
            @include('layouts.sidebar')

            <main style="min-width:0; display:flex; flex-direction:column">
                @if (isset($header))
                    <header style="display:flex; align-items:flex-end; justify-content:space-between; gap:24px; padding:20px 28px 14px; border-bottom:1px solid var(--border-color); background:var(--bg-header); position:sticky; top:0; z-index:20">
                        {{ $header }}
                    </header>
                @endif

                <div style="padding:24px 28px 56px; min-width:0">
                    @if(session('success'))
                        <div style="margin-bottom:20px; padding:12px 16px; background:oklch(0.95 0.05 150); border:1px solid oklch(0.85 0.1 150); color:oklch(0.4 0.1 150); border-radius:2px; font-size:14px">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if($errors->any())
                        <div style="margin-bottom:20px; padding:12px 16px; background:oklch(0.95 0.05 20); border:1px solid oklch(0.85 0.1 20); color:oklch(0.4 0.1 20); border-radius:2px; font-size:14px">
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
