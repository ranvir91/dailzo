<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Plain, dependency-free log tail viewer at /logs (see routes/web.php and
 * LogViewerAuth) — intentionally outside the Atlas/Octa Filament panels so
 * it keeps working even if the portal login itself is broken.
 */
class LogViewerController extends Controller
{
    private const LOGS = [
        'laravel' => ['label' => 'Laravel', 'file' => 'laravel.log'],
        'mobile' => ['label' => 'Mobile app', 'file' => 'mobile.log'],
        'delivery' => ['label' => 'Delivery app', 'file' => 'delivery.log'],
    ];

    public function index(Request $request): View
    {
        $active = $request->query('log', 'laravel');

        if (! array_key_exists($active, self::LOGS)) {
            $active = 'laravel';
        }

        $path = storage_path('logs/'.self::LOGS[$active]['file']);

        return view('logs.index', [
            'logs' => self::LOGS,
            'active' => $active,
            'contents' => $this->tail($path),
        ]);
    }

    /**
     * Returns up to $maxLines of $path's tail, reading at most $maxBytes
     * from the end so a multi-GB log file can't exhaust memory.
     */
    private function tail(string $path, int $maxLines = 500, int $maxBytes = 512 * 1024): string
    {
        if (! is_file($path)) {
            return '';
        }

        $size = filesize($path);
        $handle = fopen($path, 'r');
        fseek($handle, max(0, $size - $maxBytes));
        $contents = stream_get_contents($handle);
        fclose($handle);

        $lines = explode("\n", $contents);

        return implode("\n", array_slice($lines, -$maxLines));
    }
}
