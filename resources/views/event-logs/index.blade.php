<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Diagnostics &amp; Audit</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Event Log</h1>
        </div>
        <form action="{{ route('event-logs.clear') }}" method="POST" onsubmit="return confirm('Clear all recorded events?');" style="margin:0">
            @csrf
            @method('DELETE')
            <button type="submit" style="padding:8px 14px; background:transparent; color:oklch(0.6 0.15 20); border:1px solid oklch(0.6 0.15 20 / 0.35); font-size:12.5px; font-weight:500; border-radius:2px; cursor:pointer">Clear Log</button>
        </form>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:20px">
        <!-- Filters -->
        <form method="GET" action="{{ route('event-logs.index') }}" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap">
            <select name="source" onchange="this.form.submit()" style="padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                <option value="">All Sources</option>
                @foreach(['zoho' => 'Zoho Books', 'mcp' => 'Gemini / MCP', 'web' => 'Web UI', 'system' => 'System'] as $srcVal => $srcLabel)
                    <option value="{{ $srcVal }}" {{ request('source') === $srcVal ? 'selected' : '' }}>{{ $srcLabel }}</option>
                @endforeach
            </select>
            <select name="level" onchange="this.form.submit()" style="padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
                <option value="">All Levels</option>
                @foreach(['success' => 'Success', 'error' => 'Error', 'warning' => 'Warning', 'info' => 'Info'] as $lvlVal => $lvlLabel)
                    <option value="{{ $lvlVal }}" {{ request('level') === $lvlVal ? 'selected' : '' }}>{{ $lvlLabel }}</option>
                @endforeach
            </select>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Search event, entity, message..." style="width:260px; max-width:100%; padding:8px 12px; font-size:13px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); color:var(--text-main)">
            <button type="submit" style="padding:8px 14px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); font-size:13px; font-weight:500; cursor:pointer; border-radius:2px">Filter</button>
            @if(request()->filled('source') || request()->filled('level') || request()->filled('search'))
                <a href="{{ route('event-logs.index') }}" style="font-size:12.5px; color:var(--text-muted); text-decoration:none">Reset</a>
            @endif
        </form>

        <!-- Table -->
        <div style="border:1px solid var(--border-color); border-radius:2px; background:var(--bg-card); overflow-x:auto">
            <table style="width:100%; border-collapse:collapse; text-align:left; font-size:13px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em; white-space:nowrap">Time</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Source / Level</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Event &amp; Entity</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Message &amp; Details</th>
                        <th style="padding:12px 16px; font-weight:600; color:var(--text-muted); font-size:11px; text-transform:uppercase; letter-spacing:0.05em">Actor</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        @php
                            $levelStyles = match ($log->level) {
                                'success' => 'background:var(--badge-success-bg); color:var(--badge-success-fg);',
                                'error' => 'background:var(--badge-danger-bg); color:var(--badge-danger-fg);',
                                'warning' => 'background:var(--badge-warn-bg); color:var(--badge-warn-fg);',
                                default => 'background:var(--badge-neutral-bg); color:var(--badge-neutral-fg);',
                            };
                        @endphp
                        <tr style="border-bottom:1px solid var(--border-color); vertical-align:top">
                            <td style="padding:12px 16px; white-space:nowrap; font-size:12px; color:var(--text-muted); font-family:'IBM Plex Mono',monospace">
                                {{ $log->created_at?->timezone(config('app.timezone'))->format('d M H:i:s') }}
                            </td>
                            <td style="padding:12px 16px; white-space:nowrap">
                                <div style="display:flex; gap:6px; align-items:center">
                                    <span style="padding:2px 7px; border-radius:2px; font-size:10.5px; font-weight:600; text-transform:uppercase; white-space:nowrap; background:var(--border-light); color:var(--text-main)">{{ $log->source }}</span>
                                    <span class="aims-pill" style="padding:2px 8px; font-size:10.5px; text-transform:uppercase; {{ $levelStyles }}">{{ $log->level }}</span>
                                </div>
                            </td>
                            <td style="padding:12px 16px; white-space:nowrap">
                                <div style="font-family:'IBM Plex Mono',monospace; font-size:12px; font-weight:500">{{ $log->event }}</div>
                                @if($log->entity_label)
                                    <div style="font-size:11.5px; color:var(--text-muted); margin-top:2px">{{ $log->entity_label }}</div>
                                @endif
                            </td>
                            <td style="padding:12px 16px; max-width:460px">
                                <div style="line-height:1.4; word-break:break-word">{{ $log->message }}</div>
                                @if(!empty($log->context))
                                    <details style="margin-top:6px">
                                        <summary style="font-size:11.5px; color:var(--accent); cursor:pointer; user-select:none">View JSON context</summary>
                                        <pre style="margin:6px 0 0; padding:8px 10px; background:var(--bg-app); border:1px solid var(--border-color); border-radius:2px; font-family:'IBM Plex Mono',monospace; font-size:11px; overflow-x:auto; white-space:pre-wrap; word-break:break-word">{{ json_encode($log->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                    </details>
                                @endif
                            </td>
                            <td style="padding:12px 16px; white-space:nowrap; font-size:12px; color:var(--text-muted)">
                                {{ $log->user?->name ?? 'System' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="padding:32px 16px; text-align:center; color:var(--text-muted)">
                                No events recorded yet. Events from Zoho Books syncs and Gemini/MCP actions will appear here automatically.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div style="margin-top:10px">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</x-app-layout>
