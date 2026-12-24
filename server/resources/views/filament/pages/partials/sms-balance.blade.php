<div class="flex items-center gap-4">
    <x-filament::button wire:click="checkSmsBalance" wire:loading.attr="disabled" wire:target="checkSmsBalance">
        Check balance
    </x-filament::button>

    @if ($balance)
        @if ($balance['ok'])
            <p class="text-sm font-medium text-gray-700 dark:text-gray-200">{{ $balance['balance'] }}</p>
        @else
            <p class="text-sm text-danger-600 dark:text-danger-400">{{ $balance['message'] ?? 'Could not check balance.' }}</p>
        @endif
    @endif
</div>
