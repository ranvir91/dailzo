<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Logs — {{ config('app.name') }}</title>
    <meta name="robots" content="noindex, nofollow">
    <style>
        :root { color-scheme: dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, system-ui, sans-serif;
            background: #0f1115;
            color: #d6d9e0;
        }
        header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            padding: 12px 20px;
            background: #171a21;
            border-bottom: 1px solid #262a33;
        }
        header h1 { font-size: 15px; font-weight: 600; margin: 0; color: #fff; }
        nav { display: flex; gap: 6px; flex-wrap: wrap; }
        nav a {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            text-decoration: none;
            color: #a9afbc;
            border: 1px solid #262a33;
        }
        nav a.active { background: #2e7d32; color: #fff; border-color: #2e7d32; }
        nav a:hover:not(.active) { background: #1f232c; }
        .refresh {
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            text-decoration: none;
            color: #a9afbc;
            border: 1px solid #262a33;
        }
        .refresh:hover { background: #1f232c; }
        form.clear-log { margin: 0; }
        button.clear-log {
            padding: 6px 14px;
            border-radius: 6px;
            font-size: 13px;
            cursor: pointer;
            color: #e5484d;
            background: transparent;
            border: 1px solid #262a33;
        }
        button.clear-log:hover { background: #1f232c; }
        .status {
            background: #16301c;
            border: 1px solid #2e7d32;
            color: #9be8a4;
            border-radius: 6px;
            padding: 8px 14px;
            font-size: 13px;
            margin-bottom: 14px;
        }
        main { padding: 16px 20px; }
        form.filters {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        form.filters input[type="text"],
        form.filters select {
            background: #171a21;
            border: 1px solid #262a33;
            color: #d6d9e0;
            border-radius: 6px;
            padding: 7px 10px;
            font-size: 13px;
        }
        form.filters input[type="text"] { flex: 1 1 240px; min-width: 180px; }
        form.filters button {
            background: #2e7d32;
            border: 1px solid #2e7d32;
            color: #fff;
            border-radius: 6px;
            padding: 7px 16px;
            font-size: 13px;
            cursor: pointer;
        }
        form.filters a.clear {
            color: #a9afbc;
            font-size: 13px;
            text-decoration: none;
            padding: 7px 10px;
        }
        form.filters a.clear:hover { text-decoration: underline; }
        .meta { color: #666; font-size: 12px; margin: 0 0 14px; }
        .empty { color: #666; font-style: italic; }
        .entry {
            background: #0b0d11;
            border: 1px solid #262a33;
            border-left: 3px solid #3a3f4b;
            border-radius: 8px;
            margin-bottom: 10px;
            overflow: hidden;
        }
        .entry.level-error, .entry.level-critical, .entry.level-emergency, .entry.level-alert {
            border-left-color: #e5484d;
        }
        .entry.level-warning { border-left-color: #f0a830; }
        .entry.level-info, .entry.level-notice { border-left-color: #4a9eff; }
        .entry.level-debug { border-left-color: #5c6370; }
        .entry-head {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 14px;
            background: #12151b;
            font-size: 11.5px;
            color: #8a90a0;
        }
        .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
            color: #0f1115;
            background: #5c6370;
        }
        .level-error .badge, .level-critical .badge, .level-emergency .badge, .level-alert .badge { background: #e5484d; color: #fff; }
        .level-warning .badge { background: #f0a830; }
        .level-info .badge, .level-notice .badge { background: #4a9eff; }
        .entry pre {
            margin: 0;
            padding: 12px 14px;
            font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace;
            font-size: 12.5px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }
        mark { background: #f0a830; color: #0f1115; border-radius: 2px; padding: 0 1px; }
    </style>
</head>
<body>
    <header>
        <h1>Logs</h1>
        <nav>
            @foreach ($logs as $key => $log)
                <a href="{{ url('/logs') }}?log={{ $key }}" class="{{ $key === $active ? 'active' : '' }}">{{ $log['label'] }}</a>
            @endforeach
            <a href="{{ url('/logs') }}?log={{ $active }}" class="refresh">Refresh</a>
            <form class="clear-log" method="post" action="{{ route('logs.clear') }}" onsubmit="return confirm('Clear the {{ $logs[$active]['label'] }} log? This empties {{ $logs[$active]['file'] }} and cannot be undone.');">
                @csrf
                <input type="hidden" name="log" value="{{ $active }}">
                <button type="submit" class="clear-log">Clear log</button>
            </form>
        </nav>
    </header>
    <main>
        @if (session('status'))
            <p class="status">{{ session('status') }}</p>
        @endif

        <form class="filters" method="get" action="{{ url('/logs') }}">
            <input type="hidden" name="log" value="{{ $active }}">
            <input type="text" name="q" value="{{ $search }}" placeholder="Search message, context, stack trace…">
            <select name="level">
                <option value="">All levels</option>
                @foreach ($levels as $levelOption)
                    <option value="{{ $levelOption }}" {{ $level === $levelOption ? 'selected' : '' }}>{{ ucfirst($levelOption) }}</option>
                @endforeach
            </select>
            <select name="limit">
                @foreach ($limits as $limitOption)
                    <option value="{{ $limitOption }}" {{ $limit === $limitOption ? 'selected' : '' }}>{{ $limitOption }} entries</option>
                @endforeach
            </select>
            <button type="submit">Filter</button>
            @if ($search !== '' || $level !== '')
                <a class="clear" href="{{ url('/logs') }}?log={{ $active }}">Clear</a>
            @endif
        </form>

        <p class="meta">
            Showing {{ number_format(count($entries)) }} of {{ number_format($matchedCount) }} matching
            {{ \Illuminate\Support\Str::plural('entry', $matchedCount) }}
            (searched the last {{ number_format($totalEntries) }} in {{ $logs[$active]['file'] }}), newest first.
        </p>

        @if (empty($entries))
            <p class="empty">No log entries {{ $search !== '' || $level !== '' ? 'match that filter' : 'yet' }}.</p>
        @else
            @foreach ($entries as $entry)
                <div class="entry {{ $entry['level'] !== '' ? 'level-'.$entry['level'] : '' }}">
                    @if ($entry['level'] !== '' || $entry['timestamp'] !== '')
                        <div class="entry-head">
                            @if ($entry['level'] !== '')
                                <span class="badge">{{ $entry['level'] }}</span>
                            @endif
                            @if ($entry['timestamp'] !== '')
                                <span>{{ $entry['timestamp'] }}</span>
                            @endif
                        </div>
                    @endif
                    <pre>{!! $search !== '' ? preg_replace('/('.preg_quote($search, '/').')/i', '<mark>$1</mark>', e($entry['text'])) : e($entry['text']) !!}</pre>
                </div>
            @endforeach
        @endif
    </main>
</body>
</html>
