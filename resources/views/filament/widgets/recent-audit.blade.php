<x-filament-widgets::widget>
    <x-filament::section heading="Recent sensitive activity">
        @forelse ($logs as $log)
            <div class="campe-list-row">
                <div style="min-width:0;font-size:.875rem">
                    <p class="strong">{{ str($log->action)->replace(['.', '_'], ' ')->ucfirst() }}</p>
                    <p class="campe-muted">{{ $log->user?->name ?? 'System' }}@if ($log->branch) · {{ $log->branch->name }}@endif</p>
                </div>
                <time class="campe-muted" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time>
            </div>
        @empty
            <p class="campe-muted">Nothing logged yet.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
