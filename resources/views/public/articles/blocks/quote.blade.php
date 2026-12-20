<figure class="w-full">
    <blockquote class="relative rounded-(--radius-card) bg-forest-900 px-6 py-7 text-ivory-50 sm:px-10 sm:py-9">
        <x-heroicon-s-chat-bubble-left-ellipsis class="h-7 w-7 text-ember-300" aria-hidden="true" />
        <p class="mt-3 text-xl leading-relaxed font-medium sm:text-2xl">“{{ $data['quote'] }}”</p>
        @if ($data['author'])
            <figcaption class="mt-4 text-sm text-ivory-100/75">— <span class="font-semibold text-ivory-50">{{ $data['author'] }}</span>@if ($data['role']), {{ $data['role'] }}@endif</figcaption>
        @endif
    </blockquote>
</figure>
