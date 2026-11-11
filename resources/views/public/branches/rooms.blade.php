<x-layouts.app :title="'Stays & availability · '.$branch->name" :description="'Check availability and book tents, cabins and glamping at '.$branch->name.'.'">
    <x-page-header :eyebrow="$branch->province->name" :title="'Nơi lưu trú '.$branch->name" lead="Hãy chọn ngày nhận và trả phòng để xem phòng trống. Ngày trả phòng sẽ không tính tiền theo đêm." :back="route('branches.show', $branch)" :back-label="$branch->name" />
    <section class="container-campe">
        @unless ($branch->isBookable())
            <p class="mb-6 rounded-xl border border-earth-400/40 bg-ivory-100 px-4 py-3 text-sm" role="status">Online booking is paused at this destination. You can still check availability; please contact the branch to book.</p>
        @endunless
        <livewire:booking.stay-search :branch="$branch" />
    </section>
</x-layouts.app>
