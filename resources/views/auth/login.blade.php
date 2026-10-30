<x-layouts.app title="Sign in" :noindex="true">
    <x-auth-card title="Welcome back" lead="Sign in to manage your stays and drink orders.">
        <form method="POST" action="{{ url('/login') }}" class="grid gap-5">
            @csrf
            <x-field name="email" label="Email" type="email" autocomplete="email" required autofocus />
            <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
            <div class="flex items-center justify-between text-sm">
                <label class="inline-flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="rounded border-forest-900/30 text-forest-700"> Remember me</label>
                <a href="{{ route('password.request') }}" class="font-medium text-forest-700 hover:underline">Forgot password?</a>
            </div>
            <button type="submit" class="btn btn-primary btn-lg w-full">Sign in</button>
        </form>
        <p class="mt-6 text-center text-sm text-forest-900/70">New to Campe? <a href="{{ route('register') }}" class="font-semibold text-forest-700 hover:underline">Create an account</a></p>
    </x-auth-card>
</x-layouts.app>
