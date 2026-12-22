<?php

namespace Hata\Features;

use Closure;
use Hata\Models\Setting;
use Hata\Pages\SubNavigationPosition;
use Hata\Support\Admin\Registry\Entry;
use Hata\Support\Admin\Registry\Registry;
use Hata\Support\Settings\SiteSettings;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The parts of the site that are switched on and off (`Hata::features()`), and the check whether one is on.
 *
 * Declared in a provider's `boot()`; asked only while a request, a command or a job is handled. The states that differ
 * from the defaults are the site setting `features`, which reaches `config('hata.features')` like every other setting,
 * so a check reads an array in memory. Bound as a singleton.
 *
 * `remove()` takes the switch away and leaves the feature at its default, whatever is stored: the code that asks for
 * it goes on working. `modify()` works on a removed feature too, so a site can fix one as off.
 *
 * @extends Registry<Feature>
 */
final class Features extends Registry
{
    /**
     * The site setting the switches are stored in.
     */
    public const string SETTING = 'features';

    /**
     * @var array<string, array{label: string, order: int}>
     */
    private array $categories = [];

    /**
     * The features without a switch.
     *
     * @var array<string, true>
     */
    private array $fixed = [];

    /**
     * Every declared feature with its changes, the fixed ones too; made by the first check after a registration.
     *
     * @var array<string, Feature>|null
     */
    private ?array $declared = null;

    private SubNavigationPosition $position = SubNavigationPosition::Top;

    public function name(): string
    {
        return 'feature';
    }

    public function describe(Entry $entry): string
    {
        return ($this->active($entry->key) ? 'on' : 'off').', '.($entry->default ? 'on' : 'off')." by default, in category [{$entry->category}]";
    }

    /**
     * Declares a category of the Features page (or renames and reorders it). `$label` is a translation key or a plain
     * string.
     */
    public function category(string $key, string $label, int $order = 100): static
    {
        $this->categories[$key] = ['label' => $label, 'order' => $order];

        return $this;
    }

    /**
     * Where the Features page draws its categories: tabs above (`Top`, the default) or a list at the side (`Start`), as
     * `Cluster::subNavigationPosition()` does for a cluster.
     */
    public function subNavigationPosition(SubNavigationPosition $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getSubNavigationPosition(): SubNavigationPosition
    {
        return $this->position;
    }

    public function add(Entry $entry): static
    {
        $this->declared = null;

        return parent::add($entry);
    }

    public function modify(string $key, Closure $change): static
    {
        $this->declared = null;

        return parent::modify($key, $change);
    }

    public function remove(string $key): static
    {
        $this->fixed[$key] = true;

        return $this;
    }

    /**
     * Whether the feature is on. A key nobody declared is a mistake: an exception in the local and testing
     * environments, elsewhere off with one warning in the log. So is a check while the application starts: a worker
     * starts once and cached routes are never built again, so what it decided there would outlive the switch.
     */
    public function active(string $key): bool
    {
        if (! app()->isBooted()) {
            $this->report("The feature [{$key}] is asked for while the application starts: ask while a request is handled (a route has the middleware hata.feature:{$key}).");
        }

        $feature = $this->declared()[$key] ?? null;

        if ($feature === null) {
            $this->report("The feature [{$key}] is not declared: add it with Hata::features()->add() in a provider's boot().");

            return false;
        }

        return isset($this->fixed[$key])
            ? $feature->default
            : (bool) (config('hata.features')[$key] ?? $feature->default);
    }

    public function inactive(string $key): bool
    {
        return ! $this->active($key);
    }

    /**
     * Runs the first closure when the feature is on, else the second, and gives what it returned (null without one).
     *
     * @template TOn
     * @template TOff
     *
     * @param  Closure(): TOn  $on
     * @param  (Closure(): TOff)|null  $off
     * @return TOn|TOff|null
     */
    public function when(string $key, Closure $on, ?Closure $off = null): mixed
    {
        return $this->active($key) ? $on() : ($off === null ? null : $off());
    }

    /**
     * Switches features and applies it at once; the ones not named stay as they are. Only a state that differs from
     * its default is stored, and the choice for a feature whose package is gone is kept for its return. Checks no
     * permission.
     *
     * @param  array<string, bool>  $states
     *
     * @throws InvalidArgumentException for a key that has no switch
     */
    public function switch(array $states): void
    {
        foreach (array_keys($states) as $key) {
            if (! $this->has((string) $key)) {
                throw new InvalidArgumentException("The feature [{$key}] has no switch: it is not declared, or it was removed.");
            }
        }

        DB::transaction(function () use ($states): void {
            $stored = $this->lockStored();

            foreach ($states as $key => $on) {
                if ($on === $this->declared()[$key]->default) {
                    unset($stored[$key]);
                } else {
                    $stored[$key] = $on;
                }
            }

            app(SiteSettings::class)->put([self::SETTING => $stored === [] ? null : $stored]);
        });
    }

    /**
     * The categories in order (ties keep the order they were declared in), each with its features in order; one with
     * no features is left out.
     *
     * @return array<string, array{label: string, features: list<Feature>}>
     */
    public function categories(): array
    {
        $features = [];

        foreach ($this->all() as $feature) {
            $features[$feature->category][] = $feature;
        }

        $categories = array_intersect_key($this->categories, $features);
        uasort($categories, fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(
            fn (string $key): array => ['label' => $categories[$key]['label'], 'features' => $features[$key]],
            array_combine(array_keys($categories), array_keys($categories)),
        );
    }

    protected function validate(Entry $entry): ?string
    {
        return isset($this->categories[$entry->category])
            ? null
            : "its category [{$entry->category}] was never declared with category()";
    }

    /**
     * The features that have a switch.
     */
    protected function resolve(): array
    {
        $resolved = parent::resolve();

        foreach (array_keys($this->fixed) as $key) {
            if (! isset($resolved['entries'][$key])) {
                $resolved['unmatched'][] = "remove [{$key}]";
            }

            unset($resolved['entries'][$key]);
        }

        return $resolved;
    }

    /**
     * @return array<string, Feature>
     */
    private function declared(): array
    {
        return $this->declared ??= parent::resolve()['entries'];
    }

    /**
     * The stored states straight from the table, their row locked until the transaction ends, so two people who switch
     * at once keep both changes. The row is made first: a missing one cannot be locked.
     *
     * @return array<array-key, bool>
     */
    private function lockStored(): array
    {
        Setting::query()->insertOrIgnore(['key' => self::SETTING, 'value' => json_encode('[]'), 'created_at' => now(), 'updated_at' => now()]);

        $value = Setting::query()->where('key', self::SETTING)->lockForUpdate()->first()?->value;

        return is_string($value) ? (array) json_decode($value, true) : [];
    }
}
