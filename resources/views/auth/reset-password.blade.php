<x-layouts.app title="Choose a new password" :noindex="true">
    <x-auth-card title="Choose a new password">
        <form method="POST" action="{{ route('password.store') }}" class="grid gap-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-field name="email" label="Email" type="email" :value="$email" autocomplete="email" required />
            <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
            <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn btn-primary btn-lg w-full">Update password</button>
        </form>
    </x-auth-card>
</x-layouts.app>
