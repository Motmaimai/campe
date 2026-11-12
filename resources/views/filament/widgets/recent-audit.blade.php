<x-filament-widgets::widget>
    <x-filament::section heading="Thao tác quan trọng gần đây">
        @forelse ($logs as $log)
            <div class="campe-list-row">
                <div style="min-width:0;font-size:.875rem">
                    <p class="strong">{{ \App\Support\AuditLabels::label($log->action) }}</p>
                    <p class="campe-muted">{{ $log->user?->name ?? 'Hệ thống' }}@if ($log->branch) · {{ $log->branch->name }}@endif</p>
                </div>
                <time class="campe-muted" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->diffForHumans() }}</time>
            </div>
        @empty
            <p class="campe-muted">Chưa có nhật ký.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
