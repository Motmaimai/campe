<div class="campe-sepay-admin">
    <x-filament::section heading="Đối soát chuyển khoản" description="Tra cứu webhook ngân hàng theo mã thanh toán hoặc nội dung chuyển khoản." icon="heroicon-o-arrows-right-left">
        <x-slot name="afterHeader">
            <x-filament::button type="button" color="gray" icon="heroicon-o-arrow-path" wire:click="refreshTransactions">Tải lại</x-filament::button>
        </x-slot>
        <div @class(['campe-report-filters campe-report-filters-sepay', 'campe-report-filters-has-branch' => count($branches) > 1 || auth()->user()->isSuperAdmin()])>
            @if (count($branches) > 1 || auth()->user()->isSuperAdmin())
                <div class="campe-report-field">
                    <label for="sepay-branch">Chi nhánh</label>
                    <x-filament.branch-picker id="sepay-branch" :options="$branches" model="branchId" :value="$branchId" allow-empty empty-label="Tất cả chi nhánh được phép xem" />
                </div>
            @endif
            <div class="campe-report-field">
                <label for="sepay-search">Mã hoặc nội dung giao dịch</label>
                <x-filament::input.wrapper><x-filament::input id="sepay-search" type="search" wire:model.live.debounce.350ms="search" maxlength="100" placeholder="Nhập mã hoặc nội dung" /></x-filament::input.wrapper>
            </div>
            <div class="campe-report-field"><label for="sepay-from">Từ ngày</label><x-filament::input.wrapper><x-filament::input id="sepay-from" type="date" wire:model.live="from" /></x-filament::input.wrapper></div>
            <div class="campe-report-field"><label for="sepay-through">Đến ngày</label><x-filament::input.wrapper><x-filament::input id="sepay-through" type="date" wire:model.live="through" /></x-filament::input.wrapper></div>
            <div class="campe-report-field">
                <label for="sepay-result">Kết quả đối soát</label>
                <x-filament::input.wrapper><x-filament::input.select id="sepay-result" wire:model.live="result">
                    <option value="">Tất cả</option>
                    @foreach ($results as $option)<option value="{{ $option->value }}">{{ $option->getLabel() }}</option>@endforeach
                </x-filament::input.select></x-filament::input.wrapper>
            </div>
        </div>
        @if ($filterError)
            <div class="campe-report-meta"><p role="alert">{{ $filterError }}</p></div>
        @elseif ($summary)
            <div class="campe-report-meta">
                <p wire:loading.remove>{{ number_format($summary['count'], 0, ',', '.') }} webhook · {{ format_money($summary['incoming']) }} tiền vào ghi nhận</p>
                <p wire:loading role="status">Đang cập nhật giao dịch…</p>
            </div>
        @endif
    </x-filament::section>

    @unless ($filterError)
        <x-filament::section heading="Tổng hợp đối soát" compact>
            <dl class="campe-analytics-kpis">
                @foreach (['Webhook' => $summary['count'], 'Tiền vào ghi nhận' => format_money($summary['incoming']), 'Tiền đã khớp' => format_money($summary['matched']), 'Webhook chưa khớp hoặc ngoài luồng' => $summary['review']] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-filament::section>
        <x-filament::section heading="Giao dịch nhận được" compact>
            @if ($events->isEmpty())
                <x-filament::empty-state icon="heroicon-o-inbox" heading="Chưa có giao dịch trong phạm vi đã chọn." description="Thử đổi kỳ báo cáo hoặc bỏ bớt bộ lọc." />
            @else
                @include('livewire.staff.partials.sepay-table', ['filament' => true])
                <x-filament::pagination :paginator="$events" />
            @endif
        </x-filament::section>
    @endunless
</div>
