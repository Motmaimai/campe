@php
    $embed = $data['provider'] === 'youtube'
        ? 'https://www.youtube-nocookie.com/embed/'.$data['video_id'].'?autoplay=1&rel=0'
        : 'https://player.vimeo.com/video/'.$data['video_id'].'?autoplay=1&dnt=1';
    $thumb = $data['provider'] === 'youtube' ? 'https://i.ytimg.com/vi/'.$data['video_id'].'/hqdefault.jpg' : null;
    $title = $data['title'] ?? __('Video');
@endphp
{{-- Click-to-load: nothing is requested from the video host until the visitor presses play. --}}
<figure class="-mx-5 sm:mx-0" x-data="{ play: false }">
    <div class="relative aspect-video overflow-hidden bg-forest-950 sm:rounded-(--radius-card)">
        <template x-if="play">
            <iframe :src="@js($embed)" title="{{ $title }}" class="absolute inset-0 h-full w-full" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </template>
        <button type="button" x-show="!play" @click="play = true" class="group absolute inset-0 flex items-center justify-center focus-visible:ring-4 focus-visible:ring-ember-300 focus-visible:outline-none" aria-label="{{ __('Phát video: :title', ['title' => $title]) }}">
            @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover opacity-80">@endif
            <span class="relative flex h-16 w-16 items-center justify-center rounded-full bg-ember-500 text-white shadow-(--shadow-lift) transition group-hover:scale-105"><x-heroicon-s-play class="ml-1 h-8 w-8" /></span>
        </button>
    </div>
    @if ($data['caption'])<figcaption class="mt-2 px-5 text-sm text-forest-900/60 sm:px-0">{{ $data['caption'] }}</figcaption>@endif
</figure>
