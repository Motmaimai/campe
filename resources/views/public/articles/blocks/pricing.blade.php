@php($promotions = collect($data['promotion_ids'])->map(fn ($id) => $refs['promotions']->get($id))->filter())
@if ($data['rows'] !== [] || $promotions->isNotEmpty())
    <section class="w-full" @isset($data['anchor']) aria-labelledby="{{ $data['anchor'] }}" @endisset>
        @if ($data['heading'])<h2 @isset($data['anchor']) id="{{ $data['anchor'] }}" @endisset class="scroll-mt-28 text-2xl font-bold text-forest-950">{{ $data['heading'] }}</h2>@endif
        @if ($data['intro'])<p class="mt-2 text-forest-900/70">{{ $data['intro'] }}</p>@endif
        @if ($data['rows'] !== [])
            <dl class="mt-4 divide-y divide-forest-900/10 rounded-(--radius-card) border border-forest-900/10 bg-white">
                @foreach ($data['rows'] as $row)
                    <div class="flex items-start justify-between gap-4 px-4 py-3.5 sm:px-5">
                        <dt class="min-w-0">
                            <span class="font-semibold text-forest-950">{{ $row['label'] }}</span>
                            @if ($row['note'])<span class="mt-0.5 block text-sm text-forest-900/60">{{ $row['note'] }}</span>@endif
                        </dt>
                        <dd class="shrink-0 text-right font-bold tabular-nums text-forest-950">{{ $row['price'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        @if ($promotions->isNotEmpty())
            <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($promotions as $promo)
                    <li class="rounded-(--radius-card) border border-dashed border-ember-400 bg-ember-500/5 p-4">
                        <p class="text-sm font-semibold text-ember-600">{{ $promo->benefitLabel() }}</p>
                        <p class="mt-1 font-bold text-forest-950">{{ $promo->name }}</p>
                        @if ($promo->description)<p class="mt-1 text-sm text-forest-900/70">{{ $promo->description }}</p>@endif
                        <p class="mt-3 flex flex-wrap items-center gap-2 text-xs text-forest-900/60">
                            @if ($promo->code)
                                <span class="rounded-md bg-white px-2 py-1 font-mono text-sm font-bold tracking-wider text-forest-900 ring-1 ring-forest-900/15">{{ $promo->code }}</span>
                            @else
                                <span>{{ __('Tự áp dụng khi đủ điều kiện') }}</span>
                            @endif
                            @if ($promo->ends_at)<span>{{ __('Đến :date', ['date' => $promo->ends_at->timezone(config('campe.display_timezone'))->format('d/m/Y')]) }}</span>@endif
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
