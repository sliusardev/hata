<?php

namespace Hata\Widgets;

use Hata\Actions\Action;
use Hata\Actions\ActionPlace;
use Hata\Support\Translation\VendorTranslations;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * A notice in the admin (Hata's own; Filament has none): a callout with a heading, a message, a colour with its icon,
 * links (`Hata\Actions\Action` with `url()`) and, when dismissible, a close button whose choice the browser remembers. A site subclasses
 * it as the other ready widgets: `$heading`, `$message` (translation keys or text) or `getMessage()` for one built in
 * code (an `Htmlable` goes in as markup, a string is escaped), `$color`, `getActions()`, `$isDismissible`.
 *
 * Drawn with the page (not lazy: it is cheap) as Flux's callout, light and dark, at any span (the whole row by
 * default). An empty message draws nothing: no card, and in a grid no cell. A dismissed notice is hidden before the
 * page is painted, by the browser alone (`localStorage`, under the widget's key and a hash of its heading and message,
 * so a changed message shows again): no query, nothing kept on the server.
 */
abstract class NoticeWidget extends Widget
{
    /**
     * The colours a notice takes, each with its Flux callout colour and its icon.
     */
    public const array COLORS = [
        'info' => ['callout' => 'sky', 'icon' => 'information-circle'],
        'success' => ['callout' => 'green', 'icon' => 'check-circle'],
        'warning' => ['callout' => 'amber', 'icon' => 'exclamation-triangle'],
        'danger' => ['callout' => 'red', 'icon' => 'x-circle'],
        'gray' => ['callout' => 'zinc', 'icon' => 'bell'],
    ];

    protected static bool $isLazy = false;

    protected static bool $reactsToFilters = false;

    protected int|string|array $columnSpan = 'full';

    /**
     * The message: a translation key or text; null (or '') draws nothing. `getMessage()` builds one in code.
     */
    protected ?string $message = null;

    /**
     * One of `COLORS`: info, success, warning, danger or gray.
     */
    protected string $color = 'info';

    /**
     * Whether the notice has a close button; the browser remembers the choice.
     */
    protected bool $isDismissible = false;

    /**
     * The message: a string is escaped, an `Htmlable` is printed as the markup it is. '' draws nothing.
     */
    public function getMessage(): string|Htmlable
    {
        return $this->message === null ? '' : VendorTranslations::label($this->message);
    }

    public function getColor(): string
    {
        return $this->color;
    }

    /**
     * The icon of the colour by default; null for none.
     */
    public function icon(): ?string
    {
        return self::COLORS[$this->getColor()]['icon'] ?? null;
    }

    /**
     * The links at the end of the notice: actions with `url()` (`Action::make('guide')->label('Read more')->url(…)`),
     * nothing else (a notice runs nothing on the server).
     *
     * @return list<Action>
     */
    public function getActions(): array
    {
        return [];
    }

    public function isDismissible(): bool
    {
        return $this->isDismissible;
    }

    /**
     * The notice itself, never in a card. A failure is thrown in local and testing, else logged and nothing drawn.
     */
    public function render(): View
    {
        try {
            return $this->body();
        } catch (Throwable $exception) {
            if (app()->environment('local', 'testing')) {
                throw $exception;
            }

            Log::warning('The widget ['.static::class.'] failed: '.$exception->getMessage(), ['exception' => $exception]);

            return view('hata::partials.admin.widgets.notice', ['notice' => null]);
        }
    }

    /**
     * @throws InvalidArgumentException naming the colour when it is not one of `COLORS`, or the label of a link without
     *                                  an address
     */
    final protected function body(): View
    {
        $color = $this->getColor();

        if (! isset(self::COLORS[$color])) {
            throw new InvalidArgumentException('The notice ['.static::class."] has the colour [{$color}]: use one of ".implode(', ', array_keys(self::COLORS)).'.');
        }

        $message = $this->getMessage();
        $html = $message instanceof Htmlable ? $message->toHtml() : $message;

        if (trim($html) === '') {
            return view('hata::partials.admin.widgets.notice', ['notice' => null]);
        }

        $heading = $this->getHeading();
        $dismissible = $this->isDismissible();
        $actions = [];

        foreach ($this->getActions() as $action) {
            // a link the site hides (`visible()`, `hidden()`, `authorize()`) is left out before its address is read
            if ($action->isHidden() || ! $action->isAuthorized()) {
                continue;
            }

            $name = $action->getName();
            $problem = match (true) {
                $action->hasAction() || $action->hasModal() => "has the action [{$name}] that runs something: a notice's action is a link (url()), with nothing to run.",
                ! $action->hasUrl() || blank($action->getUrl()) => "has the link [{$name}] without an address: give it url().",
                default => ($inWidget = $action->problemIn(ActionPlace::Widget)) !== null ? "has the action [{$name}] that {$inWidget}" : null,
            };

            if ($problem !== null) {
                throw new InvalidArgumentException('The notice ['.static::class."] {$problem}");
            }

            $actions[] = $action;
        }

        return view('hata::partials.admin.widgets.notice', ['notice' => [
            'heading' => $heading,
            'message' => $message,
            'color' => self::COLORS[$color]['callout'],
            'icon' => $this->icon(),
            'actions' => $actions,
            'dismissKey' => $dismissible ? 'hata.notice.'.static::key().'.'.substr(hash('xxh128', ($heading ?? '')."\n".$html), 0, 16) : null,
        ]]);
    }
}
