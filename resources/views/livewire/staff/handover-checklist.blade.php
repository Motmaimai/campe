@php
    use App\Enums\Handover\HandoverStatus;
    use App\Enums\Handover\ItemCondition;
    use App\Enums\Handover\SignerRole;
    $checkout = $handover->type->value === 'check_out';
    $draft = $handover->status === HandoverStatus::Draft;
    $awaiting = $handover->status === HandoverStatus::AwaitingSignatures;
    $customerSig = $handover->signatureFor(SignerRole::Customer);
    $customerAnswered = $customerSig || ($checkout && ($handover->customer_refused || $handover->customer_absent));
    $total = $handover->items->count();
    $chip = fn (ItemCondition $c) => match ($c) {
        ItemCondition::Good => 'peer-checked:bg-forest-700 peer-checked:text-white',
        ItemCondition::Used, ItemCondition::NotApplicable => 'peer-checked:bg-forest-900/70 peer-checked:text-white',
        default => 'peer-checked:bg-red-700 peer-checked:text-white',
    };
@endphp
<div>
    <x-staff.page-header :title="$handover->type->getLabel()" :subtitle="$r->guest_name.' · '.$r->code.' · '.$r->accommodationType->name">
        <x-slot:actions>
            <a href="{{ route('staff.reservations.show', $r) }}" class="btn btn-secondary btn-sm">← Đặt chỗ</a>
            @if ($handover->pdf_path)<a href="{{ route('staff.handovers.pdf', $handover) }}" class="btn btn-secondary btn-sm">Tải PDF</a>@endif
        </x-slot:actions>
    </x-staff.page-header>

    <div class="grid gap-6 px-4 pb-16 lg:grid-cols-[1fr_24rem] lg:px-6">
        <div class="min-w-0 space-y-4">
            @if ($flash)<p class="rounded-md bg-forest-50 px-4 py-2.5 text-sm text-forest-800" role="status">{{ $flash }}</p>@endif
            @if ($failure)<p class="rounded-md bg-red-50 px-4 py-2.5 text-sm text-red-800" role="alert">{{ $failure }}</p>@endif
            @if ($handover->customer_comment)
                <p class="rounded-md bg-ember-500/10 px-4 py-2.5 text-sm text-ember-600"><b>Ý kiến của khách:</b> {{ $handover->customer_comment }}</p>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-forest-900/70"><b>{{ $checked }}/{{ $total }}</b> mục đã kiểm tra @if ($requiredLeft) · <span class="text-ember-600">{{ $requiredLeft }} mục bắt buộc còn lại</span>@endif</p>
                @if ($draft && $canOperate && $checked < $total)
                    <button type="button" wire:click="markRestGood" wire:confirm="Đánh dấu các mục chưa kiểm là đủ số lượng, tình trạng tốt? Bạn vẫn chỉnh được từng mục." class="text-sm font-medium text-forest-700 hover:underline">Đánh dấu còn lại: đủ & tốt</button>
                @endif
            </div>

            @foreach ($groups as $unitName => $items)
                <section class="overflow-hidden rounded-lg bg-white ring-1 ring-forest-900/6" aria-label="{{ $unitName }}">
                    <h2 class="border-b border-forest-900/6 bg-ivory-50 px-4 py-2.5 text-sm font-semibold">{{ $unitName }}</h2>
                    <ul class="divide-y divide-forest-900/6">
                        @foreach ($items as $item)
                            @php $diff = $checkout && $item->differs(); @endphp
                            <li wire:key="item-{{ $item->id }}" @class(['px-4 py-3.5', 'bg-red-50/60' => $diff])>
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="font-medium">{{ $item->name }} @if ($item->is_required)<span class="text-xs font-normal text-ember-600">bắt buộc</span>@endif</p>
                                        <p class="text-sm text-forest-900/55">
                                            {{ $item->category ? $item->category.' · ' : '' }}
                                            @if ($checkout)
                                                Khi nhận: <b>{{ $item->expected_quantity }} {{ $item->unit }}</b> · {{ $item->expected_condition?->getLabel() ?? '—' }}
                                            @else
                                                Tiêu chuẩn: {{ $item->expected_quantity }} {{ $item->unit }}
                                            @endif
                                        </p>
                                    </div>
                                    @if ($diff)<x-staff.badge tone="danger">Khác khi nhận</x-staff.badge>@elseif ($item->isChecked())<x-staff.badge tone="success">Đã kiểm</x-staff.badge>@endif
                                </div>

                                @if ($draft && $canOperate)
                                    <div class="mt-3 flex flex-wrap items-center gap-2">
                                        <div class="flex items-center rounded-md bg-ivory-100" aria-label="Số lượng thực tế">
                                            <button type="button" wire:click="setQuantity({{ $item->id }}, {{ max(0, ($item->actual_quantity ?? $item->expected_quantity) - 1) }})" class="flex h-11 w-11 items-center justify-center" aria-label="Giảm"><x-heroicon-m-minus class="h-4 w-4" /></button>
                                            <span class="w-9 text-center font-semibold tabular-nums">{{ $item->actual_quantity ?? '–' }}</span>
                                            <button type="button" wire:click="setQuantity({{ $item->id }}, {{ ($item->actual_quantity ?? $item->expected_quantity - 1) + 1 }})" class="flex h-11 w-11 items-center justify-center" aria-label="Tăng"><x-heroicon-m-plus class="h-4 w-4" /></button>
                                        </div>
                                        <div class="flex flex-wrap gap-1.5" role="radiogroup" aria-label="Tình trạng {{ $item->name }}">
                                            @foreach ($conditions as $c)
                                                <label class="cursor-pointer">
                                                    <input type="radio" class="peer sr-only" name="c-{{ $item->id }}" @checked($item->condition === $c) wire:click="setCondition({{ $item->id }}, '{{ $c->value }}')">
                                                    <span class="{{ $chip($c) }} inline-flex h-11 items-center rounded-md bg-ivory-100 px-3 text-sm peer-focus-visible:ring-2 peer-focus-visible:ring-forest-700">{{ $c->getLabel() }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <input wire:model="notes.{{ $item->id }}" wire:blur="saveNote({{ $item->id }})" maxlength="255" placeholder="Ghi chú"
                                               class="h-10 min-w-0 flex-1 rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                                        <label class="btn btn-secondary btn-sm cursor-pointer" wire:click="$set('uploadItem', {{ $item->id }})">
                                            <x-heroicon-o-camera class="h-4 w-4" /> Ảnh
                                            <input type="file" accept="image/*" capture="environment" class="sr-only" wire:model="upload">
                                        </label>
                                    </div>
                                @else
                                    <p class="mt-2 text-sm">Thực tế: <b>{{ $item->actual_quantity ?? '—' }} {{ $item->unit }}</b> · {{ $item->condition?->getLabel() ?? 'Chưa kiểm' }}@if ($item->notes) · {{ $item->notes }}@endif</p>
                                @endif

                                @if ($item->photo_paths)
                                    <div class="mt-2 flex gap-2">
                                        @foreach ($item->photo_paths as $idx => $path)
                                            <a href="{{ route('staff.handovers.photo', [$handover, $item->id, $idx]) }}" target="_blank"><img src="{{ route('staff.handovers.photo', [$handover, $item->id, $idx]) }}" alt="Ảnh {{ $item->name }}" loading="lazy" class="h-16 w-16 rounded-md object-cover ring-1 ring-forest-900/10"></a>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <div wire:loading.flex wire:target="upload" class="items-center gap-2 text-sm text-forest-900/60">Đang tải ảnh…</div>
            @error('upload')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        {{-- Side: document state and signatures --}}
        <aside class="space-y-4 lg:sticky lg:top-4 lg:self-start">
            <section class="rounded-lg bg-white p-5 ring-1 ring-forest-900/6">
                <div class="flex items-center justify-between"><h2 class="font-semibold">Biên bản</h2><x-staff.badge :tone="$draft ? 'neutral' : ($awaiting ? 'warn' : ($handover->status === HandoverStatus::Completed ? 'success' : 'danger'))">{{ $handover->status->getLabel() }}</x-staff.badge></div>
                <dl class="mt-3 space-y-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-forest-900/60">Phiên bản</dt><dd>{{ $handover->version }}</dd></div>
                    <div class="flex justify-between"><dt class="text-forest-900/60">Lập bởi</dt><dd>{{ $handover->createdBy?->name }}</dd></div>
                    @if ($verified !== null)
                        <div class="flex justify-between"><dt class="text-forest-900/60">Toàn vẹn nội dung</dt><dd @class(['font-medium', 'text-forest-700' => $verified, 'text-red-700' => ! $verified])>{{ $verified ? 'Khớp mã băm' : 'KHÔNG khớp' }}</dd></div>
                    @endif
                </dl>

                @if ($draft && $canOperate)
                    <button type="button" wire:click="lock" wire:loading.attr="disabled" class="btn btn-primary mt-4 w-full justify-center" @disabled($requiredLeft > 0)>Khóa & mời khách ký</button>
                @elseif ($awaiting && ! $customerAnswered && $canOperate)
                    <div class="mt-4 grid gap-2">
                        <a href="{{ route('staff.handovers.customer', $handover) }}" class="btn btn-primary justify-center">Khách ký trên máy này</a>
                        <button type="button" wire:click="issueLink" class="btn btn-secondary justify-center">Mã QR ký trên điện thoại khách</button>
                        @if ($qr)
                            <div class="mx-auto mt-2 w-48">{!! $qr !!}</div>
                            <p class="text-center text-xs text-forest-900/55">Hiệu lực {{ config('campe.handover.signing_link_minutes') }} phút, dùng một lần.</p>
                        @endif
                        @if ($handover->signatures->isEmpty())
                            <button type="button" wire:click="reopen" wire:confirm="Mở lại để sửa? Mã QR đã cấp sẽ hết hiệu lực." class="text-sm font-medium text-forest-700 hover:underline">Mở lại để sửa</button>
                        @endif
                    </div>
                @endif
            </section>

            @if ($awaiting && ! $customerAnswered && $canOperate && $checkout)
                <section class="space-y-3 rounded-lg bg-white p-5 ring-1 ring-forest-900/6">
                    <h2 class="font-semibold">Ngoại lệ</h2>
                    <div>
                        <textarea wire:model="refusal" rows="2" maxlength="2000" placeholder="Khách không đồng ý: ghi lại ý kiến của khách" class="w-full rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10"></textarea>
                        <button type="button" wire:click="recordRefusal" class="btn btn-secondary btn-sm mt-2">Ghi nhận khách từ chối ký</button>
                    </div>
                    @if ($canResolve)
                        <div>
                            <input wire:model="absentNote" maxlength="500" placeholder="Khách rời đi trước kiểm tra: lý do" class="h-10 w-full rounded-md border-0 bg-ivory-50 text-sm ring-1 ring-forest-900/10">
                            <button type="button" wire:click="markAbsent" class="btn btn-secondary btn-sm mt-2">Ghi nhận khách vắng mặt</button>
                        </div>
                    @endif
                    <p class="text-xs text-forest-900/55">Không ký thay khách. Ý kiến của khách được đưa vào biên bản và bất thường chuyển sang “Khách không đồng ý”.</p>
                </section>
            @endif

            @if ($handover->incidents->isNotEmpty())
                <section class="rounded-lg bg-white p-5 ring-1 ring-forest-900/6">
                    <h2 class="font-semibold">So sánh với lúc nhận phòng</h2>
                    <ul class="mt-2 space-y-2 text-sm">
                        @foreach ($handover->incidents as $i)
                            <li class="flex justify-between gap-2"><span>{{ $i->item_name }}</span><span class="text-right text-red-700">{{ $i->kind->getLabel() }}<br><span class="text-forest-900/55">{{ $i->before_quantity }}→{{ $i->after_quantity }}</span></span></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="rounded-lg bg-white p-5 ring-1 ring-forest-900/6">
                <h2 class="font-semibold">Chữ ký</h2>
                <ul class="mt-2 space-y-1 text-sm">
                    @foreach ([SignerRole::Customer, SignerRole::Staff] as $role)
                        @php $sig = $handover->signatureFor($role); @endphp
                        <li class="flex justify-between gap-2"><span class="text-forest-900/60">{{ $role->getLabel() }}</span>
                            <span class="text-right">@if ($sig){{ $sig->signer_name }} · {{ $sig->signed_at->timezone($r->branch->timezone)->format('H:i d/m') }}@elseif ($role === SignerRole::Customer && $handover->customer_refused)<span class="text-ember-600">Từ chối ký</span>@elseif ($role === SignerRole::Customer && $handover->customer_absent)<span class="text-ember-600">Vắng mặt</span>@else<span class="text-forest-900/45">Chưa ký</span>@endif</span></li>
                    @endforeach
                </ul>
                @if ($awaiting && $customerAnswered && ! $handover->signatureFor(SignerRole::Staff) && $canOperate)
                    <x-staff.signature-pad action="signStaff" class="mt-4" label="Nhân viên ký: {{ auth()->user()->name }}" button="Ký & hoàn tất" />
                @endif
            </section>
        </aside>
    </div>
</div>
