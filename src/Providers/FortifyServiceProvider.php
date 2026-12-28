<?php

namespace Hata\Providers;

use Hata\Actions\Fortify\CreateNewUser;
use Hata\Actions\Fortify\ResetUserPassword;
use Hata\Contracts\HataUser;
use Hata\Http\Controllers\ConfirmEmailController;
use Hata\Http\RefusedForm;
use Hata\Security\ConfirmationLetter;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\VerifyEmailViewResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\VerifyEmailController;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureConfirmation();
    }

    /**
     * One letter for a sign-up, whether the site has Laravel's listener (its skeleton does) or not; and its link confirms
     * the email of a user who was never asked to, too.
     */
    private function configureConfirmation(): void
    {
        Event::listen(Registered::class, ConfirmationLetter::class);
        $this->app->bind(VerifyEmailController::class, ConfirmEmailController::class);

        $this->app->bind(SendEmailVerificationNotification::class, fn () => new class extends SendEmailVerificationNotification
        {
            public function handle(Registered $event): void
            {
                if (! $event->user instanceof HataUser) {
                    parent::handle($event);
                }
            }
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('hata::auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('hata::auth.two-factor-challenge'));
        Fortify::confirmPasswordView(fn () => view('hata::auth.confirm-password'));
        Fortify::registerView(fn () => view('hata::auth.register'));
        Fortify::resetPasswordView(fn () => view('hata::auth.reset-password'));
        Fortify::verifyEmailView(fn () => view('hata::auth.verify-email'));
        Fortify::requestPasswordResetLinkView(fn () => view('hata::auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // the page says whether an address has an account, so not without end; as many as Fortify lets ask for the letter
        RateLimiter::for('hata-correct-email', fn (Request $request) => Limit::perMinute(6)
            ->by($request->user()?->getAuthIdentifier())
            ->response(fn (Request $request) => RefusedForm::answer($request, VerifyEmailViewResponse::class, 'hata::security.refused.correct_limit')));

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }
}
