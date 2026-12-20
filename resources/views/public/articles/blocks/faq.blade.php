<section class="w-full" aria-labelledby="{{ $data['anchor'] }}">
    <h2 id="{{ $data['anchor'] }}" class="scroll-mt-28 text-2xl font-bold text-forest-950">{{ $data['heading'] }}</h2>
    <div class="mt-4 divide-y divide-forest-900/10 rounded-(--radius-card) border border-forest-900/10 bg-white">
        @foreach ($data['items'] as $item)
            <details class="group px-4 sm:px-5">
                <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 py-3.5 font-semibold text-forest-950 [&::-webkit-details-marker]:hidden">
                    <span>{{ $item['question'] }}</span>
                    <x-heroicon-m-plus class="h-5 w-5 shrink-0 text-forest-700 transition group-open:rotate-45" aria-hidden="true" />
                </summary>
                <p class="pb-4 leading-relaxed whitespace-pre-line text-forest-900/75">{{ $item['answer'] }}</p>
            </details>
        @endforeach
    </div>
</section>
