<x-layouts.app title="Create account" :noindex="true">
    <x-auth-card title="Join Campe" lead="One account for bookings, drink orders and your trip history.">
        <form method="POST" action="{{ url('/register') }}" class="grid gap-5">
            @csrf
            <x-field name="name" label="Full name" autocomplete="name" required />
            <x-field name="email" label="Email" type="email" autocomplete="email" required />
            <x-field name="phone" label="Phone" type="tel" autocomplete="tel" hint="Used by the branch to contact you about your stay." />
            <x-field name="password" label="Password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">Create account</button>
        </form>
        <p class="mt-6 text-center text-sm text-forest-900/70">Already have an account? <a href="{{ route('login') }}" class="font-semibold text-forest-700 hover:underline">Sign in</a></p>
    </x-auth-card>
</x-layouts.app>
