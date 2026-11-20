<div>
    <x-staff.page-header title="Báo cáo tác nghiệp" :subtitle="$branch->name.' · '.$from->format('d/m/Y').($from->eq($to) ? '' : ' – '.$to->format('d/m/Y'))">
        <x-slot:actions>
            @foreach (['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày'] as $key => $label)
                <button type="button" wire:click="$set('range', '{{ $key }}')" @class(['btn btn-sm', 'btn-primary' => $range === $key, 'btn-secondary' => $range !== $key])>{{ $label }}</button>
            @endforeach
        </x-slot:actions>
    </x-staff.page-header>
    <div class="space-y-6 px-4 pb-12 lg:px-6" wire:loading.class="opacity-60">
        <section>
            <h2 class="mb-3 text-sm font-semibold text-forest-900/60 uppercase">Bán hàng</h2>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <x-staff.stat label="Đơn POS" :value="$report['pos_orders']" />
                <x-staff.stat label="Đơn POS hoàn thành" :value="$report['pos_completed']" />
                <x-staff.stat label="Đơn trực tuyến" :value="$report['online_orders']" />
                <x-staff.stat label="Đơn đã hủy" :value="$report['orders_cancelled']" tone="warn" />
                @if ($report['pos_sales'])
                    <x-staff.stat label="Doanh thu POS đã thu" :value="$report['pos_sales']->format()" hint="Chỉ hiển thị với quyền báo cáo chi nhánh" />
                @endif
            </div>
        </section>
        <section>
            <h2 class="mb-3 text-sm font-semibold text-forest-900/60 uppercase">Lưu trú & biên bản</h2>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <x-staff.stat label="Đã nhận phòng" :value="$report['checked_in']" />
                <x-staff.stat label="Đã trả phòng" :value="$report['checked_out']" />
                <x-staff.stat label="Biên bản hoàn tất" :value="$report['handovers_completed']" />
                <x-staff.stat label="Biên bản tranh chấp" :value="$report['handovers_disputed']" tone="danger" />
            </div>
        </section>
        <section>
            <h2 class="mb-3 text-sm font-semibold text-forest-900/60 uppercase">Việc còn lại (hiện tại)</h2>
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <x-staff.stat label="Chờ nhận phòng" :value="$report['remaining_arrivals']" :href="route('staff.check-in')" tone="warn" />
                <x-staff.stat label="Chờ trả phòng" :value="$report['remaining_departures']" :href="route('staff.check-out')" tone="warn" />
                <x-staff.stat label="Biên bản chờ ký / đang kiểm" :value="$report['handovers_pending']" tone="warn" />
                <x-staff.stat label="Bất thường chờ xử lý" :value="$report['incidents_open']" tone="danger" />
            </div>
        </section>
    </div>
</div>
