<x-filament-widgets::widget>
    <x-filament::section heading="Recent sensitive activity">
        @forelse ($logs as $log)
            <div class="flex items-start justify-between gap-3 border-b border-gray-100 py-2 last:border-0 dark:border-white/5">
                <div class="min-w-0 text-sm">
                    <p class="font-medium">{{ str($log->action)->replace(['.', '_'], ' ')->ucfirst() }}</p>
                    <p class="text-xs text-gray-500">{{ $log->user?->name ?? 'System' }}@if ($log->branch) · {{ $log->branch->name }}@endif</p>
                </div>
                <time class="shrink-0 text-xs text-gray-500" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time>
            </div>
        @empty
            <p class="text-sm text-gray-500">Nothing logged yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
