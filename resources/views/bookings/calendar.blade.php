<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">Daily</div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Room Availability Calendar</h1>
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap">
            <a href="{{ route('bookings.calendar', ['start' => $prevStart, 'days' => $daysCount]) }}" style="padding:7px 12px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; border-radius:2px">&larr; Prev</a>
            <a href="{{ route('bookings.calendar', ['days' => $daysCount]) }}" style="padding:7px 12px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; border-radius:2px">Today</a>
            <a href="{{ route('bookings.calendar', ['start' => $nextStart, 'days' => $daysCount]) }}" style="padding:7px 12px; background:var(--bg-card); color:var(--text-main); border:1px solid var(--border-color); text-decoration:none; font-size:12.5px; border-radius:2px">Next &rarr;</a>
            @if(auth()->user()?->canWriteOperations())
                <a href="{{ route('advances.create') }}" style="padding:8px 14px; background:var(--text-main); color:var(--bg-card); text-decoration:none; font-size:12.5px; font-weight:500; border-radius:2px">+ New Booking</a>
            @endif
        </div>
    </x-slot>

    <div style="display:flex; flex-direction:column; gap:16px">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px">
            <div style="font-size:13.5px; font-weight:500">
                {{ $start->format('d M Y') }} &ndash; {{ $end->format('d M Y') }}
            </div>
            <div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap; font-size:12px">
                <div style="display:flex; gap:4px">
                    @foreach([7 => '7d', 14 => '14d', 30 => '30d'] as $d => $label)
                        <a href="{{ route('bookings.calendar', ['start' => $start->toDateString(), 'days' => $d]) }}" style="padding:4px 10px; border:1px solid var(--border-color); border-radius:2px; text-decoration:none; font-size:11.5px; background:{{ $daysCount === $d ? 'var(--text-main)' : 'var(--bg-card)' }}; color:{{ $daysCount === $d ? 'var(--bg-card)' : 'var(--text-main)' }}">{{ $label }}</a>
                    @endforeach
                </div>
                <span style="display:inline-flex; align-items:center; gap:5px"><span style="width:10px; height:10px; border-radius:2px; background:var(--cal-active-bg); border:1px solid var(--cal-active-bd)"></span> Active Advance</span>
                <span style="display:inline-flex; align-items:center; gap:5px"><span style="width:10px; height:10px; border-radius:2px; background:var(--cal-consumed-bg); border:1px solid var(--cal-consumed-bd)"></span> Consumed / Invoiced</span>
            </div>
        </div>

        <div style="border:1px solid var(--border-color); background:var(--bg-card); overflow-x:auto; border-radius:2px">
            <table style="width:100%; border-collapse:collapse; font-size:12px">
                <thead>
                    <tr style="border-bottom:1px solid var(--border-color); background:var(--bg-sidebar)">
                        <th style="position:sticky; left:0; z-index:2; background:var(--bg-sidebar); padding:10px 14px; text-align:left; font-weight:600; min-width:145px; border-right:1px solid var(--border-color)">Room</th>
                        @foreach($dates as $date)
                            @php
                                $isToday = $date->isToday();
                                $isWeekend = $date->isWeekend();
                            @endphp
                            <th style="padding:8px 6px; text-align:center; min-width:74px; border-right:1px solid var(--border-light); font-weight:{{ $isToday ? '700' : '500' }}; background:{{ $isToday ? 'var(--cal-today-th-bg)' : ($isWeekend ? 'var(--hover-bg)' : 'transparent') }}; color:{{ $isToday ? 'var(--text-main)' : 'var(--text-muted)' }}">
                                <div style="font-size:9.5px; text-transform:uppercase; letter-spacing:0.05em">{{ $date->format('D') }}</div>
                                <div style="font-family:'IBM Plex Mono',monospace; font-size:12px">{{ $date->format('d M') }}</div>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($rooms as $room)
                        <tr style="border-bottom:1px solid var(--border-color)">
                            <td style="position:sticky; left:0; z-index:1; background:var(--bg-card); padding:10px 14px; border-right:1px solid var(--border-color); white-space:nowrap">
                                <div style="font-weight:600; color:var(--text-main)">Room {{ $room->room_number }}</div>
                                <div style="font-size:10.5px; color:var(--text-muted)">{{ $room->room_type }}</div>
                            </td>
                            @foreach($dates as $date)
                                @php
                                    $dateKey = $date->toDateString();
                                    $entries = $grid[$room->id][$dateKey] ?? [];
                                    $isOverlap = count($entries) > 1;
                                    $isToday = $date->isToday();
                                @endphp
                                <td style="padding:4px; vertical-align:top; border-right:1px solid var(--border-light); background:{{ $isOverlap ? 'var(--cal-overlap-bg)' : ($isToday ? 'var(--cal-today-td-bg)' : 'transparent') }}">
                                    @foreach($entries as $entry)
                                        @php
                                            $bg = $entry['type'] === 'active' ? 'var(--cal-active-bg)' : 'var(--cal-consumed-bg)';
                                            $fg = $entry['type'] === 'active' ? 'var(--cal-active-fg)' : 'var(--cal-consumed-fg)';
                                            $bd = $entry['type'] === 'active' ? 'var(--cal-active-bd)' : 'var(--cal-consumed-bd)';
                                        @endphp
                                        <a href="{{ $entry['url'] }}" title="{{ $entry['ref'] }} — {{ $entry['label'] }}@if($isOverlap) (OVERLAP!) @endif" style="display:block; margin-bottom:2px; padding:3px 5px; border-radius:2px; background:{{ $bg }}; color:{{ $fg }}; border:1px solid {{ $bd }}; text-decoration:none; font-size:10.5px; font-weight:600; max-width:96px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap">
                                            {{ $entry['label'] }}
                                        </a>
                                    @endforeach
                                    @if($isOverlap)
                                        <div style="font-size:9px; color:var(--color-negative); font-weight:700; text-transform:uppercase">Overlap</div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($dates) + 1 }}" style="padding:32px; text-align:center; color:var(--text-muted)">No rooms found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-app-layout>
