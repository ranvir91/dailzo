<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Plain, dependency-free log tail viewer at /logs (see routes/web.php and
 * LogViewerAuth) — intentionally outside the Atlas/Octa Filament panels so
 * it keeps working even if the portal login itself is broken.
 *
 * Parses the raw tail into discrete entries (a "[timestamp] channel.LEVEL:"
 * line plus whatever context/stack-trace lines follow it) so search and the
 * level filter act on a whole error at once rather than one raw line at a
 * time, and are shown newest-first — the end an admin almost always wants
 * when something's just broken.
 */
class LogViewerController extends Controller
{
    private const LOGS = [
        'laravel' => ['label' => 'Laravel', 'file' => 'laravel.log'],
        'mobile' => ['label' => 'Mobile app', 'file' => 'mobile.log'],
        'delivery' => ['label' => 'Delivery app', 'file' => 'delivery.log'],
    ];

    private const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    private const LIMITS = [50, 200, 500, 1000];

    // How far back we search/filter within — bounded so a multi-GB log file
    // can't exhaust memory or CPU on a basic shared-hosting plan.
    private const MAX_BYTES = 2 * 1024 * 1024;

    public function index(Request $request): View
    {
        $active = $request->query('log', 'laravel');
        if (! array_key_exists($active, self::LOGS)) {
            $active = 'laravel';
        }

        $search = trim((string) $request->query('q', ''));

        $level = (string) $request->query('level', '');
        if (! in_array($level, self::LEVELS, true)) {
            $level = '';
        }

        $limit = (int) $request->query('limit', 200);
        if (! in_array($limit, self::LIMITS, true)) {
            $limit = 200;
        }

        $path = storage_path('logs/'.self::LOGS[$active]['file']);
        $entries = $this->parseEntries($path);
        $totalEntries = count($entries);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $entries = array_filter($entries, fn (array $entry) => str_contains(mb_strtolower($entry['text']), $needle));
        }
        if ($level !== '') {
            $entries = array_filter($entries, fn (array $entry) => $entry['level'] === $level);
        }

        $matchedCount = count($entries);

        // Newest first, then truncate — so the limit keeps the most recent
        // matches rather than the oldest ones in the tail window.
        $entries = array_slice(array_reverse($entries), 0, $limit);

        return view('logs.index', [
            'logs' => self::LOGS,
            'levels' => self::LEVELS,
            'limits' => self::LIMITS,
            'active' => $active,
            'entries' => $entries,
            'search' => $search,
            'level' => $level,
            'limit' => $limit,
            'totalEntries' => $totalEntries,
            'matchedCount' => $matchedCount,
        ]);
    }

    /**
     * Empties (not deletes) the selected log file in place — so an admin
     * can reclaim disk space on a big file without the app needing to
     * recreate it (and without touching its permissions/ownership).
     */
    public function clear(Request $request): RedirectResponse
    {
        $log = (string) $request->input('log', 'laravel');
        if (! array_key_exists($log, self::LOGS)) {
            $log = 'laravel';
        }

        $path = storage_path('logs/'.self::LOGS[$log]['file']);
        if (is_file($path)) {
            file_put_contents($path, '');
        }

        return redirect()->route('logs.index', ['log' => $log])
            ->with('status', self::LOGS[$log]['label'].' log cleared.');
    }

    /**
     * Reads up to self::MAX_BYTES from the end of $path and splits it into
     * discrete log entries, each starting at a "[timestamp] channel.LEVEL:"
     * line with whatever follows (context arrays, stack traces) attached
     * until the next timestamped line.
     *
     * @return list<array{text: string, level: string, timestamp: string}>
     */
    private function parseEntries(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $size = filesize($path);
        $handle = fopen($path, 'r');
        fseek($handle, max(0, $size - self::MAX_BYTES));
        $contents = stream_get_contents($handle);
        fclose($handle);

        if ($size > self::MAX_BYTES) {
            // We didn't start at the real beginning of the file, so the
            // first fragment is a truncated tail of an earlier entry — drop
            // everything before the first full timestamped line.
            $contents = preg_replace('/^.*?(?=\[\d{4}-\d{2}-\d{2})/s', '', $contents, 1) ?? $contents;
        }

        if (trim($contents) === '') {
            return [];
        }

        $pattern = '/^\[(\d{4}-\d{2}-\d{2}[^\]]+)\]\s+\S+\.(\w+):/mi';
        preg_match_all($pattern, $contents, $matches, PREG_OFFSET_CAPTURE);

        if (empty($matches[0])) {
            // Doesn't look like a Laravel-formatted log line — still show it
            // as a single untyped entry rather than hiding it.
            return [['text' => trim($contents), 'level' => '', 'timestamp' => '']];
        }

        $entries = [];
        $count = count($matches[0]);
        foreach ($matches[0] as $i => [, $offset]) {
            $end = $i + 1 < $count ? $matches[0][$i + 1][1] : strlen($contents);
            $entries[] = [
                'text' => trim(substr($contents, $offset, $end - $offset)),
                'level' => strtolower($matches[2][$i][0]),
                'timestamp' => $matches[1][$i][0],
            ];
        }

        return $entries;
    }
}
