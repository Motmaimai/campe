<div>
    <x-staff.page-header title="Giao dịch SePay" subtitle="Đối soát chuyển khoản đã gắn với thanh toán của chi nhánh">
        <x-slot:actions>
            <button type="button" class="btn btn-secondary btn-sm" wire:click="refreshTransactions" wire:loading.attr="disabled">
                <x-heroicon-o-arrow-path class="size-4" /> Tải lại
            </button>
        </x-slot:actions>
    </x-staff.page-header>

    <div class="space-y-5 px-4 pb-10 lg:px-6">
        <section class="rounded-xl border border-forest-900/10 bg-white p-4 sm:p-5">
            <h2 class="mb-3 font-semibold">Tra cứu giao dịch</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1.25fr]">
                <label class="field-label">Mã hoặc nội dung giao dịch
                    <input class="field-input mt-1" wire:model.live.debounce.350ms="search" type="search" maxlength="100" placeholder="Nhập mã hoặc nội dung">
                </label>
                <label class="field-label">Từ ngày <input class="field-input mt-1" wire:model.live="from" type="date"></label>
                <label class="field-label">Đến ngày <input class="field-input mt-1" wire:model.live="through" type="date"></label>
                <label class="field-label">Kết quả đối soát
                    <select class="field-input mt-1" wire:model.live="result">
                        <option value="">Tất cả</option>
                        @foreach ($results as $option)<option value="{{ $option->value }}">{{ $option->getLabel() }}</option>@endforeach
                    </select>
                </label>
            </div>
            <p wire:loading class="mt-2 text-sm" role="status">Đang cập nhật giao dịch…</p>
            @if ($filterError)<p class="mt-2 text-sm text-red-700" role="alert">{{ $filterError }}</p>@endif
        </section>
        @unless ($filterError)
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <x-staff.stat label="Webhook" :value="$summary['count']" />
                <x-staff.stat label="Tiền vào ghi nhận" :value="format_money($summary['incoming'])" />
                <x-staff.stat label="Tiền đã khớp" :value="format_money($summary['matched'])" />
                <x-staff.stat label="Webhook chưa khớp hoặc ngoài luồng" :value="$summary['review']" tone="warn" />
            </div>
            <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white [&_td_small]:block [&_td_small]:break-words">
                <h2 class="border-b border-forest-900/10 px-4 py-3 font-semibold">Giao dịch nhận được</h2>
                @if ($events->isEmpty())
                    <div class="grid place-items-center gap-2 p-8 text-center">
                        <x-heroicon-o-inbox class="size-8 text-forest-900/45" />
                        <p class="font-medium">Chưa có giao dịch trong phạm vi đã chọn.</p>
                        <p class="text-sm text-forest-900/65">Thử đổi khoảng ngày hoặc mã tra cứu.</p>
                    </div>
                @else
                    @include('livewire.staff.partials.sepay-table', ['filament' => false])
                    <div class="p-4">{{ $events->links() }}</div>
                @endif
            </section>
        @endunless
    </div>
</div>
