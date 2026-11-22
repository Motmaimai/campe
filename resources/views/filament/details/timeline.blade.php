<x-filament::section heading="Dòng thời gian" icon="heroicon-o-clock">
    @php
        foreach (($payments ?? collect())->take(10) as $payment) {
            if ($payment->succeeded_at) {
                $events['Thu tiền · '.$payment->reference.($payment->recordedBy ? ' · '.$payment->recordedBy->name : '')] = $payment->succeeded_at;
            }
        }
        $timeline = collect($events)->filter()->sortBy(fn ($time) => $time->getTimestamp());
    @endphp
    <ol class="detail-timeline">
        @foreach ($timeline as $label => $time)
            <li @if ($loop->last) aria-current="step" @endif><strong>{{ $label }}</strong><br><time class="detail-muted" datetime="{{ $time->toAtomString() }}">{{ $time->setTimezone($timezone)->format('H:i · d/m/Y') }}</time></li>
        @endforeach
    </ol>
    @if (filled($reason))
        <p class="detail-note">{{ $reason }}</p>
    @endif
</x-filament::section>
