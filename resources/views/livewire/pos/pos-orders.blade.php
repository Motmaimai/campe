@php
    use App\Enums\Order\OrderStatus;
    $tabs = ['recent' => 'Gần đây', 'open' => 'Đang xử lý', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
    $tone = fn (OrderStatus $s) => match ($s) {
        OrderStatus::AwaitingPayment => 'bg-ember-500/12 text-ember-600',
        OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Preparing => 'bg-forest-50 text-forest-800',
        OrderStatus::Ready => 'bg-forest-800 text-white',
        OrderStatus::Completed => 'bg-ivory-100 text-forest-900/70',
        default => 'bg-red-50 text-red-700',
    };
@endphp
<div x-data="posPrint" wire:poll.15s.visible class="flex h-[calc(100dvh-3.5rem)] flex-col">

    <div class="flex min-h-0 flex-1">
        {{-- ============ LIST ============ --}}
        <section class="flex min-w-0 flex-1 flex-col border-r border-forest-900/8">
            <div class="space-y-3 border-b border-forest-900/8 bg-white px-4 pt-3 pb-3 lg:px-5">
                <nav class="flex gap-1 overflow-x-auto [scrollbar-width:none]">
                    @foreach ($tabs as $key => $label)
                        <button type="button" wire:click="$set('tab', '{{ $key }}')" @class([
                            'shrink-0 rounded-md px-3.5 py-2 text-sm font-medium transition',
                            'bg-forest-800 text-white' => $tab === $key,
                            'text-forest-900/70 hover:bg-ivory-100' => $tab !== $key,
                        ])>{{ $label }}</button>
                    @endforeach
                </nav>
                <div class="grid gap-2 sm:grid-cols-[1fr_auto_auto_auto]">
                    <input wire:model.live.debounce.300ms="search" type="search" placeholder="Tìm mã đơn / SĐT"
                           class="h-10 px-3 rounded-md border-0 bg-ivory-100 text-[15px] focus:bg-white focus:ring-2 focus:ring-forest-700/30">
                    <input wire:model.live="date" type="date" aria-label="Ngày" class="h-10 px-3 rounded-md border-0 bg-ivory-100 text-sm focus:ring-2 focus:ring-forest-700/30">
                    <x-ui.select variant="compact" wire:model.live="staff" :value="$staff" label="Nhân viên" icon="heroicon-o-user" button-class="sm:w-48" align="right"
                        :searchable="count($staffOptions) > 8" :options="[['value' => '', 'label' => 'Mọi nhân viên'], ...collect($staffOptions)->map(fn ($name, $id) => ['value' => $id, 'label' => $name])->values()->all()]" />
                    <x-ui.select variant="compact" wire:model.live="channel" :value="$channel" label="Kênh" icon="heroicon-o-funnel" button-class="sm:w-48" align="right"
                        :options="[['value' => '', 'label' => 'Mọi kênh'], ['value' => 'pos', 'label' => 'Tại quầy'], ['value' => 'online', 'label' => 'Trực tuyến'], ['value' => 'qr', 'label' => 'Quét mã tại bàn/phòng']]" />
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto" wire:loading.class="opacity-60">
                <ul class="divide-y divide-forest-900/6">
                    @forelse ($orders as $order)
                        <li wire:key="o-{{ $order->id }}">
                            <button type="button" wire:click="select('{{ $order->code }}')" @class([
                                'flex w-full items-center gap-4 px-4 py-3 text-left transition lg:px-5',
                                'bg-forest-50/70' => $selected === $order->code,
                                'hover:bg-ivory-50' => $selected !== $order->code,
                            ])>
                                <div class="min-w-0 flex-1">
                                    <p class="flex items-center gap-2 font-semibold">
                                        {{ $order->code }}
                                        @if ($order->isPos())<span class="rounded bg-ivory-100 px-1.5 py-0.5 text-[11px] font-medium text-forest-900/60">POS</span>@endif
                                    </p>
                                    <p class="truncate text-sm text-forest-900/60">
                                        {{ $order->created_at->timezone($branch->timezone)->format('H:i d/m') }} · {{ $order->items_count }} món · {{ $order->type->getLabel() }}{{ $order->delivery_location ? ' ('.$order->delivery_location.')' : '' }} @if ($order->qr_service_location_id) · QR @endif
                                        @if ($order->createdBy) · {{ $order->createdBy->name }} @endif
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="font-semibold tabular-nums">{{ format_money($order->total) }}</p>
                                    <span class="inline-block rounded px-2 py-0.5 text-xs font-medium {{ $tone($order->status) }}">{{ $order->status->getLabel() }}</span>
                                </div>
                            </button>
                        </li>
                    @empty
                        <li class="py-16 text-center text-forest-900/50">Không có đơn nào.</li>
                    @endforelse
                </ul>
                <div class="px-4 py-3 lg:px-5">{{ $orders->links() }}</div>
            </div>
        </section>

        {{-- ============ DETAIL ============ --}}
        @if ($detail)
            <div class="fixed inset-0 z-30 bg-forest-950/40 lg:hidden" wire:click="$set('selected', null)"></div>
        @endif
        <aside @class([
            'fixed inset-y-0 right-0 z-40 w-full max-w-[440px] flex-col bg-white lg:static lg:z-auto lg:flex lg:w-[38%] lg:max-w-[480px]',
            'flex' => $detail, 'hidden' => ! $detail,
        ])>
            @if ($detail)
                <div class="flex h-14 shrink-0 items-center justify-between border-b border-forest-900/8 px-5">
                    <h2 class="font-semibold">Đơn {{ $detail->code }}</h2>
                    <button type="button" wire:click="$set('selected', null)" class="rounded-md p-1.5 hover:bg-ivory-100" aria-label="Đóng"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto p-5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded px-2 py-0.5 text-xs font-medium {{ $tone($detail->status) }}">{{ $detail->status->getLabel() }}</span>
                        <span class="text-sm text-forest-900/60">{{ $detail->qr_service_location_id ? ($detail->type === \App\Enums\Order\OrderType::SiteDelivery ? 'QR phòng' : 'QR bàn') : $detail->channel->getLabel() }} · {{ $detail->type->getLabel() }}{{ $detail->delivery_location ? ' · '.$detail->delivery_location : '' }}</span>
                    </div>
                    <dl class="mt-3 grid grid-cols-2 gap-y-1 text-sm">
                        <dt class="text-forest-900/60">Thời gian</dt><dd class="text-right">{{ $detail->created_at->timezone($branch->timezone)->format('H:i · d/m/Y') }}</dd>
                        <dt class="text-forest-900/60">Nhân viên</dt><dd class="text-right">{{ $detail->createdBy?->name ?? '—' }}</dd>
                        <dt class="text-forest-900/60">Khách</dt><dd class="text-right">{{ $detail->customer_name }}{{ $detail->customer_phone ? ' · '.$detail->customer_phone : '' }}</dd>
                        <dt class="text-forest-900/60">Thanh toán</dt><dd class="text-right">{{ $detail->payment_method->getLabel() }}{{ $detail->reservation ? ' · '.$detail->reservation->code : '' }}</dd>
                    </dl>

                    <ul class="mt-4 divide-y divide-forest-900/6 border-y border-forest-900/6">
                        @foreach ($detail->items as $item)
                            <li class="flex gap-3 py-2.5 text-sm">
                                <span class="w-6 font-semibold tabular-nums">{{ $item->quantity }}×</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium">{{ $item->product_name }}@if ($item->variant_name) <span class="font-normal text-forest-900/60">· {{ $item->variant_name }}</span>@endif</p>
                                    @if ($item->modifiers->isNotEmpty())<p class="text-forest-900/60">{{ $item->modifiers->pluck('option_name')->join(', ') }}</p>@endif
                                    @if ($item->note)<p class="text-ember-600 italic">“{{ $item->note }}”</p>@endif
                                </div>
                                <span class="tabular-nums">{{ format_money($item->line_total) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <button type="button" wire:click="$set('showRecipe', true)" aria-haspopup="dialog"
                        class="group mt-4 flex w-full items-center gap-3 rounded-xl bg-ember-500 px-4 py-3.5 text-left text-white shadow-(--shadow-soft) transition hover:bg-ember-600 focus-visible:ring-4 focus-visible:ring-ember-300 focus-visible:outline-none">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-white/15"><x-heroicon-o-beaker class="size-6" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-base font-bold">Xem công thức pha chế</span>
                            <span class="block text-sm text-white/80">{{ $detail->items->sum('quantity') }} món · định lượng từng nguyên liệu</span>
                        </span>
                        <x-heroicon-m-arrows-pointing-out class="size-5 shrink-0 opacity-80 transition group-hover:scale-110" />
                    </button>
                    @if ($showRecipe)
                        <div class="fixed inset-0 z-50 flex items-end justify-center bg-forest-950/60 backdrop-blur-sm sm:items-center sm:p-6"
                            wire:click.self="$set('showRecipe', false)" x-data @keydown.escape.window="$wire.set('showRecipe', false)">
                            <div class="flex max-h-[94dvh] w-full max-w-3xl flex-col overflow-hidden rounded-t-2xl bg-ivory-50 shadow-(--shadow-lift) sm:rounded-2xl"
                                role="dialog" aria-modal="true" aria-labelledby="recipe-title" x-init="$nextTick(() => $refs.closeRecipe.focus())">
                                <div class="flex items-center justify-between gap-4 bg-forest-900 px-5 py-4 text-ivory-50 sm:px-6">
                                    <div class="flex items-center gap-3">
                                        <span class="flex size-11 items-center justify-center rounded-xl bg-ember-500"><x-heroicon-o-beaker class="size-6" /></span>
                                        <div>
                                            <h3 id="recipe-title" class="text-xl font-bold">Công thức pha chế</h3>
                                            <p class="text-sm text-ivory-100/75">Đơn {{ $detail->code }} · {{ $detail->type->getLabel() }}{{ $detail->delivery_location ? ' · '.$detail->delivery_location : '' }}</p>
                                        </div>
                                    </div>
                                    <button type="button" x-ref="closeRecipe" wire:click="$set('showRecipe', false)" class="flex size-11 items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 focus-visible:ring-2 focus-visible:ring-ember-300 focus-visible:outline-none" aria-label="Đóng công thức"><x-heroicon-o-x-mark class="size-6" /></button>
                                </div>
                                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4 sm:p-6">
                                    @forelse ($recipeDetails as $recipeItem)
                                        <section class="overflow-hidden rounded-xl border border-forest-900/10 bg-white">
                                            <header class="flex items-center gap-3 border-b border-forest-900/8 px-4 py-3 sm:px-5">
                                                <span class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-forest-900 text-lg font-bold tabular-nums text-ivory-50">{{ $recipeItem['item']->quantity }}×</span>
                                                <div class="min-w-0 flex-1">
                                                    <h4 class="text-lg leading-snug font-bold text-forest-950">{{ $recipeItem['item']->product_name }}@if ($recipeItem['item']->variant_name) <span class="font-semibold text-ember-600">· {{ $recipeItem['item']->variant_name }}</span>@endif</h4>
                                                    @if ($recipeItem['item']->modifiers->isNotEmpty())<p class="text-sm text-forest-900/70">{{ $recipeItem['item']->modifiers->pluck('option_name')->join(' · ') }}</p>@endif
                                                </div>
                                                @if ($recipeItem['version'])<span class="shrink-0 rounded-full bg-forest-50 px-2.5 py-1 text-xs font-semibold text-forest-800">Phiên bản {{ $recipeItem['version'] }}</span>@endif
                                            </header>
                                            @if ($recipeItem['item']->note)
                                                <p class="flex items-start gap-2 border-b border-ember-500/20 bg-ember-500/8 px-4 py-2.5 text-base font-semibold text-ember-700 sm:px-5"><x-heroicon-m-chat-bubble-left-ellipsis class="mt-0.5 size-5 shrink-0" /> “{{ $recipeItem['item']->note }}”</p>
                                            @endif
                                            @if ($recipeItem['version'])
                                                <table class="w-full text-base">
                                                    <thead class="bg-forest-50/60 text-left text-xs font-semibold tracking-wide text-forest-900/55 uppercase">
                                                        <tr><th class="px-4 py-2 sm:px-5">Nguyên liệu</th><th class="px-3 py-2 text-right">Mỗi món</th><th class="px-4 py-2 text-right sm:px-5">Tổng cần dùng</th></tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-forest-900/6">
                                                        @foreach ($recipeItem['lines'] as $line)
                                                            <tr>
                                                                <td class="px-4 py-3 font-semibold text-forest-950 sm:px-5">{{ $line['name'] }}@if ($line['option']) <span class="text-sm font-normal text-forest-900/60">· {{ $line['option'] }}</span>@endif</td>
                                                                <td class="px-3 py-3 text-right tabular-nums text-forest-900/70">{{ $line['net'] }} {{ $line['unit'] }}</td>
                                                                <td class="px-4 py-3 text-right text-lg font-bold tabular-nums text-forest-950 sm:px-5">{{ $line['total'] }} <span class="text-sm font-semibold text-forest-900/60">{{ $line['unit'] }}</span></td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                                @if (filled($recipeItem['notes']))
                                                    <div class="border-t border-forest-900/8 bg-ivory-100/60 px-4 py-3 sm:px-5">
                                                        <p class="text-xs font-semibold tracking-wide text-forest-900/55 uppercase">Cách pha</p>
                                                        <p class="mt-1 text-base leading-relaxed whitespace-pre-wrap text-forest-950">{{ $recipeItem['notes'] }}</p>
                                                    </div>
                                                @endif
                                            @else
                                                <p class="flex items-center gap-2 px-4 py-4 text-base text-forest-900/60 sm:px-5"><x-heroicon-o-exclamation-triangle class="size-5 text-ember-500" /> Đơn này chưa lưu công thức cho món này.</p>
                                            @endif
                                        </section>
                                    @empty
                                        <p class="py-10 text-center text-forest-900/60">Đơn này chưa có món nào.</p>
                                    @endforelse
                                </div>
                                <div class="flex gap-3 border-t border-forest-900/8 bg-white px-4 py-3 sm:px-6">
                                    <button type="button" wire:click="$set('showRecipe', false)" class="btn btn-primary h-12 flex-1 text-base">Đã xem, đóng lại</button>
                                </div>
                            </div>
                        </div>
                    @endif
                    <dl class="mt-3 space-y-1 text-sm">
                        <div class="flex justify-between"><dt class="text-forest-900/60">Tạm tính</dt><dd class="tabular-nums">{{ format_money($detail->subtotal) }}</dd></div>
                        @if ((float) $detail->discount_total > 0)
                            <div class="flex justify-between"><dt class="text-forest-900/60">Giảm giá</dt><dd class="tabular-nums">−{{ format_money($detail->discount_total) }}</dd></div>
                        @endif
                        <div class="flex justify-between text-base font-semibold"><dt>Tổng cộng</dt><dd class="tabular-nums">{{ format_money($detail->total) }}</dd></div>
                    </dl>

                    @if ($detail->payments->isNotEmpty())
                        <h3 class="mt-5 mb-2 text-sm font-semibold">Giao dịch</h3>
                        <ul class="space-y-1 text-sm">
                            @foreach ($detail->payments as $p)
                                <li class="flex justify-between gap-2">
                                    <span>{{ $p->method->getLabel() }} · {{ $p->status->getLabel() }}@if ($p->recordedBy) <span class="text-forest-900/50">({{ $p->recordedBy->name }})</span>@endif
                                        @if ($p->proof_path) · <a href="{{ route('staff.payments.proof', $p->reference) }}" target="_blank" rel="noopener" class="text-forest-700 underline">ảnh GD</a>@endif
                                        @if ($p->customer_proof_path) · <a href="{{ route('staff.payments.proof', ['reference' => $p->reference, 'source' => 'customer']) }}" target="_blank" rel="noopener" class="text-forest-700 underline">Biên lai khách gửi</a>@endif
                                        @if ($p->method === \App\Enums\Payment\PaymentMethod::VietQr && auth()->user()->hasPermission(\App\Enums\User\Permission::SepayTransactionsView))
                                            · <a href="{{ route('staff.sepay', ['q' => $p->reference]) }}" class="text-forest-700 underline">Tra SePay</a>
                                        @endif
                                    </span>
                                    <span class="tabular-nums">{{ format_money($p->amount) }}</span>
                                </li>
                                @if ($p->tendered_amount !== null)
                                    <li class="flex justify-between text-forest-900/60"><span>Khách đưa / thối</span><span class="tabular-nums">{{ format_money($p->tendered_amount) }} / {{ \App\Support\Money::of((string) $p->tendered_amount)->minus(\App\Support\Money::of((string) $p->amount))->format() }}</span></li>
                                @endif
                            @endforeach
                        </ul>
                    @endif

                    @if ($detail->cancellation_reason)
                        <p class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">Lý do hủy: {{ $detail->cancellation_reason }}</p>
                    @endif
                    @if ($flash)<p class="mt-4 rounded-md bg-forest-50 px-3 py-2 text-sm text-forest-800" role="status">{{ $flash }}</p>@endif
                    @if ($failure)<p class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $failure }}</p>@endif
                </div>

                <div class="shrink-0 space-y-2 border-t border-forest-900/8 p-4">
                    @if ($pendingQrCash)
                        <button type="button" wire:click="confirmQrCash" wire:confirm="Xác nhận đã nhận đủ tiền mặt?" wire:loading.attr="disabled" class="btn btn-primary w-full">
                            Đã thu {{ format_money($pendingQrCash->amount) }} tiền mặt
                        </button>
                    @endif
                    @if ($pendingTransfer && $canConfirmTransfer)
                        <form wire:submit="confirmTransfer" class="space-y-2 rounded-md bg-ivory-50 p-3 ring-1 ring-forest-900/8">
                            <p class="text-sm font-semibold">Khách đã chuyển {{ format_money($pendingTransfer->amount) }}?</p>
                            @if ($proofOptional)
                                <p class="text-sm">Khách đã gửi biên lai. <a href="{{ route('staff.payments.proof', ['reference' => $pendingTransfer->reference, 'source' => 'customer']) }}" target="_blank" rel="noopener" class="underline">Mở biên lai để đối soát</a>.</p>
                            @else
                            <label class="flex cursor-pointer items-center gap-3 rounded-md border border-dashed border-forest-900/25 bg-white px-3 py-2.5 text-sm hover:border-forest-700/50">
                                <x-heroicon-o-camera class="h-5 w-5 shrink-0 text-forest-900/50" />
                                <span class="min-w-0 flex-1"><span class="font-medium">Ảnh chụp giao dịch</span>@unless ($proofOptional)<span class="text-ember-600"> *</span>@endunless
                                    <span class="block text-xs text-forest-900/55">Màn hình app ngân hàng của khách hoặc biên lai. JPG/PNG, ≤ 8 MB.</span></span>
                                <input type="file" accept="image/*" capture="environment" wire:model="proof" class="sr-only">
                            </label>
                            <div wire:loading wire:target="proof" class="text-xs text-forest-900/55">Đang tải ảnh…</div>
                            @if ($proof && method_exists($proof, 'temporaryUrl'))<img src="{{ $proof->temporaryUrl() }}" alt="Ảnh giao dịch đã chọn" class="max-h-36 rounded-md ring-1 ring-forest-900/10">@endif
                            @endif
                            @error('proof')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                            <button class="h-11 w-full rounded-md bg-forest-800 text-sm font-semibold text-white disabled:opacity-50" wire:loading.attr="disabled" wire:target="confirmTransfer,proof">Xác nhận đã nhận chuyển khoản</button>
                        </form>
                    @endif
                    @if ($detail->status !== OrderStatus::AwaitingPayment && ($next = $detail->status->nextFulfilmentStep()))
                        <button type="button" wire:click="advance" wire:loading.attr="disabled" class="h-11 w-full rounded-md bg-forest-800 text-sm font-semibold text-white disabled:opacity-50">
                            Chuyển sang: {{ $next->getLabel() }}
                        </button>
                    @endif
                    <button type="button" @click="display('{{ $detail->code }}')" class="flex h-10 w-full items-center justify-center gap-1.5 rounded-md text-sm font-medium ring-1 ring-forest-900/15 hover:bg-ivory-100">
                        <x-heroicon-o-tv class="h-4.5 w-4.5" /> Hiển thị cho khách
                    </button>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" @click="print('{{ $detail->code }}', 'receipt')" class="flex h-10 items-center justify-center gap-1.5 rounded-md bg-ivory-100 text-sm font-medium hover:bg-ivory-200"><x-heroicon-o-printer class="h-4.5 w-4.5" /> In lại hóa đơn</button>
                        <button type="button" @click="print('{{ $detail->code }}', 'kitchen')" class="flex h-10 items-center justify-center gap-1.5 rounded-md bg-ivory-100 text-sm font-medium hover:bg-ivory-200"><x-heroicon-o-clipboard-document-list class="h-4.5 w-4.5" /> Phiếu pha chế</button>
                    </div>
                    @if ($canCancel && (! $isPaid || $canCancelPaid))
                        <details class="group">
                            <summary class="cursor-pointer list-none py-1 text-center text-sm font-medium text-red-700">Hủy đơn{{ $isPaid ? ' & hoàn tiền' : '' }}</summary>
                            @if ($cancelAsksPrepared)
                                <fieldset class="mt-2 grid gap-1 rounded-md bg-red-50 px-3 py-2 text-sm text-forest-900">
                                    <legend class="sr-only">Đồ đã pha chưa?</legend>
                                    <p class="font-semibold">Đồ đã pha chưa?</p>
                                    <label class="flex items-center gap-2"><input type="radio" wire:model="cancelPrepared" value="yes"> Đã pha, phải đổ bỏ (ghi hao hụt)</label>
                                    <label class="flex items-center gap-2"><input type="radio" wire:model="cancelPrepared" value="no"> Chưa dùng nguyên liệu (hoàn lại kho)</label>
                                </fieldset>
                            @endif
                            <div class="mt-2 flex gap-2">
                                <input wire:model="cancelReason" maxlength="255" placeholder="Lý do hủy (bắt buộc)" class="h-10 px-3 min-w-0 flex-1 rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/15 focus:ring-2 focus:ring-red-600/40">
                                <button type="button" wire:click="cancel" wire:confirm="Xác nhận hủy đơn này?" wire:loading.attr="disabled" class="h-10 rounded-md bg-red-700 px-4 text-sm font-semibold text-white disabled:opacity-50">Hủy đơn</button>
                            </div>
                            @error('cancelReason')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                        </details>
                    @elseif ($canCancel && $isPaid)
                        <p class="text-center text-xs text-forest-900/50">Đơn đã thu tiền — cần Quản lý chi nhánh hủy và hoàn tiền.</p>
                    @endif
                </div>
            @else
                <div class="m-auto p-8 text-center text-sm text-forest-900/50">Chọn một đơn để xem chi tiết.</div>
            @endif
        </aside>
    </div>
</div>
