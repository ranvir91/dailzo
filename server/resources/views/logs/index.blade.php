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
            padding: 12px 20px;
            background: #171a21;
            border-bottom: 1px solid #262a33;
        }
        header h1 { font-size: 15px; font-weight: 600; margin: 0; color: #fff; }
        nav { display: flex; gap: 6px; }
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
        main { padding: 16px 20px; }
        pre {
            margin: 0;
            padding: 16px;
            background: #0b0d11;
            border: 1px solid #262a33;
            border-radius: 8px;
            font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace;
            font-size: 12.5px;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
            max-height: 80vh;
            overflow-y: auto;
        }
        .empty { color: #666; font-style: italic; }
        .meta { color: #666; font-size: 12px; margin: 0 0 10px; }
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
        </nav>
    </header>
    <main>
        <p class="meta">Showing the last 500 lines of {{ $logs[$active]['file'] }}.</p>
        @if ($contents === '')
            <p class="empty">No log entries yet.</p>
        @else
            <pre>{{ $contents }}</pre>
        @endif
    </main>
</body>
</html>
