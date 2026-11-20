@php
    use App\Enums\Handover\HandoverStatus;
    use App\Enums\Handover\SignerRole;
    ['handovers' => $handovers, 'incidents' => $incidents, 'verified' => $verified, 'tz' => $tz, 'canOpen' => $canOpen] = $getState();
    $tone = fn (HandoverStatus $s) => match ($s) {
        HandoverStatus::Completed => 'background:#e3efe6;color:#1f5d3a',
        HandoverStatus::Disputed => 'background:#fde8e8;color:#a61b1b',
        HandoverStatus::AwaitingSignatures => 'background:#fbeadb;color:#a65f2c',
        default => 'background:rgb(0 0 0 / .06);color:inherit',
    };
@endphp
<div class="campe-handovers" style="display:grid;gap:1.25rem">
    @forelse ($handovers as $h)
        @php $checkout = $h->type->value === 'check_out'; @endphp
        <div style="border:1px solid rgb(0 0 0 / .08);border-radius:.5rem;overflow:hidden">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.75rem;justify-content:space-between;padding:.75rem 1rem;background:rgb(0 0 0 / .025)">
                <div>
                    <strong>{{ $h->type->getLabel() }}</strong>
                    <span style="margin-left:.4rem;padding:.1rem .5rem;border-radius:.375rem;font-size:.75rem;font-weight:600;{{ $tone($h->status) }}">{{ $h->status->getLabel() }}</span>
                    <span class="campe-muted" style="font-size:.8rem;margin-left:.4rem">phiên bản {{ $h->version }} · lập bởi {{ $h->createdBy?->name ?? '—' }}@if ($h->completed_at) · hoàn tất {{ $h->completed_at->setTimezone($tz)->format('H:i d/m/Y') }}@endif</span>
                </div>
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;font-size:.85rem">
                    @if (array_key_exists($h->id, $verified))
                        <span style="font-weight:600;color:{{ $verified[$h->id] ? '#1f5d3a' : '#a61b1b' }}">{{ $verified[$h->id] ? '✓ Nội dung khớp mã băm' : '✗ Nội dung KHÔNG khớp' }}</span>
                    @endif
                    @if ($canOpen && $h->pdf_path)<a href="{{ route('staff.handovers.pdf', $h) }}" style="font-weight:600;color:#2f5d46;text-decoration:underline">Tải PDF</a>@endif
                    @if ($canOpen)<a href="{{ route('staff.handovers.show', $h) }}" target="_blank" style="font-weight:600;color:#2f5d46;text-decoration:underline">Mở ở Cổng vận hành</a>@endif
                </div>
            </div>

            <div style="overflow-x:auto">
                <table style="width:100%;font-size:.85rem;border-collapse:collapse">
                    <thead>
                        <tr style="text-align:left" class="campe-muted">
                            <th style="padding:.5rem 1rem;font-weight:500">Chỗ</th>
                            <th style="padding:.5rem;font-weight:500">Tài sản</th>
                            <th style="padding:.5rem;font-weight:500">{{ $checkout ? 'Khi nhận' : 'SL chuẩn' }}</th>
                            <th style="padding:.5rem;font-weight:500">{{ $checkout ? 'Khi trả' : 'Thực tế' }}</th>
                            <th style="padding:.5rem 1rem;font-weight:500">Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($h->items as $item)
                            @php $diff = $checkout && $item->differs(); @endphp
                            <tr style="border-top:1px solid rgb(0 0 0 / .06);{{ $diff ? 'background:#fde8e8' : '' }}">
                                <td style="padding:.45rem 1rem">{{ $item->unit_name ?? '—' }}</td>
                                <td style="padding:.45rem .5rem">{{ $item->name }}@if ($item->is_required)<span class="campe-muted" style="font-size:.7rem"> · bắt buộc</span>@endif</td>
                                <td style="padding:.45rem .5rem;white-space:nowrap">{{ $item->expected_quantity }} {{ $item->unit }}@if ($checkout) · {{ $item->expected_condition?->getLabel() }}@endif</td>
                                <td style="padding:.45rem .5rem;white-space:nowrap;{{ $diff ? 'font-weight:600;color:#a61b1b' : '' }}">{{ $item->actual_quantity ?? '—' }} {{ $item->unit }} · {{ $item->condition?->getLabel() ?? 'Chưa kiểm' }}</td>
                                <td style="padding:.45rem 1rem">{{ $item->notes }}@if ($item->photo_paths) <span class="campe-muted">({{ count($item->photo_paths) }} ảnh)</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(14rem,1fr));gap:.75rem;padding:.75rem 1rem;border-top:1px solid rgb(0 0 0 / .06);font-size:.85rem">
                @foreach ([SignerRole::Customer, SignerRole::Staff] as $role)
                    @php $sig = $h->signatureFor($role); @endphp
                    <div>
                        <div class="campe-muted" style="font-size:.75rem;text-transform:uppercase">Chữ ký {{ mb_strtolower($role->getLabel()) }}</div>
                        @if ($sig)
                            <strong>{{ $sig->signer_name }}</strong> · {{ $sig->signed_at->setTimezone($tz)->format('H:i d/m/Y') }}<br>
                            <span class="campe-muted">{{ $sig->method->getLabel() }}</span>
                        @elseif ($role === SignerRole::Customer && $h->customer_refused)
                            <span style="color:#a65f2c;font-weight:600">Khách không đồng ý, không ký</span>
                        @elseif ($role === SignerRole::Customer && $h->customer_absent)
                            <span style="color:#a65f2c;font-weight:600">Khách vắng mặt</span>
                        @else
                            <span class="campe-muted">Chưa ký</span>
                        @endif
                    </div>
                @endforeach
                @if ($h->customer_comment)
                    <div><div class="campe-muted" style="font-size:.75rem;text-transform:uppercase">Ý kiến của khách</div>{{ $h->customer_comment }}</div>
                @endif
            </div>
        </div>
    @empty
        <p class="campe-muted">Chưa có biên bản bàn giao cho đặt chỗ này. Nhân viên lập biên bản ở Cổng vận hành → Nhận phòng.</p>
    @endforelse

    @if ($incidents->isNotEmpty())
        <div>
            <strong>Bất thường & sự cố</strong>
            <table style="width:100%;font-size:.85rem;border-collapse:collapse;margin-top:.5rem">
                <tbody>
                    @foreach ($incidents as $i)
                        <tr style="border-top:1px solid rgb(0 0 0 / .06)">
                            <td style="padding:.45rem .5rem">{{ $i->item_name }}<br><span class="campe-muted">{{ $i->kind->getLabel() }}{{ $i->after_checkout ? ' · sau trả phòng' : '' }}</span></td>
                            <td style="padding:.45rem .5rem;white-space:nowrap">@if ($i->before_quantity !== null || $i->before_condition){{ $i->before_quantity }} · {{ $i->before_condition?->getLabel() }} → {{ $i->after_quantity }} · {{ $i->after_condition?->getLabel() }}@endif</td>
                            <td style="padding:.45rem .5rem">{{ $i->status->getLabel() }}@if ($i->charge_amount) · {{ format_money($i->charge_amount) }}@endif</td>
                            <td style="padding:.45rem .5rem" class="campe-muted">{{ $i->resolution_note ?? $i->customer_comment ?? $i->staff_note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="campe-muted" style="font-size:.8rem;margin-top:.4rem">Ghi phí hoặc đóng bất thường: mở đặt chỗ ở Cổng vận hành (cần quyền xử lý biên bản).</p>
        </div>
    @endif
</div>
