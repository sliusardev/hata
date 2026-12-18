<?php

namespace Hata\Actions\Concerns;

use Closure;
use Hata\Actions\Action;
use Hata\Notifications\Notification;
use Hata\Support\Translation\VendorTranslations;

/**
 * What an action says of its call: the success and failure notifications and redirects.
 *
 * @mixin Action
 */
trait HasResult
{
    protected string|Closure|null $successNotificationTitle = null;

    protected ?Closure $successNotification = null;

    protected string|Closure|null $failureNotificationTitle = null;

    protected ?Closure $failureNotification = null;

    protected string|Closure|null $successRedirectUrl = null;

    protected string|Closure|null $failureRedirectUrl = null;

    /**
     * `success` or `failure` once the action said so in this call.
     */
    protected ?string $result = null;

    /**
     * The address the action asked the browser to go to in this call.
     */
    protected ?string $redirectTo = null;

    public function successNotificationTitle(string|Closure|null $title): static
    {
        $this->successNotificationTitle = $title;

        return $this;
    }

    /**
     * Changes the success notification (`fn (Notification $notification) => $notification->body(…)`), or returns
     * another one.
     */
    public function successNotification(?Closure $notification): static
    {
        $this->successNotification = $notification;

        return $this;
    }

    public function failureNotificationTitle(string|Closure|null $title): static
    {
        $this->failureNotificationTitle = $title;

        return $this;
    }

    public function failureNotification(?Closure $notification): static
    {
        $this->failureNotification = $notification;

        return $this;
    }

    public function successRedirectUrl(string|Closure|null $url): static
    {
        $this->successRedirectUrl = $url;

        return $this;
    }

    public function failureRedirectUrl(string|Closure|null $url): static
    {
        $this->failureRedirectUrl = $url;

        return $this;
    }

    /**
     * Says the action succeeded: its success notification is sent and its success address followed (called by the
     * runner after the action unless the action said so itself).
     */
    public function success(): void
    {
        $this->result = 'success';
        $this->notify($this->successNotificationTitle, $this->successNotification, success: true);
        $this->redirectIfAsked($this->successRedirectUrl);
    }

    /**
     * Says the action failed: its failure notification is sent and its failure address followed.
     */
    public function failure(): void
    {
        $this->result = 'failure';
        $this->notify($this->failureNotificationTitle, $this->failureNotification, success: false);
        $this->redirectIfAsked($this->failureRedirectUrl);
    }

    /**
     * What the action said of its call: `success`, `failure` or null.
     *
     * @internal the runner
     */
    public function getResult(): ?string
    {
        return $this->result;
    }

    /**
     * The address the action asked to go to in this call, or null.
     *
     * @internal the runner
     */
    public function getRedirect(): ?string
    {
        return $this->redirectTo;
    }

    /**
     * Sets the success notification's title from a text the action returned, when it has none of its own.
     *
     * @internal the runner (Hata's lists always showed a returned text as a success toast)
     */
    public function successTitleFallback(string $title): void
    {
        $this->successNotificationTitle ??= $title;
    }

    /**
     * Asks the browser to go to an address after the call (a closure's `RedirectResponse`).
     *
     * @internal the runner
     */
    public function redirectAfter(string $url): void
    {
        $this->redirectTo = $url;
    }

    private function notify(string|Closure|null $title, ?Closure $change, bool $success): void
    {
        $title = $this->evaluate($title);

        if (! is_string($title) && $change === null) {
            return;
        }

        $notification = Notification::make()->title(is_string($title) ? VendorTranslations::label($title) : null);
        $notification = $success ? $notification->success() : $notification->danger();

        if ($change !== null) {
            $changed = $this->evaluate($change, ['notification' => $notification], [Notification::class => $notification]);
            $notification = $changed instanceof Notification ? $changed : $notification;
        }

        $notification->send();
    }

    private function redirectIfAsked(string|Closure|null $url): void
    {
        $url = $this->evaluate($url);

        if (is_string($url) && $url !== '') {
            $this->redirectTo = $url;
        }
    }
}
