<x-layouts.app title="My trips" :noindex="true">
    <x-page-header eyebrow="Your account" :title="'Hello, '.\Illuminate\Support\Str::before($user->name, ' ')" />
    <div class="container-campe grid gap-8 lg:grid-cols-12">
        <section class="lg:col-span-8" aria-labelledby="upcoming-title">
            <div class="flex items-center justify-between">
                <h2 id="upcoming-title" class="font-display text-2xl">Upcoming stays</h2>
                <a href="{{ route('reservations.index') }}" class="text-sm font-semibold text-forest-700 hover:underline">All reservations</a>
            </div>
            @forelse ($upcoming as $reservation)
                <a href="{{ route('reservations.show', $reservation) }}" class="card mt-4 flex items-center justify-between gap-4 p-5 transition hover:shadow-(--shadow-lift)">
                    <div>
                        <p class="font-semibold">{{ $reservation->branch->name }}</p>
                        <p class="text-sm text-forest-900/65">{{ $reservation->accommodationType->name }} · {{ $reservation->check_in->format('D d M') }} → {{ $reservation->check_out->format('D d M Y') }}</p>
                    </div>
                    <x-status-pill :status="$reservation->status" />
                </a>
            @empty
                <x-empty-state class="mt-4" title="No upcoming stays" icon="heroicon-o-calendar-days"><a href="{{ route('destinations.index') }}" class="font-semibold text-forest-700 underline">Find a destination</a> for your next trip.</x-empty-state>
            @endforelse

            <div class="mt-12 flex items-center justify-between">
                <h2 class="font-display text-2xl">Recent drink orders</h2>
                <a href="{{ route('orders.index') }}" class="text-sm font-semibold text-forest-700 hover:underline">All orders</a>
            </div>
            @forelse ($orders as $order)
                <a href="{{ route('orders.show', $order) }}" class="card mt-4 flex items-center justify-between gap-4 p-5 transition hover:shadow-(--shadow-lift)">
                    <div>
                        <p class="font-semibold">{{ $order->code }} · {{ $order->branch->name }}</p>
                        <p class="text-sm text-forest-900/65">{{ $order->created_at->setTimezone(config('campe.display_timezone'))->format('d M H:i') }} · {{ format_money($order->total) }}</p>
                    </div>
                    <x-status-pill :status="$order->status" />
                </a>
            @empty
                <p class="mt-4 text-sm text-forest-900/60">No orders yet.</p>
            @endforelse
        </section>
        <aside class="lg:col-span-4">
            <div class="card p-6">
                <h2 class="font-display text-xl">Profile</h2>
                <dl class="mt-4 grid gap-3 text-sm">
                    <div><dt class="text-forest-900/55">Name</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt class="text-forest-900/55">Email</dt><dd>{{ $user->email }}</dd></div>
                    <div><dt class="text-forest-900/55">Phone</dt><dd>{{ $user->phone ?: '—' }}</dd></div>
                </dl>
                <form method="POST" action="{{ route('logout') }}" class="mt-6">@csrf<button class="btn btn-secondary btn-sm">Sign out</button></form>
            </div>
        </aside>
    </div>
</x-layouts.app>
