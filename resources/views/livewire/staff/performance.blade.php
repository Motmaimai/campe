@php
    use App\Enums\Staff\CommissionStatus;
    use App\Enums\Staff\KpiGrade;
    use App\Enums\Staff\KpiMetric;
    use App\Enums\Staff\KpiScorecardStatus;
    $tones = ['warning' => 'warn', 'info' => 'neutral', 'success' => 'success', 'danger' => 'danger', 'gray' => 'neutral'];
    $score = $card['score'];
    $grade = $card['grade'];
    $ring = $score === null ? 0 : max(0, min(100, $score));
    $gradeColor = match ($grade) {
        KpiGrade::A => 'text-forest-700', KpiGrade::B => 'text-forest-600', KpiGrade::C => 'text-ember-600', KpiGrade::D => 'text-red-700', default => 'text-forest-900/40',
    };
@endphp
<div>
    <x-staff.page-header title="Hiệu suất & hoa hồng" :subtitle="$branch->name" />

    <div class="sticky top-14 z-20 border-b border-forest-900/8 bg-ivory-50/95 px-4 pb-3 backdrop-blur lg:top-0 lg:px-6">
        <div class="grid grid-cols-2 gap-1 rounded-xl bg-forest-900/6 p-1 sm:inline-grid sm:w-80" role="tablist" aria-label="Chọn nội dung">
            @foreach (['kpi' => ['KPI của tôi', 'heroicon-m-trophy'], 'hoa-hong' => ['Hoa hồng', 'heroicon-m-banknotes']] as $key => [$label, $icon])
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')"
                        @class(['inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg text-sm font-semibold transition', 'bg-white text-forest-900 shadow-sm' => $tab === $key, 'text-forest-900/60 hover:text-forest-900' => $tab !== $key])>
                    <x-dynamic-component :component="$icon" class="h-4 w-4" /> {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    <div class="space-y-5 px-4 pt-4 pb-12 lg:px-6" wire:loading.class="opacity-60" wire:target="tab,month">
        @if (session('performance.status'))
            <p class="flex gap-2 rounded-xl bg-forest-50 px-4 py-3 text-sm text-forest-800" role="status"><x-heroicon-m-check-circle class="h-5 w-5 shrink-0" /> {{ session('performance.status') }}</p>
        @endif

        @if ($tab === 'kpi')
            {{-- Month switcher --}}
            <div class="flex items-center justify-between gap-2 sm:justify-start">
                <button type="button" wire:click="$set('month', '{{ $previousMonth }}')" class="inline-flex size-10 items-center justify-center rounded-full bg-white ring-1 ring-forest-900/10" aria-label="Tháng trước"><x-heroicon-m-chevron-left class="h-5 w-5" /></button>
                <p class="min-w-32 text-center font-semibold">Tháng {{ $periodLabel }}</p>
                <button type="button" @if ($nextMonth) wire:click="$set('month', '{{ $nextMonth }}')" @else disabled @endif class="inline-flex size-10 items-center justify-center rounded-full bg-white ring-1 ring-forest-900/10 disabled:opacity-40" aria-label="Tháng sau"><x-heroicon-m-chevron-right class="h-5 w-5" /></button>
            </div>

            <div class="grid gap-5 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
                {{-- Score --}}
                <section class="rounded-2xl bg-forest-900 p-5 text-ivory-50" aria-labelledby="kpi-score">
                    <div class="flex items-center gap-5">
                        <div class="relative size-28 shrink-0" role="img" aria-label="Điểm KPI {{ $score === null ? 'chưa có' : number_format($score, 1, ',', '') }} trên 100">
                            <svg viewBox="0 0 36 36" class="size-28 -rotate-90"><circle cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" stroke-opacity=".15" stroke-width="3"/><circle cx="18" cy="18" r="15.9" fill="none" stroke="var(--color-ember-400, #f0a25a)" stroke-width="3" stroke-linecap="round" stroke-dasharray="{{ $ring }} 100"/></svg>
                            <span class="absolute inset-0 flex flex-col items-center justify-center">
                                <span id="kpi-score" class="text-3xl font-bold tabular-nums">{{ $score === null ? '—' : number_format($score, 0) }}</span>
                                <span class="text-[0.65rem] tracking-wide text-ivory-50/60 uppercase">/ 100 điểm</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm text-ivory-50/70">Xếp loại</p>
                            <p class="text-2xl font-bold">{{ $grade ? $grade->value.' · '.$grade->getLabel() : 'Chưa đủ dữ liệu' }}</p>
                            <p class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-white/10 px-2.5 py-1 text-xs font-semibold">
                                @if ($card['status'] === KpiScorecardStatus::Finalized)
                                    <x-heroicon-m-lock-closed class="h-3.5 w-3.5" /> Đã chốt {{ $card['finalized_at']?->setTimezone($branch->timezone)->format('d/m/Y') }}
                                @else
                                    <x-heroicon-m-arrow-path class="h-3.5 w-3.5" /> Tạm tính, cập nhật liên tục
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($card['note'])
                        <figure class="mt-5 rounded-xl bg-white/8 p-3.5 text-sm">
                            <figcaption class="text-xs font-semibold text-ivory-50/60">Nhận xét của quản lý</figcaption>
                            <blockquote class="mt-1 whitespace-pre-line">{{ $card['note'] }}</blockquote>
                        </figure>
                    @endif
                    <dl class="mt-5 grid grid-cols-4 gap-1 text-center text-[0.7rem]">
                        @foreach (KpiGrade::cases() as $g)
                            <div @class(['rounded-lg px-1 py-1.5', 'bg-white/15 font-semibold' => $grade === $g, 'text-ivory-50/60' => $grade !== $g])>
                                <dt>{{ $g->value }} · {{ $g->getLabel() }}</dt>
                                <dd class="tabular-nums">{{ match ($g) { KpiGrade::A => '≥ 90', KpiGrade::B => '≥ 75', KpiGrade::C => '≥ 60', KpiGrade::D => '< 60' } }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                {{-- Categories --}}
                <section aria-labelledby="kpi-metrics" class="min-w-0">
                    <h2 id="kpi-metrics" class="sr-only">Các hạng mục</h2>
                    <ul class="grid gap-3">
                        @foreach (KpiMetric::cases() as $metric)
                            @php $m = $card['metrics'][$metric->value] ?? ['score' => null, 'weight' => 0, 'detail' => '']; @endphp
                            <li class="rounded-xl bg-white p-4 ring-1 ring-forest-900/6" x-data="{ info: false }">
                                <div class="flex items-start gap-3">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-forest-50 text-forest-700"><x-dynamic-component :component="$metric->icon()" class="h-5 w-5" /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-baseline justify-between gap-2">
                                            <p class="font-semibold">{{ $metric->getLabel() }}</p>
                                            <p class="shrink-0 text-lg font-bold tabular-nums">{{ $m['score'] === null ? '—' : number_format($m['score'], 0) }}</p>
                                        </div>
                                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-forest-900/8" aria-hidden="true">
                                            <div class="h-full rounded-full {{ $m['score'] === null ? '' : ($m['score'] >= 75 ? 'bg-forest-600' : ($m['score'] >= 60 ? 'bg-ember-500' : 'bg-red-500')) }}" style="width: {{ $m['score'] ?? 0 }}%"></div>
                                        </div>
                                        <p class="mt-2 text-xs text-forest-900/65">{{ $m['detail'] }}</p>
                                        <p class="mt-1 flex items-center gap-2 text-xs text-forest-900/50">
                                            <span>Trọng số {{ $m['weight'] }}%{{ $m['score'] === null ? ' · chưa có dữ liệu, không tính' : '' }}</span>
                                            <button type="button" @click="info = !info" class="font-semibold text-forest-700 underline-offset-2 hover:underline" :aria-expanded="info">Cách tính</button>
                                        </p>
                                        <p x-show="info" x-cloak class="mt-1.5 rounded-lg bg-ivory-100 px-3 py-2 text-xs text-forest-900/75">{{ $metric->description() }}</p>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>

            <section class="rounded-xl bg-white ring-1 ring-forest-900/6" aria-labelledby="kpi-history">
                <h2 id="kpi-history" class="border-b border-forest-900/6 px-4 py-3 font-semibold">Các tháng đã chốt</h2>
                <ul class="divide-y divide-forest-900/6">
                    @forelse ($history as $row)
                        <li>
                            <button type="button" wire:click="$set('month', '{{ $row->period }}')" class="flex w-full items-center gap-3 px-4 py-3 text-left text-sm hover:bg-ivory-50">
                                <span class="flex-1 font-medium">Tháng {{ substr($row->period, 5, 2) }}/{{ substr($row->period, 0, 4) }}</span>
                                <span class="tabular-nums">{{ $row->score !== null ? number_format((float) $row->score, 1, ',', '') : '—' }} điểm</span>
                                @if ($row->grade)<x-staff.badge :tone="$tones[$row->grade->getColor()] ?? 'neutral'">{{ $row->grade->value }} · {{ $row->grade->getLabel() }}</x-staff.badge>@endif
                                <x-heroicon-m-chevron-right class="h-4 w-4 text-forest-900/40" />
                            </button>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-forest-900/55">Chưa có tháng nào được chốt. Quản lý chốt KPI sau khi hết tháng.</li>
                    @endforelse
                </ul>
            </section>
        @else
            @if (! $earner)
                <p class="rounded-xl bg-ivory-100 px-4 py-6 text-center text-sm text-forest-900/70">Chương trình giới thiệu dành cho nhân viên và quản lý đang làm việc tại chi nhánh.</p>
            @else
                @if (! $policy['commission_enabled'])
                    <p class="flex gap-2 rounded-xl border border-ember-500/30 bg-ember-500/8 px-4 py-3 text-sm text-earth-700"><x-heroicon-m-pause-circle class="h-5 w-5 shrink-0" /> Chi nhánh đang tạm dừng chương trình giới thiệu. Link cũ không còn được ghi nhận hoa hồng mới.</p>
                @endif

                <div class="grid grid-cols-3 gap-2 sm:gap-3">
                    @foreach ([['Chờ duyệt', $summary['pending'], 'text-ember-600'], ['Chờ chi', $summary['approved'], 'text-forest-700'], ['Đã nhận', $summary['paid'], 'text-forest-900']] as [$label, $money, $color])
                        <div class="rounded-xl bg-white p-3 ring-1 ring-forest-900/6 sm:p-4">
                            <p class="text-xs text-forest-900/60 sm:text-sm">{{ $label }}</p>
                            <p class="mt-1 text-base font-bold tabular-nums sm:text-2xl {{ $color }}">{{ $money->format() }}</p>
                        </div>
                    @endforeach
                </div>

                <section class="rounded-xl bg-forest-50 p-4 text-sm text-forest-900/80" aria-labelledby="how-title">
                    <h2 id="how-title" class="font-semibold text-forest-900">Cách nhận hoa hồng</h2>
                    <ol class="mt-2 grid gap-1.5 sm:grid-cols-3 sm:gap-3">
                        <li class="flex gap-2"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-forest-800 text-[0.7rem] font-bold text-white">1</span> <span>Tạo link cho từng kênh (Facebook, TikTok, Zalo…) và đăng lên trang của bạn.</span></li>
                        <li class="flex gap-2"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-forest-800 text-[0.7rem] font-bold text-white">2</span> <span>Khách đặt chỗ qua link, hoặc nhập mã của bạn khi đặt.</span></li>
                        <li class="flex gap-2"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-forest-800 text-[0.7rem] font-bold text-white">3</span> <span>Khách trả phòng xong, quản lý duyệt và chi <strong>{{ rtrim(rtrim($policy['commission_rate'], '0'), '.') }}%</strong> giá trị đặt chỗ.</span></li>
                    </ol>
                </section>

                {{-- Links --}}
                <section class="rounded-xl bg-white ring-1 ring-forest-900/6" aria-labelledby="links-title">
                    <div class="border-b border-forest-900/6 px-4 py-3">
                        <h2 id="links-title" class="font-semibold">Link giới thiệu của tôi</h2>
                        <p class="text-xs text-forest-900/55">Mỗi kênh một link để biết kênh nào hiệu quả. Khách mở link sẽ thấy trang chỗ nghỉ của {{ $branch->name }}.</p>
                    </div>
                    @if ($policy['commission_enabled'])
                        <form wire:submit="createLink" class="grid gap-3 border-b border-forest-900/6 p-4 sm:grid-cols-[12rem_minmax(0,1fr)_auto] sm:items-end">
                            <div>
                                <x-ui.select wire:model="linkChannel" :value="$linkChannel" label="Kênh" :options="collect($channels)->map(fn ($c) => ['value' => $c->value, 'label' => $c->getLabel()])->values()->all()" />
                            </div>
                            <div>
                                <label for="linkLabel" class="field-label">Ghi chú <span class="font-normal text-forest-900/50">(không bắt buộc)</span></label>
                                <input id="linkLabel" type="text" wire:model="linkLabel" maxlength="80" class="field-input" placeholder="VD: Bài đăng nhóm Phượt Đà Lạt">
                            </div>
                            <button type="submit" class="btn btn-primary w-full sm:w-auto" wire:loading.attr="disabled" wire:target="createLink"><x-heroicon-m-plus class="h-4 w-4" /> Tạo link</button>
                            @error('link')<p class="field-error sm:col-span-3" role="alert">{{ $message }}</p>@enderror
                            @error('linkLabel')<p class="field-error sm:col-span-3">{{ $message }}</p>@enderror
                        </form>
                    @endif
                    <ul class="divide-y divide-forest-900/6">
                        @forelse ($links as $link)
                            <li class="p-4" wire:key="link-{{ $link->id }}" x-data="{ copied: '', url: @js($link->url()), code: @js($link->code), copy(text, what) { navigator.clipboard?.writeText(text).then(() => { this.copied = what; setTimeout(() => this.copied = '', 1600) }) } }">
                                <div class="flex flex-wrap items-center gap-2">
                                    <x-staff.badge tone="dark">{{ $link->channel->getLabel() }}</x-staff.badge>
                                    <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $link->label ?: 'Không có ghi chú' }}</span>
                                    <span class="text-xs text-forest-900/55 tabular-nums">{{ $link->clicks }} lượt mở · {{ $link->commissions_count }} đặt chỗ</span>
                                </div>
                                <p class="mt-2 truncate rounded-lg bg-ivory-100 px-3 py-2 font-mono text-xs text-forest-900/75">{{ $link->url() }}</p>
                                <div class="mt-2.5 flex flex-wrap gap-2">
                                    <button type="button" @click="copy(url, 'url')" class="btn btn-secondary btn-sm">
                                        <x-heroicon-m-link class="h-4 w-4" /> <span x-text="copied === 'url' ? 'Đã sao chép' : 'Sao chép link'">Sao chép link</span>
                                    </button>
                                    <button type="button" x-show="navigator.share" x-cloak @click="navigator.share({ title: @js('Đặt chỗ tại '.$branch->name), url })" class="btn btn-secondary btn-sm"><x-heroicon-m-share class="h-4 w-4" /> Chia sẻ</button>
                                    <button type="button" @click="copy(code, 'code')" class="btn btn-secondary btn-sm font-mono">
                                        <span x-text="copied === 'code' ? 'Đã sao chép mã' : 'Mã ' + code">Mã {{ $link->code }}</span>
                                    </button>
                                    <button type="button" wire:click="archiveLink({{ $link->id }})" wire:confirm="Ngừng link {{ $link->code }}? Khách mở link này sẽ không còn được ghi nhận cho bạn." class="btn btn-sm ml-auto text-red-700 hover:bg-red-50">Ngừng</button>
                                </div>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-forest-900/55">Bạn chưa có link nào. Tạo link đầu tiên ở trên.</li>
                        @endforelse
                    </ul>
                </section>

                {{-- Claim --}}
                @if ($policy['commission_enabled'])
                    <details class="group rounded-xl bg-white ring-1 ring-forest-900/6" @if ($errors->has('claim') || $errors->has('claimCode') || $errors->has('claimNote')) open @endif>
                        <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-semibold">
                            <span>Khách đặt nhưng quên nhập mã?</span>
                            <x-heroicon-m-chevron-down class="h-5 w-5 text-forest-900/50 transition group-open:rotate-180" />
                        </summary>
                        <form wire:submit="claim" class="grid gap-3 border-t border-forest-900/6 p-4 sm:grid-cols-2">
                            <p class="text-xs text-forest-900/60 sm:col-span-2">Khai báo đặt chỗ do bạn giới thiệu (tạo trong {{ $policy['attribution_days'] }} ngày gần đây). Quản lý sẽ đối chiếu trước khi duyệt.</p>
                            <div>
                                <label for="claimCode" class="field-label">Mã đặt chỗ</label>
                                <input id="claimCode" type="text" wire:model="claimCode" maxlength="20" class="field-input font-mono uppercase" placeholder="VD: RRNKQPRB" autocapitalize="characters">
                                @error('claimCode')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <x-ui.select wire:model="claimChannel" :value="$claimChannel" label="Kênh" :options="collect($channels)->map(fn ($c) => ['value' => $c->value, 'label' => $c->getLabel()])->values()->all()" />
                            </div>
                            <div class="sm:col-span-2">
                                <label for="claimNote" class="field-label">Bạn đã giới thiệu khách thế nào?</label>
                                <textarea id="claimNote" wire:model="claimNote" rows="3" maxlength="1000" class="field-input" placeholder="VD: Khách nhắn tin qua fanpage cá nhân ngày 10/12, tôi tư vấn lều glamping và gửi link đặt."></textarea>
                                @error('claimNote')<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                            @error('claim')<p class="field-error sm:col-span-2" role="alert">{{ $message }}</p>@enderror
                            <button type="submit" class="btn btn-primary w-full sm:col-span-2 sm:w-auto sm:justify-self-start" wire:loading.attr="disabled" wire:target="claim">Gửi khai báo</button>
                        </form>
                    </details>
                @endif

                {{-- Commissions --}}
                <section class="rounded-xl bg-white ring-1 ring-forest-900/6" aria-labelledby="commissions-title">
                    <h2 id="commissions-title" class="border-b border-forest-900/6 px-4 py-3 font-semibold">Đặt chỗ được ghi nhận</h2>
                    <ul class="divide-y divide-forest-900/6">
                        @forelse ($commissions as $commission)
                            <li class="flex gap-3 px-4 py-3 text-sm">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold">{{ $commission->reservation->code }} <span class="font-normal text-forest-900/55">· {{ $commission->channel->getLabel() }}</span></p>
                                    <p class="text-xs text-forest-900/60">{{ $commission->reservation->check_in->format('d/m') }}–{{ $commission->reservation->check_out->format('d/m/Y') }} · {{ $commission->reservation->status->getLabel() }} · {{ $commission->source->getLabel() }}</p>
                                    <p class="text-xs text-forest-900/60 tabular-nums">{{ $commission->rate + 0 }}% × {{ $commission->baseMoney()->format() }}</p>
                                    @if ($commission->decision_note)<p class="mt-1 text-xs text-earth-700">{{ $commission->decision_note }}</p>@endif
                                    @if ($commission->payout_reference)<p class="mt-1 text-xs text-forest-700">Chi kèm: {{ $commission->payout_reference }}</p>@endif
                                </div>
                                <div class="shrink-0 text-right">
                                    <p @class(['font-bold tabular-nums', 'text-forest-900/40 line-through' => $commission->status === CommissionStatus::Rejected])>{{ $commission->amountMoney()->format() }}</p>
                                    <x-staff.badge class="mt-1" :tone="$tones[$commission->status->getColor()] ?? 'neutral'">{{ $commission->status->getLabel() }}</x-staff.badge>
                                </div>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-forest-900/55">Chưa có đặt chỗ nào được ghi nhận cho bạn.</li>
                        @endforelse
                    </ul>
                </section>
            @endif
        @endif
    </div>
</div>
