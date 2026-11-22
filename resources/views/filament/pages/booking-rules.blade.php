<x-filament-panels::page>
    <p class="campe-muted">Quy tắc mới áp dụng cho lượt đặt mới. Điều kiện đã lưu cùng lượt đặt hiện có được giữ lại.</p>
    <form wire:submit="save" wire:confirm="Áp dụng thay đổi cho lượt đặt mới, gồm cả các điều kiện thanh toán đã chỉnh sửa?" class="space-y-6">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">Lưu thay đổi</x-filament::button>
            <x-filament::button color="gray" type="button" wire:click="reload">Hủy thay đổi</x-filament::button>
        </div>
    </form>
    <x-filament::section heading="Lịch sử thay đổi">
        <div class="space-y-3">
            @forelse ($history as $entry)
                <details>
                    <summary>{{ $entry->created_at->format('d/m/Y H:i') }} · {{ $entry->user?->name }} · Phiên bản {{ $entry->properties['version'] }}</summary>
                    @foreach (\App\Services\Reservation\BookingPolicyService::LABELS as $key => $label)
                        @php
                            $before = $entry->properties['before'] ?? [];
                            $after = $entry->properties['after'] ?? [];
                            $old = array_key_exists($key, $before) ? json_encode($before[$key], JSON_UNESCAPED_UNICODE) : 'Kế thừa';
                            $new = array_key_exists($key, $after) ? json_encode($after[$key], JSON_UNESCAPED_UNICODE) : 'Kế thừa';
                        @endphp
                        @if ($old !== $new)
                            <p>{{ $label }} · {{ $old }} → {{ $new }}</p>
                        @endif
                        @if (in_array($key, $entry->properties['locks_before'] ?? [], true) !== in_array($key, $entry->properties['locks_after'] ?? [], true))
                            <p>{{ $label }} · {{ in_array($key, $entry->properties['locks_after'], true) ? 'Đã khóa ghi đè' : 'Đã mở ghi đè' }}</p>
                        @endif
                    @endforeach
                </details>
            @empty
                <p class="campe-muted">Chưa có thay đổi.</p>
            @endforelse
        </div>
    </x-filament::section>
</x-filament-panels::page>
