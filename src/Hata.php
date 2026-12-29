<?php

namespace Hata;

use Closure;
use Hata\Actions\ActionPlace;
use Hata\Actions\Registry\ActionRegistries;
use Hata\Actions\Registry\ActionScope;
use Hata\Analytics\Trackers;
use Hata\Channels\Channels;
use Hata\Contracts\HataUser;
use Hata\Features\Features;
use Hata\GlobalFields\GlobalFields;
use Hata\Models\Concerns\IsHataUser;
use Hata\Outbox\Outbox;
use Hata\Pages\Pages;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Payments\PaymentProviders;
use Hata\Resources\RelationManagers\RelationManagerRegistry;
use Hata\Resources\RelationManagers\RelationManagerScope;
use Hata\Resources\Resources;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Admin\Lists\TableTabs;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Admin\Registry\TargetScope;
use Hata\Support\Content\BuilderBlocks;
use Hata\Support\PublicSite\PublicMetaHooks;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\PublicSite\PublicViewData;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use LogicException;

/**
 * Static helpers of the package, and the one place a site or module reaches Hata's admin extension points from:
 * `Hata::menu()->add(...)`.
 */
final class Hata
{
    /**
     * User model classes already checked by `userModel()`.
     *
     * @var array<string, class-string<Authenticatable&HataUser>>
     */
    private static array $validUserModels = [];

    /**
     * The absolute path of a file or folder inside the package (its root when `$relative` is empty). Package files
     * are found through this, never through `base_path()`, `resource_path()`, `app_path()` or `lang_path()`, which
     * point into the host application.
     */
    public static function path(string $relative = ''): string
    {
        $root = dirname(__DIR__);

        return $relative === '' ? $root : $root.'/'.ltrim($relative, '/');
    }

    /**
     * The host's user model class (`auth.providers.users.model`). Hata never names the host's class: it queries,
     * creates and relates users through this.
     *
     * @return class-string<Authenticatable&HataUser>
     *
     * The check runs once per class in a process: this is called on every user query.
     *
     * @throws LogicException When the configured class is not an Eloquent user that implements `HataUser` and uses
     *                        the `IsHataUser` trait.
     */
    public static function userModel(): string
    {
        $model = config('auth.providers.users.model');

        if (is_string($model) && isset(self::$validUserModels[$model])) {
            return self::$validUserModels[$model];
        }

        if (! is_string($model)
            || ! is_subclass_of($model, HataUser::class)
            || ! is_subclass_of($model, Authenticatable::class)
            || ! in_array(IsHataUser::class, class_uses_recursive($model), true)) {
            throw new LogicException(sprintf(
                'The user model [%s] (config auth.providers.users.model) must extend %s, implement %s and use the %s trait.',
                is_string($model) ? $model : get_debug_type($model),
                Authenticatable::class,
                HataUser::class,
                IsHataUser::class,
            ));
        }

        return self::$validUserModels[$model] = $model;
    }

    /**
     * Where a signed-in user who may enter no panel lands (`/dashboard`, Fortify's `home`), for a provider's `boot()`: a shop's
     * buyer goes to their orders. Null, or an answer of null, is the account's Profile page.
     *
     * @param  (Closure(HataUser, Request): ?string)|null  $url
     */
    public static function homeUsing(?Closure $url): void
    {
        app()->instance('hata.home', $url);
    }

    /**
     * The address `homeUsing()` gives for the user, else the Profile page.
     */
    public static function homeOf(HataUser $user, Request $request): string
    {
        $url = app()->bound('hata.home') ? app('hata.home') : null;

        return ($url === null ? null : $url($user, $request)) ?? route('account.profile');
    }

    /**
     * The site's panels (`config/hata.php` → `panels`), built on first use.
     */
    public static function panels(): Panels
    {
        return app(Panels::class);
    }

    /**
     * A panel by its id (`admin`, or a site's). To add menu items, topbar items or assets to a panel of the site, use
     * its provider's `boot(Panel $panel)` (`$panel->menu()->add(...)`), which runs only when a request uses the panel:
     * `Hata::panel('partners')->menu()` from a service provider boots that panel on every request.
     *
     * @throws \InvalidArgumentException for an unknown id
     */
    public static function panel(string $id): Panel
    {
        return app(Panels::class)->get($id);
    }

    /**
     * The panel the request is in, or null outside the panels (the public site, the account pages, sign-in).
     */
    public static function currentPanel(): ?Panel
    {
        return app(CurrentPanel::class)->get();
    }

    /**
     * The admin panel's menu (`Hata::panel($id)->menu()` is another panel's); the same below for the topbar, the
     * dashboard and the assets.
     */
    public static function menu(): AdminMenu
    {
        return app(AdminMenu::class);
    }

    public static function topbar(): AdminTopbar
    {
        return app(AdminTopbar::class);
    }

    public static function dashboard(): DashboardWidgets
    {
        return app(DashboardWidgets::class);
    }

    /**
     * The pages (a report, a tool): `Hata::pages()->add(ReportsPage::class)`, each a subclass of `Hata\Pages\Page`
     * with its own route, menu item and permission.
     */
    public static function pages(): Pages
    {
        return app(Pages::class);
    }

    /**
     * The resources, an admin over a site's or a module's own models: `Hata::resources()->register(new GearResource)`
     * in a provider's `boot()`, so its pages, menu item and permissions are there once every provider has booted.
     */
    public static function resources(): Resources
    {
        return app(Resources::class);
    }

    /**
     * The relation managers a module adds to a resource it does not own, or removes from it by relationship name
     * (`Hata::relations('machines')->add(OrdersRelationManager::class)->remove('parts')`), applied after the resource's
     * own `getRelations()`, by its key (the resource need not be registered yet).
     */
    public static function relations(string $resource): RelationManagerScope
    {
        return app(RelationManagerRegistry::class)->on($resource);
    }

    /**
     * The columns of a list: `Hata::columns('resources.users')->add(new TableColumn(...))`; targets are `content.*`,
     * `content.@records`, `content.@taxonomies`, `content.@blocks`, `content.<type key>`, `resources.*` and
     * `resources.<resource key>` (Hata's users: `resources.users`).
     *
     * @param  string|list<string>  $targets
     */
    public static function columns(string|array $targets): TargetScope
    {
        return app(TableColumns::class)->on($targets);
    }

    /**
     * The filters of a list: `Hata::filters('resources.users')->add(new TableFilter(...))`; the targets are the columns' targets.
     *
     * @param  string|list<string>  $targets
     */
    public static function filters(string|array $targets): TargetScope
    {
        return app(TableFilters::class)->on($targets);
    }

    /**
     * The actions of a list's records (its "⋮" menu, or inline): `Hata::recordActions('resources.users')->add(
     * Action::make('impersonate')->…)`, `->modify('delete', fn (Action $action) => $action->hidden(…))`,
     * `->remove('view')`, by name, applied after the list's own (`recordActions()`); the targets are the columns'
     * targets, and `widgets.<key>` for a table widget.
     *
     * @param  string|list<string>  $targets
     */
    public static function recordActions(string|array $targets): ActionScope
    {
        return app(ActionRegistries::class)->for(ActionPlace::Record)->scope($targets);
    }

    /**
     * The actions of a list's selection bar (`BulkAction` only): `Hata::bulkActions('content.*')->add(
     * BulkAction::make('archive')->…)`; the targets are the columns' targets (no Hata page: its records are arrays).
     *
     * @param  string|list<string>  $targets
     */
    public static function bulkActions(string|array $targets): ActionScope
    {
        return app(ActionRegistries::class)->for(ActionPlace::Bulk)->scope($targets);
    }

    /**
     * The actions over a list's table, beside its search and filters (`Empty the trash`): `Hata::toolbarActions(
     * 'resources.*')->add(Action::make('import')->…)`; the targets are the columns' targets.
     *
     * @param  string|list<string>  $targets
     */
    public static function toolbarActions(string|array $targets): ActionScope
    {
        return app(ActionRegistries::class)->for(ActionPlace::Toolbar)->scope($targets);
    }

    /**
     * The actions in a screen's header: `Hata::headerActions('pages.reports')->add(Action::make('export')->…)`, and
     * with `page:` (`index`, `create`, `edit`, `view`) only on that page of a resource.
     *
     * @param  string|list<string>  $targets
     */
    public static function headerActions(string|array $targets, ?string $page = null): ActionScope
    {
        return app(ActionRegistries::class)->for(ActionPlace::Header)->scope($targets, $page);
    }

    /**
     * The actions at the foot of a record form, beside Save: `Hata::formActions('resources.orders')->add(…)`.
     *
     * @param  string|list<string>  $targets
     */
    public static function formActions(string|array $targets): ActionScope
    {
        return app(ActionRegistries::class)->for(ActionPlace::Form)->scope($targets);
    }

    /**
     * The tabs over a list's table: `Hata::tabs('resources.machines')->add('vip', fn (): Tab => Tab::make(...))`,
     * `->modify('published', fn (Tab $tab): Tab => $tab->icon('check-circle'))`, `->remove('scheduled')`, by key,
     * applied after the list's own `getTabs()`; the targets are the columns' targets and a Hata page's
     * (`pages.<key>`, `pages.*`).
     *
     * @param  string|list<string>  $targets
     */
    public static function tabs(string|array $targets): TargetScope
    {
        return app(TableTabs::class)->on($targets);
    }

    /**
     * The widgets over and under a page: `Hata::widgets('resources.users')->add(WidgetEntry::make(OrdersWidget::class))`
     * (`->footer()` under it). The targets are a resource's list (`resources.<key>`, `resources.*`), create page
     * (`resources.<key>.create`) and edit page (`resources.<key>.record`), a content type's list (`content.<type>`, its
     * group, `content.*`), create and edit pages (`content.<type>.create`, `.record`), a Hata page (`pages.<key>`,
     * `pages.*`) and a theme's settings (`pages.theme-settings`); not the panel's dashboard (`Hata::dashboard()`).
     *
     * @param  string|list<string>  $targets
     */
    public static function widgets(string|array $targets): TargetScope
    {
        return app(PageWidgets::class)->on($targets);
    }

    /**
     * The cards a site or module adds to a form: `Hata::formCards('content.posts')->add(new FormCard(...))`; the
     * targets are the entry forms (`content.*`, `content.@records`, `content.@taxonomies`, `content.@blocks`,
     * `content.<type key>`), the signed-in user's profile (`profile`), registration (`register`) and the resource
     * forms (`resources.*`, `resources.<resource key>`; the user form is `resources.users`).
     *
     * @param  string|list<string>  $targets
     */
    public static function formCards(string|array $targets): TargetScope
    {
        return app(FormCards::class)->on($targets);
    }

    /**
     * The sources of public addresses: `Hata::publicSources()->add(new ShopSource)`, a subclass of
     * `Hata\Support\PublicSite\PublicSource` with its own bases, records, pages and sitemap lines. Hata's is `content`.
     */
    public static function publicSources(): PublicSources
    {
        return app(PublicSources::class);
    }

    /**
     * Variables a module adds to public pages: `Hata::publicViewData()->on('resources.equipment')->add('related',
     * fn (array $context): array => ['related' => ...])`; targets `content.*`, `content.@records`,
     * `content.@taxonomies`, `content.<type key>`, `resources.*`, `resources.<resource key>` and a module source's
     * `<source>.*`/`<source>.<key>`. Hata's own variable names cannot be replaced.
     */
    public static function publicViewData(): PublicViewData
    {
        return app(PublicViewData::class);
    }

    /**
     * Changes a module makes to the head of public pages, after the page's own: `Hata::publicMeta()->on('content.*')
     * ->add('schema', fn (PageMeta $meta, array $context) => ...)`; the targets are `publicViewData()`'s.
     */
    public static function publicMeta(): PublicMetaHooks
    {
        return app(PublicMetaHooks::class);
    }

    /**
     * The ways a public form's messages go on: `Hata::channels()->add(DiscordChannel::class)`, a class implementing
     * `Hata\Channels\Channel`. Hata's are `email`, `telegram`, `slack` and
     * `webhook`; a site lists its own in `hata.channels.classes` (`php artisan hata:channel`).
     */
    public static function channels(): Channels
    {
        return app(Channels::class);
    }

    /**
     * The payment services the site can take money through: `Hata::payments()->add(MyProvider::class)`, a class
     * implementing `Hata\Payments\PaymentProvider`; a site lists its own in `hata.payments.providers`. The money itself
     * is moved by `Hata\Payments\Cashier`.
     */
    public static function payments(): PaymentProviders
    {
        return app(PaymentProviders::class);
    }

    /**
     * The messages the site writes to its team and its customers when something happens:
     * `Hata::outbox()->add(OrderForTeam::class)` in a provider's `boot()`, `Hata::outbox()->send(…)` where it happens.
     */
    public static function outbox(): Outbox
    {
        return app(Outbox::class);
    }

    /**
     * The parts of the site that are switched on and off in the admin: `Hata::features()->add(Feature::make('cart'))` in
     * a provider's `boot()`, `Hata::features()->active('cart')` where the part is drawn or done.
     */
    public static function features(): Features
    {
        return app(Features::class);
    }

    /**
     * The counters and pixels of the public site, loaded once a visitor agrees: `Hata::trackers()->add(
     * Tracker::make('clarity')->script('https://…')->start('…'))` in a provider's `boot()`. Hata's own are
     * `google-analytics`, `google-tag-manager` and `meta-pixel` (Site settings → Analytics).
     */
    public static function trackers(): Trackers
    {
        return app(Trackers::class);
    }

    /**
     * The fields of the whole site, as a record's fields are a page's: `Hata::globalFields()->add('contacts', fn (): array
     * => [TextInput::make('phone')])` in a provider's `boot()`, edited in Site settings → Global fields, read with
     * `global_field('phone')`.
     */
    public static function globalFields(): GlobalFields
    {
        return app(GlobalFields::class);
    }

    public static function assets(): AdminAssets
    {
        return app(AdminAssets::class);
    }

    /**
     * A `Builder` field's blocks drawn by the theme's `builder/` views, for code; a theme view writes
     * `@hataBuilder($record, 'content')` (`BuilderBlocks`).
     */
    public static function builder(Model $record, string $field): HtmlString
    {
        return app(BuilderBlocks::class)->render($record, $field);
    }
}
