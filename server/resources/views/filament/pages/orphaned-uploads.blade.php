<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Files in <code>public/uploads</code> that no product image or category icon references.
        Safe to delete — the same check the <code>uploads:prune-orphans</code> command runs.
    </p>

    @if ($orphans->isEmpty())
        <div class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-gray-500 dark:border-gray-600 dark:text-gray-400">
            No orphaned files found.
        </div>
    @else
        <div class="flex items-center justify-between">
            <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
                {{ $orphans->count() }} orphaned file(s) &middot; {{ $this->getTotalSize() }}
            </p>

            <x-filament::button
                color="danger"
                wire:click="deleteAll"
                wire:confirm="Delete all {{ $orphans->count() }} orphaned file(s)? This cannot be undone."
            >
                Delete all
            </x-filament::button>
        </div>

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
            @foreach ($orphans as $file)
                <div wire:key="orphan-{{ $file['path'] }}" class="flex flex-col gap-2 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <img
                        src="{{ $file['url'] }}"
                        alt="{{ $file['name'] }}"
                        loading="lazy"
                        class="aspect-square w-full rounded-md border border-gray-100 object-contain dark:border-gray-800"
                        onerror="this.style.display='none'"
                    />

                    <p class="truncate text-xs text-gray-700 dark:text-gray-300" title="{{ $file['name'] }}">
                        {{ $file['name'] }}
                    </p>

                    <p class="text-xs text-gray-400 dark:text-gray-500">
                        {{ number_format($file['size'] / 1024, 1) }} KB &middot;
                        {{ \Illuminate\Support\Carbon::createFromTimestamp($file['modifiedAt'])->diffForHumans() }}
                    </p>

                    <x-filament::button
                        size="xs"
                        color="danger"
                        outlined
                        wire:click="deleteFile('{{ $file['path'] }}')"
                        wire:confirm="Delete {{ $file['name'] }}?"
                    >
                        Delete
                    </x-filament::button>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
