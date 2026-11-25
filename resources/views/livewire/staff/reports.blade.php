<div>
    <x-staff.page-header title="Báo cáo tác nghiệp" :subtitle="$branch->name.' · '.$from->format('d/m/Y').($from->eq($to) ? '' : ' – '.$to->format('d/m/Y'))">
        <x-slot:actions>
            @foreach (['today' => 'Hôm nay', '7d' => '7 ngày', '30d' => '30 ngày'] as $key => $label)
                <button type="button" wire:click="$set('range', '{{ $key }}')" @class(['btn btn-sm', 'btn-primary' => $range === $key, 'btn-secondary' => $range !== $key])>{{ $label }}</button>
            @endforeach
        </x-slot:actions>
    </x-staff.page-header>
    <div class="space-y-6 px-4 pb-12 lg:px-6" wire:loading.class="opacity-60">
        <p wire:loading role="status" class="text-sm">Đang cập nhật báo cáo…</p>
        <div class="grid gap-4 xl:grid-cols-2">
            <x-staff.activity-chart title="Đơn theo ngày tạo" :days="$report['timeline']" first="pos" second="online" first-label="Tại quầy" second-label="Trực tuyến" />
            <x-staff.activity-chart title="Nhận và trả phòng theo ngày" :days="$report['timeline']" first="arrivals" second="departures" first-label="Nhận phòng" second-label="Trả phòng" />
        </div>
        <div class="grid gap-4 xl:grid-cols-2">
            @foreach ([
                'Kết quả bán hàng' => ['Đơn POS' => $report['pos_orders'], 'Đơn POS hoàn thành' => $report['pos_completed'], 'Đơn trực tuyến' => $report['online_orders'], 'Đơn đã hủy' => $report['orders_cancelled']],
                'Lưu trú & biên bản' => ['Đã nhận phòng' => $report['checked_in'], 'Đã trả phòng' => $report['checked_out'], 'Biên bản hoàn tất' => $report['handovers_completed'], 'Biên bản tranh chấp' => $report['handovers_disputed']],
            ] as $heading => $metrics)
                <section class="rounded-xl border border-forest-900/10 bg-white">
                    <h2 class="border-b border-forest-900/10 px-4 py-3 font-semibold">{{ $heading }}</h2>
                    <dl class="divide-y divide-forest-900/10 text-sm">
                        @foreach ($metrics as $label => $value)
                            <div class="flex justify-between gap-3 px-4 py-2.5"><dt>{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ $value }}</dd></div>
                        @endforeach
                        @if ($heading === 'Kết quả bán hàng' && $report['pos_sales'])
                            <div class="flex justify-between gap-3 px-4 py-2.5"><dt>Doanh thu POS đã thu</dt><dd class="font-semibold tabular-nums">{{ $report['pos_sales']->format() }}</dd></div>
                        @endif
                    </dl>
                </section>
            @endforeach
        </div>
        <section>
            <h2 class="mb-3 text-sm font-semibold text-forest-900/60 uppercase">Việc còn lại (hiện tại)</h2>
            <ul class="divide-y divide-forest-900/10 rounded-xl border border-forest-900/10 bg-white">
                @foreach (['Chờ nhận phòng' => ['remaining_arrivals', 'staff.check-in'], 'Chờ trả phòng' => ['remaining_departures', 'staff.check-out'], 'Biên bản chờ ký / đang kiểm' => ['handovers_pending', null], 'Bất thường chờ xử lý' => ['incidents_open', null]] as $label => [$metric, $link])
                    <li class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
                        @if ($link)<a class="font-medium underline-offset-4 hover:underline" href="{{ route($link) }}">{{ $label }}</a>
                        @else <span>{{ $label }}</span> @endif
                        <x-staff.badge :tone="$report[$metric] ? 'warn' : 'default'">{{ $report[$metric] }}</x-staff.badge>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</div>
