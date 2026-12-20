@php($branches = collect($data['branch_ids'])->map(fn ($id) => $refs['branches']->get($id))->filter())
@if ($branches->isNotEmpty())
    <section class="w-full" @if ($data['heading']) aria-labelledby="{{ $data['anchor'] }}" @endif>
        @if ($data['heading'])<h2 id="{{ $data['anchor'] }}" class="scroll-mt-28 text-2xl font-bold text-forest-950">{{ $data['heading'] }}</h2>@endif
        <div class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
            @foreach ($branches as $branch)
                <x-branch-card :branch="$branch" />
            @endforeach
        </div>
    </section>
@endif
