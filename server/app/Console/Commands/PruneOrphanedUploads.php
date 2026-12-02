<?php

namespace App\Console\Commands;

use App\Services\OrphanedUploadsService;
use Illuminate\Console\Command;

/**
 * Deletes files under public/uploads that no product image or category icon
 * references. See OrphanedUploadsService for the matching logic — the same
 * service backs the "Optimize server" page in Atlas.
 */
class PruneOrphanedUploads extends Command
{
    protected $signature = 'uploads:prune-orphans {--dry-run : List the orphaned files without deleting them}';

    protected $description = 'Delete uploaded files that no product image or category icon references';

    public function handle(OrphanedUploadsService $service): int
    {
        $orphans = $service->find();

        if ($orphans->isEmpty()) {
            $this->info('No orphaned uploads found.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');

        foreach ($orphans as $file) {
            $this->line(($dryRun ? '[dry-run] would delete ' : 'Deleting ').$file['path']);
        }

        if (! $dryRun) {
            $service->delete($orphans->pluck('path')->all());
        }

        $this->info(($dryRun ? 'Would remove ' : 'Removed ').$orphans->count().' orphaned file(s).');

        return self::SUCCESS;
    }
}
