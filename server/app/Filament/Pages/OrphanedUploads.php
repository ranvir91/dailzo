<?php

namespace App\Filament\Pages;

use App\Services\OrphanedUploadsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class OrphanedUploads extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-trash';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Optimize server';

    protected static ?string $title = 'Optimize server';

    protected static string $view = 'filament.pages.orphaned-uploads';

    /** @var Collection<int, array{path: string, name: string, size: int, modifiedAt: int, url: string}> */
    public Collection $orphans;

    public function mount(): void
    {
        $this->refresh();
    }

    public function refresh(): void
    {
        $this->orphans = app(OrphanedUploadsService::class)->find();
    }

    public function deleteFile(string $path): void
    {
        app(OrphanedUploadsService::class)->delete([$path]);

        $this->refresh();

        Notification::make()->title('File deleted')->success()->send();
    }

    public function deleteAll(): void
    {
        $count = app(OrphanedUploadsService::class)->delete($this->orphans->pluck('path')->all());

        $this->refresh();

        Notification::make()->title("Deleted {$count} orphaned file(s)")->success()->send();
    }

    public function getTotalSize(): string
    {
        $bytes = $this->orphans->sum('size');

        return $bytes >= 1024 * 1024
            ? number_format($bytes / (1024 * 1024), 1).' MB'
            : number_format($bytes / 1024, 1).' KB';
    }
}
