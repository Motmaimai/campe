<x-layouts.app title="Reset password" :noindex="true">
    <x-auth-card title="Reset your password" lead="We'll email you a link to choose a new password.">
        <form method="POST" action="{{ route('password.email') }}" class="grid gap-5">
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">Send reset link</button>
        </form>
    </x-auth-card>
</x-layouts.app>
