{{-- Size / topping / sugar / ice picker. Prices shown are indicative; the server reprices. --}}
<div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-end justify-center bg-forest-950/40 sm:items-center sm:p-4" @click.self="modal = null" x-transition.opacity>
    <template x-if="modal">
        <div class="flex max-h-[92dvh] w-full max-w-lg flex-col rounded-t-xl bg-white sm:rounded-xl" role="dialog" aria-modal="true" :aria-label="modal.name">
            <div class="flex items-start justify-between gap-3 border-b border-forest-900/8 px-5 py-4">
                <div>
                    <h3 class="text-lg font-semibold" x-text="modal.name"></h3>
                    <p class="text-sm text-forest-900/60" x-text="money(pickUnit) + ' / món'"></p>
                </div>
                <button type="button" @click="modal = null" class="rounded-md p-1.5 hover:bg-ivory-100" aria-label="Đóng"><x-heroicon-o-x-mark class="h-5 w-5" /></button>
            </div>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-5 py-4">
                <section x-show="modal.variants.length > 1">
                    <h4 class="mb-2 text-sm font-semibold">Size <span class="font-normal text-forest-900/50">· bắt buộc</span></h4>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="v in modal.variants" :key="v.id">
                            <button type="button" @click="pick.variant = v.id" :class="pick.variant === v.id ? 'bg-forest-800 text-white' : 'bg-ivory-100 hover:bg-ivory-200'"
                                    class="flex h-11 min-w-[6rem] flex-col items-center justify-center rounded-md px-3 text-sm">
                                <span class="font-medium" x-text="v.name"></span>
                                <span class="text-xs opacity-75 tabular-nums" x-text="money(v.price)"></span>
                            </button>
                        </template>
                    </div>
                </section>

                <template x-for="g in modal.groups" :key="g.id">
                    <section>
                        <h4 class="mb-2 text-sm font-semibold">
                            <span x-text="g.name"></span>
                            <span class="font-normal text-forest-900/50" x-text="g.required ? '· bắt buộc' : (g.single ? '· chọn 1' : (g.max ? '· tối đa ' + g.max : '· tùy chọn'))"></span>
                        </h4>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="o in g.options" :key="o.id">
                                <button type="button" @click="toggleOption(g, o.id)" :aria-pressed="pick.options[g.id].includes(o.id)"
                                        :class="pick.options[g.id].includes(o.id) ? 'bg-forest-800 text-white' : 'bg-ivory-100 hover:bg-ivory-200'"
                                        class="h-10 rounded-md px-3 text-sm">
                                    <span x-text="o.name"></span><span x-show="o.delta" class="ml-1 opacity-75 tabular-nums" x-text="'+' + money(o.delta)"></span>
                                </button>
                            </template>
                        </div>
                    </section>
                </template>

                <section>
                    <h4 class="mb-2 text-sm font-semibold">Ghi chú cho barista</h4>
                    <input x-model="pick.note" maxlength="120" placeholder="VD: ít ngọt, mang ra sau…" class="h-10 px-3 w-full rounded-md border-0 bg-ivory-100 text-[15px] focus:bg-white focus:ring-2 focus:ring-forest-700/30">
                </section>
            </div>

            <div class="flex items-center gap-3 border-t border-forest-900/8 px-5 py-4">
                <div class="flex items-center rounded-md bg-ivory-100">
                    <button type="button" @click="pick.quantity = Math.max(1, pick.quantity - 1)" class="flex h-11 w-11 items-center justify-center" aria-label="Giảm"><x-heroicon-m-minus class="h-4 w-4" /></button>
                    <span class="w-8 text-center font-semibold tabular-nums" x-text="pick.quantity"></span>
                    <button type="button" @click="pick.quantity = Math.min(99, pick.quantity + 1)" class="flex h-11 w-11 items-center justify-center" aria-label="Tăng"><x-heroicon-m-plus class="h-4 w-4" /></button>
                </div>
                <button type="button" @click="confirmPick()" :disabled="pickMissing.length > 0"
                        class="h-11 flex-1 rounded-md bg-forest-800 font-semibold text-white disabled:bg-forest-900/25"
                        x-text="pickMissing.length ? 'Chọn ' + pickMissing.join(', ') : 'Thêm · ' + money(pickUnit * pick.quantity)"></button>
            </div>
        </div>
    </template>
</div>
