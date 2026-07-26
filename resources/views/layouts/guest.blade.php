<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \App\Models\Setting::get('property_name', config('app.name', 'Laravel')) }} - Login</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Source+Serif+4:opsz,wght@8..60,400;8..60,600;8..60,700&family=IBM+Plex+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <script>
            const savedTheme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', savedTheme);
        </script>
        <style>
            :root {
                --bg-app: oklch(0.96 0.005 250); 
                --bg-card: oklch(1 0 0);
                --text-main: oklch(0.3 0.015 250);
                --text-muted: oklch(0.5 0.01 250);
                --border-color: oklch(0.3 0.01 250 / 0.15);
                --accent: oklch(0.55 0.1 220);
            }
            :root[data-theme="dark"] {
                --bg-app: oklch(0.18 0.01 250);
                --bg-card: oklch(0.25 0.01 250);
                --text-main: oklch(0.95 0.01 250);
                --text-muted: oklch(0.7 0.01 250);
                --border-color: oklch(0.9 0.01 250 / 0.15);
                --accent: oklch(0.65 0.12 220);
            }
            :root[data-theme="dark"] .theme-logo {
                filter: brightness(0) invert(1);
            }
            body { font-family: 'IBM Plex Sans', sans-serif; color: var(--text-main); background: var(--bg-app); }
        </style>
    </head>
    <body class="antialiased">
        <div style="min-height:100vh; display:flex; flex-direction:column; justify-content:center; items-center; padding:24px">
            <div style="width:100%; max-width:400px; margin:0 auto; display:flex; flex-direction:column; align-items:center; gap:24px">
                
                <!-- Logo & Property Info -->
                <div style="display:flex; flex-direction:column; align-items:center; gap:16px; text-align:center">
                    <a href="/">
                        <x-application-logo style="height:130px; width:auto" class="theme-logo" />
                    </a>
                    <div style="display:flex; flex-direction:column; gap:4px">
                        <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:24px; font-weight:700">{{ \App\Models\Setting::get('property_name', config('app.name')) }}</h1>
                        @php $address = \App\Models\Setting::get('property_address'); @endphp
                        @if($address)
                            <div style="font-size:13px; color:var(--text-muted)">{{ Str::limit(str_replace(["\r", "\n"], ', ', $address), 60) }}</div>
                        @endif
                    </div>
                </div>

                <!-- Auth Card -->
                <div style="width:100%; padding:32px; background:var(--bg-card); border:1px solid var(--border-color); border-radius:4px; box-shadow:0 4px 6px rgba(0,0,0,0.05)">
                    {{ $slot }}
                </div>
                
                <div style="text-align:center; font-size:12px; color:var(--text-muted)">
                    &copy; {{ date('Y') }} {{ \App\Models\Setting::get('property_name', config('app.name')) }}. All rights reserved.
                </div>
            </div>
        </div>
    </body>
</html>
