{{-- Cart column: lines, order type, payment, totals — or the result of the last sale. --}}
<div class="flex h-14 shrink-0 items-center justify-between border-b border-forest-900/8 px-4">
    <h2 class="text-base font-semibold">Đơn hiện tại <span x-show="count" class="font-normal text-forest-900/50">· <span x-text="count"></span> món</span></h2>
    <div class="flex items-center gap-1">
        <button type="button" x-show="lines.length && !result" @click="clearCart()" class="rounded-md px-2.5 py-1.5 text-sm text-forest-900/60 hover:bg-ivory-100">Xóa hết</button>
        <button type="button" @click="cartOpen = false" class="rounded-md p-1.5 hover:bg-ivory-100 lg:hidden" aria-label="Đóng giỏ hàng"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
    </div>
</div>

{{-- ---------- Result of the last sale ---------- --}}
<template x-if="result">
    <div class="flex min-h-0 flex-1 flex-col overflow-y-auto p-5">
        <template x-if="result.paid">
            <div class="flex flex-col items-center text-center">
                <span class="flex h-12 w-12 items-center justify-center rounded-full bg-forest-50 text-forest-700"><x-heroicon-o-check class="h-6 w-6" /></span>
                <p class="mt-3 text-lg font-semibold">Đã tạo đơn <span x-text="result.code"></span></p>
                <p class="text-sm text-forest-900/60"><span x-text="result.method"></span> · <span x-text="result.status_label"></span></p>
                <dl class="mt-5 w-full divide-y divide-forest-900/6 text-sm">
                    <div class="flex justify-between py-2"><dt class="text-forest-900/60">Tổng tiền</dt><dd class="font-semibold tabular-nums" x-text="result.total"></dd></div>
                    <template x-if="result.tendered">
                        <div class="flex justify-between py-2"><dt class="text-forest-900/60">Khách đưa</dt><dd class="tabular-nums" x-text="result.tendered"></dd></div>
                    </template>
                    <template x-if="result.change">
                        <div class="flex justify-between py-2"><dt class="text-forest-900/60">Tiền thối lại</dt><dd class="text-lg font-semibold tabular-nums text-forest-800" x-text="result.change"></dd></div>
                    </template>
                </dl>
            </div>
        </template>

        <template x-if="!result.paid && result.qr && result.status === 'awaiting_payment'">
            <div class="flex flex-col items-center text-center">
                <p class="text-base font-semibold">Quét mã để thanh toán <span x-text="result.total"></span></p>
                <p class="text-sm text-forest-900/60">Đơn <span x-text="result.code"></span> · chưa thanh toán</p>
                <div class="mt-4 w-56 rounded-lg bg-white p-2 ring-1 ring-forest-900/10" x-html="result.qr.svg"></div>
                <p x-show="result.qr.error" class="mt-3 text-sm text-red-700" x-text="result.qr.error"></p>
                <dl class="mt-4 w-full text-left text-sm">
                    <template x-for="(v, k) in result.qr.details" :key="k">
                        <div class="flex justify-between gap-3 py-1"><dt class="text-forest-900/60" x-text="k"></dt><dd class="text-right font-medium break-all" x-text="v"></dd></div>
                    </template>
                </dl>
                <p class="mt-3 flex items-center gap-2 text-sm text-forest-900/70">
                    <span class="h-2 w-2 animate-pulse rounded-full bg-ember-500"></span>
                    <span x-text="result.qr.auto ? 'Đang chờ ngân hàng xác nhận tự động…' : (canConfirm ? 'Khi khách chuyển xong, chụp ảnh giao dịch và xác nhận.' : 'Chờ quản lý đối soát tài khoản và xác nhận.')"></span>
                </p>
                <div class="mt-5 grid w-full gap-2">
                    <template x-if="canConfirm">
                        <div class="grid gap-2 rounded-md bg-ivory-50 p-3 text-left ring-1 ring-forest-900/8">
                            <p class="text-sm font-semibold">Khách đã chuyển khoản?</p>
                            <label class="flex cursor-pointer items-center gap-3 rounded-md border border-dashed border-forest-900/25 bg-white px-3 py-2.5 text-sm hover:border-forest-700/50"
                                   x-on:livewire-upload-start="proofUploading = true" x-on:livewire-upload-finish="proofUploading = false; proofName = $event.target.files?.[0]?.name || 'Đã chọn ảnh'" x-on:livewire-upload-error="proofUploading = false; error = 'Tải ảnh thất bại, thử lại.'">
                                <x-heroicon-o-camera class="h-5 w-5 shrink-0 text-forest-900/50" />
                                <span class="min-w-0 flex-1">
                                    <span class="font-medium">Ảnh chụp giao dịch</span><span x-show="!result.qr.has_customer_proof" class="text-ember-600"> *</span>
                                    <span class="block truncate text-xs text-forest-900/55" x-text="proofUploading ? 'Đang tải ảnh…' : (proofName || 'Màn hình app ngân hàng của khách. JPG/PNG, ≤ 8 MB.')"></span>
                                </span>
                                <input type="file" accept="image/*" capture="environment" wire:model="proof" class="sr-only">
                            </label>
                            <button type="button" @click="confirmTransfer()" :disabled="busy || proofUploading || (!result.qr.has_customer_proof && !proofName)"
                                    class="h-11 rounded-md bg-forest-800 text-sm font-semibold text-white disabled:opacity-40">Xác nhận đã nhận chuyển khoản</button>
                        </div>
                    </template>
                    <button type="button" @click="cancelQr()" :disabled="busy" class="h-11 rounded-md text-sm font-medium text-forest-900/70 hover:bg-ivory-100">Hủy mã, chọn cách khác</button>
                </div>
            </div>
        </template>

        <template x-if="!result.paid && result.status === 'cancelled'">
            <p class="text-center text-sm text-forest-900/70">Đơn <span x-text="result.code"></span> đã hủy (quá hạn thanh toán).</p>
        </template>

        <p x-show="error" x-text="error" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"></p>

        <div class="mt-auto grid gap-2 pt-6">
            <button type="button" @click="display()" class="flex h-11 items-center justify-center gap-1.5 rounded-md text-sm font-medium ring-1 ring-forest-900/15 hover:bg-ivory-100">
                <x-heroicon-o-tv class="h-4.5 w-4.5" /> Hiển thị cho khách
            </button>
            <div x-show="result.paid" class="grid grid-cols-2 gap-2">
                <button type="button" @click="print('receipt')" class="flex h-11 items-center justify-center gap-1.5 rounded-md bg-ivory-100 text-sm font-medium hover:bg-ivory-200"><x-heroicon-o-printer class="h-4.5 w-4.5" /> In hóa đơn</button>
                <button type="button" @click="print('kitchen')" class="flex h-11 items-center justify-center gap-1.5 rounded-md bg-ivory-100 text-sm font-medium hover:bg-ivory-200"><x-heroicon-o-clipboard-document-list class="h-4.5 w-4.5" /> Phiếu pha chế</button>
            </div>
            <button type="button" @click="clearCart(); cartOpen = false" class="h-12 rounded-md bg-forest-800 font-semibold text-white hover:bg-forest-900">Đơn mới</button>
        </div>
    </div>
</template>

{{-- ---------- Cart lines + checkout ---------- --}}
<template x-if="!result">
    <div class="flex min-h-0 flex-1 flex-col">
        <ul class="min-h-0 flex-1 divide-y divide-forest-900/6 overflow-y-auto px-4">
            <template x-for="l in lines" :key="l.sig">
                <li class="py-3">
                    <div class="flex items-start gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium leading-snug" x-text="l.name"></p>
                            <p x-show="l.label" class="text-sm text-forest-900/60" x-text="l.label"></p>
                            <p x-show="l.note" class="text-sm text-ember-600 italic" x-text="'“' + l.note + '”'"></p>
                            <p x-show="l.problem" class="text-sm font-medium text-red-700" x-text="l.problem"></p>
                        </div>
                        <p class="font-semibold tabular-nums" x-text="money(l.unit * l.quantity)"></p>
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="flex items-center rounded-md bg-ivory-100">
                            <button type="button" @click="dec(l)" class="flex h-9 w-9 items-center justify-center rounded-md hover:bg-ivory-200" aria-label="Giảm"><x-heroicon-m-minus class="h-4 w-4" /></button>
                            <span class="w-8 text-center font-semibold tabular-nums" x-text="l.quantity"></span>
                            <button type="button" @click="inc(l)" class="flex h-9 w-9 items-center justify-center rounded-md hover:bg-ivory-200" aria-label="Tăng"><x-heroicon-m-plus class="h-4 w-4" /></button>
                        </div>
                        <span class="text-xs text-forest-900/50" x-text="money(l.unit) + ' / món'"></span>
                        <button type="button" @click="const n = prompt('Ghi chú cho món này', l.note); if (n !== null) { l.note = n.trim().slice(0, 120); l.sig += '*'; }" class="ml-auto rounded-md p-2 text-forest-900/50 hover:bg-ivory-100" aria-label="Ghi chú"><x-heroicon-o-pencil-square class="h-4.5 w-4.5" /></button>
                        <button type="button" @click="remove(l)" class="rounded-md p-2 text-forest-900/50 hover:bg-red-50 hover:text-red-700" aria-label="Xóa món"><x-heroicon-o-trash class="h-4.5 w-4.5" /></button>
                    </div>
                </li>
            </template>
            <li x-show="!lines.length" class="flex flex-col items-center py-16 text-center text-forest-900/45">
                <x-heroicon-o-shopping-bag class="h-8 w-8" />
                <p class="mt-2 text-sm">Chạm vào món để thêm vào đơn</p>
            </li>
        </ul>

        <div class="shrink-0 space-y-3 border-t border-forest-900/8 bg-ivory-50/60 p-4">
            {{-- Order type --}}
            <div class="grid grid-cols-3 gap-1 rounded-lg bg-ivory-100 p-1" role="radiogroup" aria-label="Hình thức">
                <template x-for="t in types" :key="t.value">
                    <button type="button" role="radio" :aria-checked="type === t.value" @click="type = t.value" x-text="t.label"
                            :class="type === t.value ? 'bg-white font-semibold text-forest-900 shadow-xs' : 'text-forest-900/60'" class="h-9 rounded-md text-sm transition"></button>
                </template>
            </div>
            <input x-show="needsLocation" x-model="location" type="text" maxlength="60" placeholder="Số bàn / khu vực (VD: Bàn 5, Sân vườn)"
                   class="h-10 px-3 w-full rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">

            {{-- Payment method --}}
            <div class="grid gap-1 rounded-lg bg-ivory-100 p-1" :style="`grid-template-columns: repeat(${methods.length}, minmax(0, 1fr))`" role="radiogroup" aria-label="Thanh toán">
                <template x-for="m in methods" :key="m.value">
                    <button type="button" role="radio" :aria-checked="method === m.value" @click="method = m.value"
                            x-text="m.value === 'charge_to_stay' ? 'Ghi lưu trú' : (m.value === 'vietqr' ? 'VietQR' : m.label)"
                            :class="method === m.value ? 'bg-white font-semibold text-forest-900 shadow-xs' : 'text-forest-900/60'" class="h-9 rounded-md text-sm transition"></button>
                </template>
            </div>

            <div x-show="method === 'cash'" class="space-y-2">
                <label class="flex items-center gap-2">
                    <span class="w-24 shrink-0 text-sm text-forest-900/70">Khách đưa</span>
                    <input x-model="tendered" inputmode="numeric" placeholder="0" @focus="$el.select()"
                           class="h-10 px-3 w-full rounded-md border-0 bg-white text-right text-[15px] font-semibold tabular-nums ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                </label>
                <div class="flex gap-1.5">
                    <template x-for="v in quickCash" :key="v">
                        <button type="button" @click="tendered = String(v)" x-text="v === total ? 'Đủ tiền' : new Intl.NumberFormat('vi-VN').format(v / 1000) + 'k'"
                                class="h-8 flex-1 rounded-md bg-white text-sm ring-1 ring-forest-900/10 hover:ring-forest-700/40"></button>
                    </template>
                </div>
                <p x-show="tenderedValue > 0" class="flex justify-between text-sm">
                    <span class="text-forest-900/70">Tiền thối</span>
                    <span :class="change < 0 ? 'text-red-700' : 'text-forest-800'" class="font-semibold tabular-nums" x-text="change < 0 ? 'Thiếu ' + money(-change) : money(change)"></span>
                </p>
            </div>

            <div x-show="method === 'charge_to_stay'" x-cloak>
                <template x-if="stays === null"><p class="text-sm text-forest-900/60">Đang tải khách lưu trú…</p></template>
                <template x-if="stays !== null && stays.length === 0"><p class="text-sm text-forest-900/60">Không có khách nào đang lưu trú.</p></template>
                <template x-if="stays && stays.length">
                    <x-ui.select variant="compact" label="Khách đang lưu trú" placeholder="Chọn khách đang lưu trú…" searchable search-placeholder="Tìm tên, mã đặt chỗ, phòng…" icon="heroicon-o-home-modern"
                        button-class="w-full bg-white ring-1 ring-forest-900/10 hover:bg-white" menu-class="min-w-full bottom-full mb-2"
                        x-model.number="stayId" x-effect="options = stays.map((s) => ({ value: s.id, label: s.name, hint: s.code + (s.units ? ' · ' + s.units : '') }))" />
                </template>
            </div>

            <p x-show="method === 'vietqr'" x-cloak class="text-sm text-forest-900/60">Mã QR hiện sau khi tạo đơn. Đơn chỉ được tính đã thanh toán khi ngân hàng/quản lý xác nhận.</p>

            {{-- Promotion / discount code (server-checked) --}}
            <div class="grid gap-1.5">
                <div class="flex gap-2" x-show="!promoCode">
                    <label for="pos-promo" class="sr-only">Mã khuyến mãi</label>
                    <input id="pos-promo" x-model="promoInput" @keydown.enter.prevent="applyPromo()" maxlength="32" autocomplete="off" placeholder="Mã khuyến mãi"
                        class="h-10 px-3 min-w-0 flex-1 rounded-md border-0 bg-white font-mono text-[15px] uppercase ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                    <button type="button" @click="applyPromo()" :disabled="!promoInput.trim() || promo.busy || !lines.length"
                        class="h-10 shrink-0 rounded-md bg-forest-800 px-3 text-sm font-semibold text-ivory-50 disabled:opacity-40">Áp dụng</button>
                </div>
                <div x-show="promoCode" x-cloak class="flex items-center justify-between gap-2 rounded-md bg-forest-50 px-3 py-2 text-sm">
                    <span class="font-mono font-semibold text-forest-800" x-text="promoCode"></span>
                    <button type="button" @click="removePromo()" class="text-sm font-medium text-forest-700 underline">Bỏ mã</button>
                </div>
                <p x-show="promo.error" x-cloak x-text="promo.error" class="text-sm text-red-700" role="alert"></p>
            </div>

            {{-- Discount + extra details --}}
            <div>
                <button type="button" @click="moreOpen = !moreOpen" class="flex items-center gap-1 text-sm font-medium text-forest-900/70">
                    <x-heroicon-m-chevron-down class="h-4 w-4 transition" ::class="moreOpen && 'rotate-180'" />
                    <span x-text="canDiscount ? 'Giảm giá, ghi chú, thông tin khách' : 'Ghi chú, thông tin khách'"></span>
                </button>
                <div x-show="moreOpen" x-cloak class="mt-2 grid gap-2">
                    <template x-if="canDiscount">
                        <div class="grid grid-cols-[8rem_1fr] gap-2">
                            <input x-model="discount" inputmode="numeric" placeholder="Giảm (₫)" class="h-10 px-3 rounded-md border-0 bg-white text-right text-[15px] tabular-nums ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                            <input x-model="discountReason" maxlength="255" placeholder="Lý do giảm giá" class="h-10 px-3 rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                        </div>
                    </template>
                    <div class="grid grid-cols-2 gap-2">
                        <input x-model="customerName" maxlength="80" placeholder="Tên khách" class="h-10 px-3 rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                        <input x-model="customerPhone" maxlength="20" inputmode="tel" placeholder="Số điện thoại" class="h-10 px-3 rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                    </div>
                    <input x-model="notes" maxlength="255" placeholder="Ghi chú cho cả đơn" class="h-10 px-3 rounded-md border-0 bg-white text-[15px] ring-1 ring-forest-900/10 focus:ring-2 focus:ring-forest-700/40">
                </div>
            </div>

            {{-- Totals --}}
            <dl class="space-y-1 text-sm">
                <div class="flex justify-between"><dt class="text-forest-900/60">Tạm tính</dt><dd class="tabular-nums" x-text="money(subtotal)"></dd></div>
                <template x-for="p in promo.labels" :key="p.name">
                    <div class="flex justify-between gap-2 text-forest-700"><dt class="min-w-0 truncate" x-text="p.name"></dt><dd class="shrink-0 tabular-nums" x-text="'−' + money(p.amount)"></dd></div>
                </template>
                <div x-show="discountValue > 0" class="flex justify-between"><dt class="text-forest-900/60">Giảm giá</dt><dd class="tabular-nums" x-text="'−' + money(discountValue)"></dd></div>
                <div class="flex items-baseline justify-between pt-1"><dt class="font-semibold">Tổng cộng</dt><dd class="text-2xl font-bold tabular-nums" x-text="money(total)"></dd></div>
            </dl>

            <p x-show="error" x-text="error" class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"></p>

            <button type="button" @click="submit()" :disabled="busy || !!blocker"
                    class="flex h-13 w-full items-center justify-center gap-2 rounded-md bg-forest-800 text-base font-semibold text-white transition hover:bg-forest-900 disabled:bg-forest-900/25">
                <svg x-show="busy" class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M22 12a10 10 0 0 1-10 10" stroke="currentColor" stroke-width="3"/></svg>
                <span x-text="busy ? 'Đang tạo đơn…' : (blocker || (method === 'vietqr' ? 'Tạo đơn & hiện QR' : 'Hoàn tất · ' + money(total)))"></span>
            </button>
        </div>
    </div>
</template>
