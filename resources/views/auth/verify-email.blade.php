<x-hata::layouts.auth :title="__('hata::auth.verify_email.title')">
    <div class="flex flex-col gap-6" data-test="verify-email">
        <x-hata::auth-header :title="__('hata::auth.verify_email.title')" :description="__('hata::auth.verify_email.description', ['email' => auth()->user()?->email])" />

        <x-hata::auth-session-status class="text-center" :status="session('status') === \Laravel\Fortify\Fortify::VERIFICATION_LINK_SENT ? __('hata::auth.verify_email.sent') : null" />

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <flux:button variant="primary" type="submit" class="w-full" data-test="resend-confirmation">{{ __('hata::auth.verify_email.resend') }}</flux:button>
        </form>

        <flux:separator :text="__('hata::auth.verify_email.mistyped')" />

        <form method="POST" action="{{ route('verification.address') }}" class="flex flex-col gap-6">
            @csrf
            <flux:input
                name="email"
                :label="__('hata::common.fields.email_address')"
                :value="old('email', auth()->user()?->email)"
                type="email"
                required
                autocomplete="email"
            />
            <flux:input
                name="current_password"
                :label="__('hata::common.fields.current_password')"
                type="password"
                required
                autocomplete="current-password"
                viewable
            />
            <flux:button type="submit" class="w-full" data-test="correct-email">{{ __('hata::auth.verify_email.correct') }}</flux:button>
        </form>

        <form method="POST" action="{{ route('logout') }}" class="text-center">
            @csrf
            <flux:button type="submit" variant="ghost" size="sm" data-test="logout">{{ __('hata::auth.verify_email.log_out') }}</flux:button>
        </form>
    </div>
</x-hata::layouts.auth>
