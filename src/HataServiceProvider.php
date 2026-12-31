<?php

namespace Hata;

use Closure;
use Composer\InstalledVersions;
use Hata\Actions\Registry\ActionRegistries;
use Hata\Actions\Testing\TestsActions;
use Hata\Analytics\BuiltInTrackers;
use Hata\Analytics\Trackers;
use Hata\Blocks\BlockContext;
use Hata\Blocks\BlockPositions;
use Hata\Blocks\Blocks;
use Hata\Channels\ChannelEntry;
use Hata\Channels\Channels;
use Hata\Channels\EmailChannel;
use Hata\Channels\SlackChannel;
use Hata\Channels\TelegramChannel;
use Hata\Channels\WebhookChannel;
use Hata\Console\Commands\AdminRegistriesCommand;
use Hata\Console\Commands\CheckContentAddresses;
use Hata\Console\Commands\CheckPayments;
use Hata\Console\Commands\CreateAdmin;
use Hata\Console\Commands\DeliverDue;
use Hata\Console\Commands\InstallCommand;
use Hata\Console\Commands\LinkThemes;
use Hata\Console\Commands\MakeAction;
use Hata\Console\Commands\MakeChannel;
use Hata\Console\Commands\MakeCluster;
use Hata\Console\Commands\MakeContentType;
use Hata\Console\Commands\MakeHomeType;
use Hata\Console\Commands\MakeMailLayout;
use Hata\Console\Commands\MakePage;
use Hata\Console\Commands\MakePanel;
use Hata\Console\Commands\MakePaymentProvider;
use Hata\Console\Commands\MakeRelationManager;
use Hata\Console\Commands\MakeResource;
use Hata\Console\Commands\MakeTheme;
use Hata\Console\Commands\MakeWidget;
use Hata\Console\Commands\MoveMediaDisk;
use Hata\Console\Commands\OptimizeMedia;
use Hata\Console\Commands\PauseMail;
use Hata\Console\Commands\PruneExportsCommand;
use Hata\Console\Commands\PruneFormMessages;
use Hata\Console\Commands\PruneMediaDeletions;
use Hata\Console\Commands\PruneNotificationsCommand;
use Hata\Console\Commands\PruneSecurityEvents;
use Hata\Console\Commands\PruneUnconfirmedUsers;
use Hata\Console\Commands\ReindexContentSearch;
use Hata\Console\Commands\ReindexResourceSearch;
use Hata\Console\Commands\ReleaseMail;
use Hata\Console\Commands\ResourcesPathsCommand;
use Hata\Console\Commands\ResourcesPruneTrashCommand;
use Hata\Console\Commands\ResumeMail;
use Hata\Console\Commands\SyncPermissions;
use Hata\Console\Commands\UnblockAddress;
use Hata\Content\BlocksCluster;
use Hata\Content\Pages\BlockPositionsPage;
use Hata\Contracts\BotCheck;
use Hata\Contracts\HataUser;
use Hata\Features\Feature;
use Hata\Features\Features as SiteFeatures;
use Hata\GlobalFields\GlobalFields;
use Hata\GlobalFields\GlobalFieldValues;
use Hata\Http\Middleware\AuthorizeResourcePage;
use Hata\Http\Middleware\EnsureFeatureIsActive;
use Hata\Http\Middleware\EnsureRegistrationIsEnabled;
use Hata\Http\Middleware\GuardGuestForms;
use Hata\Http\Middleware\HoldUnconfirmedUsers;
use Hata\Http\Middleware\Impersonating;
use Hata\Http\Middleware\LookUpContent;
use Hata\Http\Middleware\RedirectOldAddresses;
use Hata\Http\Middleware\RedirectToLanguagePrefix;
use Hata\Http\Middleware\RefuseBlockedAddresses;
use Hata\Http\Middleware\ServePanel;
use Hata\Http\Middleware\SetContentLocale;
use Hata\Http\Middleware\SetLocale;
use Hata\Http\Middleware\UseThemeForLivewire;
use Hata\Inbox\FormAddresses;
use Hata\Inbox\Messages;
use Hata\Inbox\MessageSubject;
use Hata\Livewire\Account\AppearancePage;
use Hata\Livewire\Account\LanguagePage;
use Hata\Livewire\Account\ProfilePage;
use Hata\Livewire\Account\SecurityPage;
use Hata\Livewire\Admin\FeaturesPage;
use Hata\Livewire\Admin\Maintenance\MaintenanceActionsPage;
use Hata\Livewire\Admin\Maintenance\MaintenanceCluster;
use Hata\Livewire\Admin\Maintenance\MaintenanceJournalPage;
use Hata\Livewire\Admin\Maintenance\MaintenanceLogsPage;
use Hata\Livewire\Admin\Media\MediaLibraryPage;
use Hata\Livewire\Admin\Media\MediaMovePage;
use Hata\Livewire\Admin\Media\MediaOptimizePage;
use Hata\Livewire\Admin\Security\BlockedAddressesPage;
use Hata\Livewire\Admin\Security\SecurityCluster;
use Hata\Livewire\Admin\Security\SecurityEventsPage;
use Hata\Livewire\Admin\Security\SecurityStatePage;
use Hata\Livewire\Admin\Security\SignUpsPage;
use Hata\Livewire\Admin\Settings\AccessSettingsPage;
use Hata\Livewire\Admin\Settings\AnalyticsSettingsPage;
use Hata\Livewire\Admin\Settings\AppearanceSettingsPage;
use Hata\Livewire\Admin\Settings\ContentTypesSettingsPage;
use Hata\Livewire\Admin\Settings\FormsSettingsPage;
use Hata\Livewire\Admin\Settings\GlobalFieldsSettingsPage;
use Hata\Livewire\Admin\Settings\LanguagesSettingsPage;
use Hata\Livewire\Admin\Settings\MailSettingsPage;
use Hata\Livewire\Admin\Settings\MediaSettingsPage;
use Hata\Livewire\Admin\Settings\SiteSettingsPage;
use Hata\Livewire\Admin\ThemesPage;
use Hata\Models\BlockPlacement;
use Hata\Models\ChannelConnection;
use Hata\Models\ChannelDelivery;
use Hata\Models\Entry;
use Hata\Models\EntryGroup;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Models\OutgoingSetting;
use Hata\Models\Payment;
use Hata\Models\PaymentGateway;
use Hata\Models\Role;
use Hata\Models\SecurityEvent;
use Hata\Models\Setting;
use Hata\Models\UrlRedirect;
use Hata\Notifications\BellRefresh;
use Hata\Notifications\Testing\LivewireAssertions;
use Hata\Notifications\Testing\SentNotifications;
use Hata\Notifications\ToastDelivery;
use Hata\Outbox\Outbox;
use Hata\Pages\AccountCluster;
use Hata\Pages\BrowserCalls;
use Hata\Pages\ClusterNavigation;
use Hata\Pages\Page;
use Hata\Pages\Pages;
use Hata\Pages\SettingsCluster;
use Hata\Panels\CurrentPanel;
use Hata\Panels\Panel;
use Hata\Panels\Panels;
use Hata\Payments\LiqPayProvider;
use Hata\Payments\MonobankProvider;
use Hata\Payments\PaddleProvider;
use Hata\Payments\PaymentProviderEntry;
use Hata\Payments\PaymentProviders;
use Hata\Payments\PayPalProvider;
use Hata\Payments\StripeProvider;
use Hata\Payments\TestProvider;
use Hata\Payments\WayForPayProvider;
use Hata\Policies\UserPolicy;
use Hata\Providers\ContentServiceProvider;
use Hata\Providers\FortifyServiceProvider;
use Hata\Providers\ResourcesServiceProvider;
use Hata\Redirects\AnswerMisses;
use Hata\Security\AttackNotice;
use Hata\Security\Blocklist;
use Hata\Security\HoldLetter;
use Hata\Security\MailPause;
use Hata\Security\Turnstile;
use Hata\Support\Admin\AdminAssets;
use Hata\Support\Admin\AdminMenu;
use Hata\Support\Admin\AdminMenuItem;
use Hata\Support\Admin\AdminTopbar;
use Hata\Support\Admin\DashboardWidgets;
use Hata\Support\Admin\Forms\FormCards;
use Hata\Support\Admin\Forms\FormExtensions;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Support\Admin\Lists\TableColumn;
use Hata\Support\Admin\Lists\TableColumns;
use Hata\Support\Admin\Lists\TableFilters;
use Hata\Support\Admin\Lists\TableTabs;
use Hata\Support\Admin\PageWidgets;
use Hata\Support\Admin\TopbarItem;
use Hata\Support\Assets\HataAssets;
use Hata\Support\Assets\HataVite;
use Hata\Support\Auth\AuthPage;
use Hata\Support\Config\HataConfig;
use Hata\Support\Content\BodySanitizer;
use Hata\Support\Content\BuilderBlocks;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\HomePage;
use Hata\Support\Content\PublicRecords;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Media\DirectServing;
use Hata\Support\Media\MediaLookup;
use Hata\Support\Permissions\AccessRules;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Support\PublicSite\PublicMetaHooks;
use Hata\Support\PublicSite\PublicSources;
use Hata\Support\PublicSite\PublicViewData;
use Hata\Support\Seo\PageMeta;
use Hata\Support\Seo\Sitemap;
use Hata\Support\Settings\SiteSettings;
use Hata\Support\Translation\VendorTranslations;
use Hata\Support\View\ForgetfulPaths;
use Hata\Themes\ThemeErrorPages;
use Hata\Themes\ThemeRepository;
use Hata\Themes\Themes;
use Hata\Themes\ThemeViews;
use Hata\Widgets\ContentWidget;
use Hata\Widgets\DashboardWidget;
use Hata\Widgets\PageWidgetsFallback;
use Hata\Widgets\RecentChangesWidget;
use Hata\Widgets\WidgetVisibility;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\FileLoader;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use Laravel\Fortify\Features;
use Livewire\Livewire;
use ReflectionProperty;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

use function Livewire\before;
use function Livewire\on;

class HataServiceProvider extends ServiceProvider
{
    /**
     * The commands that write bootstrap/cache/config.php.
     *
     * @var list<string>
     */
    private const array CONFIG_CACHE_COMMANDS = ['config:cache', 'optimize'];

    /**
     * Hata's own pages (`Hata\Pages\Page`), added to the Pages registry before the site's (`Pages::addOwn()`).
     *
     * @var list<class-string<Page>>
     */
    private const array OWN_PAGES = [MediaLibraryPage::class, MediaOptimizePage::class, MediaMovePage::class, ThemesPage::class, FeaturesPage::class, BlockPositionsPage::class, MaintenanceActionsPage::class, MaintenanceJournalPage::class, MaintenanceLogsPage::class, SiteSettingsPage::class, GlobalFieldsSettingsPage::class, AccessSettingsPage::class, MailSettingsPage::class, FormsSettingsPage::class, AnalyticsSettingsPage::class, LanguagesSettingsPage::class, ContentTypesSettingsPage::class, AppearanceSettingsPage::class, MediaSettingsPage::class, LanguagePage::class, SecurityPage::class, AppearancePage::class, SecurityStatePage::class, SecurityEventsPage::class, BlockedAddressesPage::class, SignUpsPage::class];

    /**
     * The account's Profile page class from `hata.account.profile_page` (default `ProfilePage`), refused unless it is
     * `ProfilePage` or a subclass of it: saving the name, the address and the form cards lives there.
     *
     * @return class-string<ProfilePage>
     *
     * @throws InvalidArgumentException
     */
    public static function profilePageClass(): string
    {
        $class = config('hata.account.profile_page') ?? ProfilePage::class;

        if (! is_string($class) || ! is_a($class, ProfilePage::class, true)) {
            $named = is_string($class) ? $class : get_debug_type($class);

            throw new InvalidArgumentException('The config key [hata.account.profile_page] names ['.$named.'], which is not '.ProfilePage::class.' or a subclass of it.');
        }

        return $class;
    }

    /**
     * The layouts (`resources/views/layouts`) that are also Blade components, `<x-hata::layouts.…>`.
     *
     * @var list<string>
     */
    public const array LAYOUTS = ['app', 'app.header', 'app.sidebar', 'auth', 'auth.card', 'auth.simple', 'auth.split', 'focus', 'site'];

    public function register(): void
    {
        HataConfig::apply($this->app, $this->app->make('config'));
        $this->forgetCompiledViewPaths();

        $this->mergeSpatiePermissionDefaults();
        $this->configurePackages();

        $this->registerFrameworkTranslations();

        $this->app->singleton(
            PermissionRegistry::class,
            fn (): PermissionRegistry => (new PermissionRegistry)->registerMany(config('hata.permissions.groups', []), 'hata::permissions'),
        );

        $this->app->singleton(SiteSettings::class);
        // one per request: it remembers the count of super admins a list asks for on every row
        $this->app->scoped(AccessRules::class);
        $this->defineSettings();

        // Before any provider's boot(), so a site's remove() or modify() meets Hata's entries (order-independent anyway).
        $this->app->booting(function (): void {
            $this->registerAdminMenu();
            $this->registerAdminTopbar();
            $this->registerDashboardWidgets();
            $this->registerListColumns();
            // the site's pages, with their permissions, before any provider boots
            $this->app->make(Pages::class);
        });
        $this->app->singleton(DirectServing::class);
        $this->app->singleton(ContentLocales::class);
        $this->app->singleton(LanguageCatalog::class);
        $this->app->singleton(AdminAssets::class);
        $this->app->singleton(AdminMenu::class);
        $this->app->singleton(AdminTopbar::class);
        $this->app->singleton(PublicSources::class);
        $this->app->singleton(PublicViewData::class);
        $this->app->singleton(PublicMetaHooks::class);
        $this->app->singleton(DashboardWidgets::class);
        $this->app->singleton(SiteFeatures::class, fn (): SiteFeatures => (new SiteFeatures)
            ->category(Feature::DEFAULT_CATEGORY, 'hata::features.categories.site', 10)
            ->add(Feature::make('forms')->label('hata::features.forms.label')->description('hata::features.forms.description')->order(10))
            ->add(Feature::make('payments')->label('hata::features.payments.label')->description('hata::features.payments.description')->order(20)));
        $this->app->singleton(Channels::class, function (): Channels {
            $channels = (new Channels)
                ->add(new ChannelEntry('email', EmailChannel::class, 10))
                ->add(new ChannelEntry('telegram', TelegramChannel::class, 20))
                ->add(new ChannelEntry('slack', SlackChannel::class, 30))
                ->add(new ChannelEntry('webhook', WebhookChannel::class, 40));

            foreach ((array) config('hata.channels.classes') as $class) {
                $channels->add($class);
            }

            return $channels;
        });
        $this->app->singleton(PaymentProviders::class, function (): PaymentProviders {
            $providers = (new PaymentProviders)
                ->add(new PaymentProviderEntry('monobank', MonobankProvider::class, 10))
                ->add(new PaymentProviderEntry('wayforpay', WayForPayProvider::class, 20))
                ->add(new PaymentProviderEntry('liqpay', LiqPayProvider::class, 30))
                ->add(new PaymentProviderEntry('stripe', StripeProvider::class, 40))
                ->add(new PaymentProviderEntry('paypal', PayPalProvider::class, 50))
                ->add(new PaymentProviderEntry('paddle', PaddleProvider::class, 60));

            if (! $this->app->isProduction()) {
                $providers->add(new PaymentProviderEntry('test', TestProvider::class, 900));
            }

            foreach ((array) config('hata.payments.providers') as $class) {
                $providers->add($class);
            }

            return $providers;
        });
        $this->app->singleton(Outbox::class);
        // both know something of the letter being sent
        $this->app->singleton(MailPause::class);
        $this->app->singleton(HoldLetter::class);
        $this->app->singleton(GlobalFields::class);
        // Keeps the values it resolved for the rest of the request.
        $this->app->scoped(GlobalFieldValues::class);
        $this->app->singleton(Trackers::class, function (): Trackers {
            $trackers = new Trackers;

            foreach (BuiltInTrackers::all() as $tracker) {
                $trackers->add($tracker);
            }

            return $trackers;
        });
        // built once every provider has booted (`boot()`), never here: see `Panels`
        $this->app->singleton(Panels::class);
        $this->app->scoped(CurrentPanel::class);
        $this->app->scoped(WidgetVisibility::class);
        $this->app->singleton(Pages::class, function (): Pages {
            // The content types first, so a page keyed like one (`pages`, `tags`) meets its permission group and is refused.
            $this->app->make(ContentTypes::class);
            $pages = new Pages($this->app->make(PermissionRegistry::class));

            // Hata's own clusters and pages first, so a site's page cannot take their keys
            $pages->addOwnCluster(MaintenanceCluster::class);
            $pages->addOwnCluster(SecurityCluster::class);
            $pages->addOwnCluster(SettingsCluster::class);
            $pages->addOwnCluster(AccountCluster::class);
            $pages->addOwnCluster(BlocksCluster::class);

            // Bound before any page is made: a page that reads the resources while it registers (its table(),
            // filters(), recordActions() or permission()) builds them, and a resource in a cluster (All blocks, always
            // registered) asks for this registry, which then is this one, not a second build that recurses forever.
            $this->app->instance(Pages::class, $pages);

            foreach (self::OWN_PAGES as $class) {
                $pages->addOwn($class);
            }

            // the account's Profile page: Hata's, or a site's subclass of it (`hata.account.profile_page`)
            $pages->addOwn(self::profilePageClass());

            /** @var list<class-string<Page>> $classes a config cache built before the key existed has none */
            $classes = config('hata.pages') ?? [];

            foreach ($classes as $class) {
                $pages->add($class);
            }

            return $pages;
        });
        $this->app->singleton(TableColumns::class);
        $this->app->singleton(TableFilters::class);
        $this->app->singleton(TableTabs::class);
        $this->app->singleton(ActionRegistries::class);
        $this->app->singleton(FormCards::class);
        $this->app->singleton(FormExtensions::class);
        $this->app->singleton(PageWidgets::class);
        $this->app->singleton(ThemeRepository::class);
        // Keeps the Flux icons it has drawn into SVG for a toast, for the life of the process.
        $this->app->singleton(ToastDelivery::class);
        $this->app->singleton(SentNotifications::class);
        $this->app->scoped(BellRefresh::class);
        $this->app->scoped(Themes::class);
        $this->app->scoped(ThemeViews::class);
        $this->app->scoped(AuthPage::class);
        $this->app->bindIf(BotCheck::class, Turnstile::class);
        $this->app->scoped(HataVite::class, fn ($app): HataVite => HataAssets::makeVite(
            $app->bound('hata.hot_file') ? $app->make('hata.hot_file') : Hata::path('hot'),
        ));

        $this->app->scoped(PageMeta::class);
        $this->app->scoped(FormAddresses::class);
        $this->app->scoped(ClusterNavigation::class);
        $this->app->scoped(HomePage::class);
        $this->app->scoped(PublicRecords::class);
        $this->app->scoped(BlockContext::class);
        $this->app->scoped(Blocks::class);
        $this->app->scoped(BlockPositions::class);
        $this->app->scoped(MediaLookup::class);
        // Keeps the sanitizers it builds, one per set of editor buttons, for the rest of the request.
        $this->app->scoped(BodySanitizer::class);

        $this->registerLocalizedRoutes();
        $this->registerThemeErrorPages();
        $this->registerFluxOverrides();
        $this->registerMorphMap();

        $this->app->register(ContentServiceProvider::class);
        $this->app->register(ResourcesServiceProvider::class);
        $this->app->register(FortifyServiceProvider::class);
    }

    /**
     * Declare the site setting keys Hata itself stores.
     */
    private function defineSettings(): void
    {
        $settings = $this->app->make(SiteSettings::class);

        // General
        $settings->define('site_name', 'app.name');
        $settings->define('site_names', 'hata.seo.site_names', 'array');
        $settings->define('default_locale', 'app.locale');
        $settings->define('timezone', 'hata.panel.timezone');
        $settings->define('registration_enabled', 'hata.panel.registration_enabled', 'bool');
        $settings->define('registration_confirms_email', 'hata.panel.registration_confirms_email', 'bool');
        $settings->define('default_role', 'hata.panel.default_role');

        // Mail
        $settings->define('mail_mailer', 'mail.default');
        $settings->define('mail_host', 'mail.mailers.smtp.host');
        $settings->define('mail_port', 'mail.mailers.smtp.port', 'int');
        $settings->define('mail_scheme', 'mail.mailers.smtp.scheme');
        $settings->define('mail_username', 'mail.mailers.smtp.username');
        $settings->define('mail_password', 'mail.mailers.smtp.password', encrypted: true);
        $settings->define('mail_from_address', 'mail.from.address');
        $settings->define('mail_from_name', 'mail.from.name');

        // Forms
        $settings->define('forms_prune', 'hata.forms.prune', 'bool');
        $settings->define('forms_retention_months', 'hata.forms.retention_months', 'int');

        // Security
        $settings->define('security_sign_ups_per_visitor', 'hata.security.sign_ups_per_visitor', 'int');
        $settings->define('security_sign_ups_per_hour', 'hata.security.sign_ups_per_hour', 'int');
        $settings->define('security_resets_per_visitor', 'hata.security.resets_per_visitor', 'int');
        $settings->define('security_resets_per_hour', 'hata.security.resets_per_hour', 'int');
        $settings->define('security_sign_in_failures', 'hata.security.sign_in_failures', 'int');
        $settings->define('security_unconfirmed_days', 'hata.security.unconfirmed_days', 'int');
        $settings->define('security_mails_per_minute', 'hata.security.mails_per_minute', 'int');
        $settings->define('security_turnstile_site_key', 'hata.security.turnstile.site_key');
        $settings->define('security_turnstile_secret', 'hata.security.turnstile.secret', encrypted: true);
        $settings->define(MailPause::SETTING, cast: 'array');
        $settings->define(Blocklist::SETTING, cast: 'array');
        $settings->define(AttackNotice::CHANNELS, cast: 'array');

        // Analytics
        $settings->define('analytics_google', 'hata.analytics.google');
        $settings->define('analytics_gtm', 'hata.analytics.gtm');
        $settings->define('analytics_meta', 'hata.analytics.meta');
        $settings->define('analytics_consent', 'hata.analytics.consent', 'bool');
        $settings->define('analytics_consent_text', 'hata.analytics.consent_text', 'array');
        $settings->define('analytics_privacy_link', 'hata.analytics.privacy_link', 'array');

        // Logo
        $settings->define('logo_light', 'hata.panel.logo.light', 'int');
        $settings->define('logo_dark', 'hata.panel.logo.dark', 'int');
        $settings->define('logo_hide_name', 'hata.panel.logo.hide_name', 'bool');

        // Sign-in pages
        $settings->define('auth_layout', 'hata.panel.auth.layout');
        $settings->define('auth_image', 'hata.panel.auth.image', 'int');
        $settings->define('auth_heading', 'hata.panel.auth.heading', 'array');
        $settings->define('auth_text', 'hata.panel.auth.text', 'array');

        // Colors
        $settings->define('color_scheme', 'hata.panel.colors.scheme');
        $settings->define('color_accent', 'hata.panel.colors.accent');
        $settings->define('color_gray', 'hata.panel.colors.gray');
        $settings->define('color_tint_sidebar', 'hata.panel.colors.tint_sidebar', 'bool');

        // Media: optimization and limits
        $settings->define('media_optimize', 'hata.media.optimize.enabled', 'bool');
        $settings->define('media_max_side', 'hata.media.optimize.max_side', 'int');
        $settings->define('media_quality', 'hata.media.optimize.quality', 'int');
        $settings->define('media_format', 'hata.media.optimize.format');
        $settings->define('media_strip_exif', 'hata.media.optimize.strip_exif', 'bool');
        $settings->define('media_client_resize', 'hata.media.optimize.client_resize', 'bool');
        $settings->define('media_keep_originals', 'hata.media.optimize.keep_originals', 'bool');
        $settings->define('media_max_image_mb', 'hata.media.limits.image_mb', 'int');
        $settings->define('media_max_document_mb', 'hata.media.limits.document_mb', 'int');

        // Media: storage
        $settings->define('media_storage', 'hata.media.disk');
        $settings->define('media_s3_endpoint', 'filesystems.disks.s3.endpoint');
        $settings->define('media_s3_region', 'filesystems.disks.s3.region');
        $settings->define('media_s3_bucket', 'filesystems.disks.s3.bucket');
        $settings->define('media_s3_key', 'filesystems.disks.s3.key');
        $settings->define('media_s3_secret', 'filesystems.disks.s3.secret', encrypted: true);
        $settings->define('media_s3_path_style', 'filesystems.disks.s3.use_path_style_endpoint', 'bool');
        $settings->define('media_s3_public_url', 'filesystems.disks.s3.url');
        $settings->define('media_s3_prefix', 'filesystems.disks.s3.root');

        // The sitemap: when a setting it reads was last stored or removed (no config path)
        $settings->define(Sitemap::CHANGED_SETTING, cast: 'int');

        // Media: probe results the app keeps for itself (no config path)
        $settings->define('media_direct_state');
        $settings->define('media_direct_url');
        $settings->define('media_direct_checked_at');
        $settings->define('media_direct_attempted_at');
        $settings->define('media_direct_attempted_url');

        // Content
        $settings->define('content_locales', 'hata.content.locales');
        $settings->define('content_default_locale', 'hata.content.default_locale');
        $settings->define('content_prefix_default', 'hata.content.prefix_default', 'bool');
        $settings->define('content_disabled_types', 'hata.content.disabled_types');

        // The features switched away from their defaults
        $settings->define(SiteFeatures::SETTING, 'hata.features', 'array');

        // Search and sharing
        $settings->define('site_description', 'hata.seo.description', 'array');
        $settings->define('og_image', 'hata.seo.image', 'int');

        // Themes: the active theme's key, read by Themes itself (no config path)
        $settings->define(Themes::SETTING);
    }

    public function boot(): void
    {
        $this->keepSettingsOutOfTheConfigCache();
        $this->app->make(SiteSettings::class)->apply();
        $this->configureQueue();
        $this->configureMedia();
        $this->configureTranslations();
        $this->configureAuthorization();
        $this->configureViews();
        $this->configureAssets();
        $this->configureMiddleware();
        $this->configureRoutes();

        // Once every provider has booted, the panels register the resources and pages they list, so a public request
        // or a job knows them too (with cached routes as well); code only, once per application instance.
        $this->app->booted(fn () => $this->app->make(Panels::class)->all());
        $this->app->booted(fn () => HoldLetter::listen($this->app->make('events')));

        $this->loadMigrationsFrom(Hata::path('database/migrations'));

        $this->commands([
            AdminRegistriesCommand::class,
            CheckContentAddresses::class,
            ReindexContentSearch::class,
            ReindexResourceSearch::class,
            CreateAdmin::class,
            CheckPayments::class,
            DeliverDue::class,
            InstallCommand::class,
            LinkThemes::class,
            MakeAction::class,
            MakeContentType::class,
            MakeHomeType::class,
            MakeWidget::class,
            MakeCluster::class,
            MakeChannel::class,
            MakeMailLayout::class,
            MakePage::class,
            MakePaymentProvider::class,
            MakePanel::class,
            MakeRelationManager::class,
            MakeResource::class,
            MakeTheme::class,
            MoveMediaDisk::class,
            OptimizeMedia::class,
            PruneExportsCommand::class,
            PruneNotificationsCommand::class,
            PruneFormMessages::class,
            PruneMediaDeletions::class,
            PauseMail::class,
            UnblockAddress::class,
            PruneSecurityEvents::class,
            PruneUnconfirmedUsers::class,
            ReleaseMail::class,
            ResumeMail::class,
            ResourcesPathsCommand::class,
            ResourcesPruneTrashCommand::class,
            SyncPermissions::class,
        ]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('hata:media-prune-deleted')->daily();
            $schedule->command('hata:resources-prune-trash')->daily();
            $schedule->command('hata:notifications-prune')->daily();
            $schedule->command('hata:exports-prune')->daily();
            $schedule->command('hata:forms-prune')->daily();
            $schedule->command('hata:security-prune')->daily();
            $schedule->command('hata:users-prune-unconfirmed')->daily();
            // one server a minute, so all of them share `mails_per_minute` (with a cache they share)
            // before the deliveries: it makes due those that waited for the mail
            $schedule->command('hata:mail-release')->everyMinute()->withoutOverlapping(5)->onOneServer();
            // the lock of a killed run ends after five minutes; the default is a day
            $schedule->command('hata:deliver')->everyMinute()->withoutOverlapping(5);
            // longer than a run may take (`PaymentsCheck`)
            $schedule->command('hata:payments-check')->everyFiveMinutes()->withoutOverlapping(10);
        });

        // A Livewire component on a public page keeps the page's content language on its update requests.
        Livewire::addPersistentMiddleware(SetContentLocale::class);
        // A component of a panel's page stays in the panel on its update requests (before the replaced page's check,
        // so that check reads the panel's records); `InteractsWithPanel` does the same for the engine's components.
        Livewire::addPersistentMiddleware(ServePanel::class);
        // A resource's replaced page keeps its resource's permission check on its update requests.
        Livewire::addPersistentMiddleware(AuthorizeResourcePage::class);
        // A component on the page of a feature stops answering once the feature is switched off.
        Livewire::addPersistentMiddleware(EnsureFeatureIsActive::class);
        // A page behind `password.confirm` (the account's Security) asks for the confirmation on its update requests too.
        Livewire::addPersistentMiddleware(RequirePassword::class);
        // An account or panel page left open stops answering once the address was changed to one not confirmed yet.
        Livewire::addPersistentMiddleware(EnsureEmailIsVerified::class);
        // The browser calls only the actions of Hata's engine components (pages, resource screens, widgets), never their declaration or records (`BrowserCalls`).
        before('call', fn (mixed $component, mixed $method) => BrowserCalls::guard($component, $method));
        // A Hata page's own `save()` of its form runs only through the form's Save (`Page::guardFormSave()`).
        before('call', function (mixed $component, mixed $method): void {
            if ($method === 'save' && $component instanceof Page) {
                $component->guardFormSave();
            }
        });
        // A screen's header and footer widgets its view did not draw go into its root element (`HasPageWidgets`).
        on('render', fn (mixed $component) => PageWidgetsFallback::listen($component));
        // The toasts sent during an update request go to the browser once, as one `hata-notify` (`ToastDelivery`).
        on('response', fn (): Closure => fn (array $payload): array => $this->app->make(ToastDelivery::class)->intoLivewireResponse(
            $payload,
            is_array($components = request()->input('components')) ? $components : null,
        ));

        if ($this->app->runningUnitTests()) {
            (new LivewireAssertions)->register();
            (new TestsActions)->register();
        }
    }

    /**
     * Hata's own sidebar sections, in the order and with the permissions the sidebar always had. The admin-only
     * items need `admin.access` as well, as the whole admin part of the sidebar did; the content types come from
     * `ContentServiceProvider`.
     */
    private function registerAdminMenu(): void
    {
        $menu = $this->app->make(AdminMenu::class);
        $admin = fn (?string $permission = null): Closure => fn (HataUser $user): bool => Gate::forUser($user)->allows('admin.access')
            && ($permission === null || Gate::forUser($user)->allows($permission));

        $menu->group('platform', 'hata::navigation.platform', 10)
            ->group('content', 'hata::navigation.content', 100, collapsible: true)
            ->group('forms', 'hata::navigation.forms', 150, collapsible: true)
            ->group('messaging', 'hata::navigation.messaging', 160, collapsible: true)
            ->group('payments', 'hata::navigation.payments', 155, collapsible: true)
            ->group('administration', 'hata::navigation.administration', 200, collapsible: true)
            ->group('account', 'hata::navigation.account', 300)
            ->add(new AdminMenuItem('dashboard', 'hata::navigation.dashboard', 'home', 'admin.dashboard', $admin(), 'platform'))
            ->add(new AdminMenuItem('forms', 'hata::navigation.forms', 'clipboard-document-list', 'admin.forms.index', $admin('forms.view'), 'forms', 10, 'admin.forms.*'))
            ->add(new AdminMenuItem('form-messages', 'hata::navigation.form_messages', 'inbox', 'admin.form-messages.index', $admin('form-messages.view'), 'forms', 20, 'admin.form-messages.*', badge: fn (): ?int => $this->app->make(Messages::class)->newCount()))
            ->add(new AdminMenuItem('payments', 'hata::navigation.payments', 'banknotes', 'admin.payments.index', $admin('payments.view'), 'payments', 10, 'admin.payments.*'))
            ->add(new AdminMenuItem('payment-gateways', 'hata::navigation.payment_gateways', 'credit-card', 'admin.payment-gateways.index', $admin('payment-gateways.view'), 'payments', 20, 'admin.payment-gateways.*'))
            // nothing to show while the site and its packages declare no message
            ->add(new AdminMenuItem('outgoing-messages', 'hata::navigation.outgoing_messages', 'envelope', 'admin.outgoing-messages.index', fn (HataUser $user): bool => $admin('outgoing-messages.view')($user) && Hata::outbox()->all() !== [], 'messaging', 10, 'admin.outgoing-messages.*'))
            ->add(new AdminMenuItem('channels', 'hata::navigation.channels', 'paper-airplane', 'admin.channels.index', $admin('channels.view'), 'messaging', 20, 'admin.channels.*'))
            ->add(new AdminMenuItem('users', 'hata::navigation.users', 'users', 'admin.users.index', $admin('users.view'), 'administration', 10, 'admin.users.*'))
            ->add(new AdminMenuItem('roles', 'hata::navigation.roles', 'shield-check', 'admin.roles.index', $admin('roles.view'), 'administration', 20, 'admin.roles.*'))
            ->add(new AdminMenuItem('redirects', 'hata::navigation.redirects', 'arrow-uturn-right', 'admin.redirects.index', $admin('redirects.view'), 'administration', 25, 'admin.redirects.*'))
            ->add(new AdminMenuItem('profile', 'hata::navigation.my_profile', 'user-circle', 'account.profile', null, 'account', 10, 'account.*'));
    }

    /**
     * Hata's own top bar item: the link to the public site.
     */
    private function registerAdminTopbar(): void
    {
        $this->app->make(AdminTopbar::class)
            ->add(TopbarItem::link('view-site', 'hata::navigation.view_site', 'arrow-top-right-on-square', route: 'home', newTab: true, order: 100, localized: true));
    }

    /**
     * Hata's own dashboard widgets: recent changes for a user who may list at least one active content type (block
     * types included: editing a footer is a change), the content counts for one who may list a routable type.
     */
    private function registerDashboardWidgets(): void
    {
        // A namespaced name skips Livewire's explicit registrations, so the classes are answered as missing components.
        $classes = [
            'hata::admin.widgets.content' => ContentWidget::class,
            'hata::admin.widgets.recent-changes' => RecentChangesWidget::class,
        ];
        Livewire::resolveMissingComponent(fn (string $name): ?string => $classes[$name] ?? null);

        $this->app->make(DashboardWidgets::class)
            ->add(new DashboardWidget('content', 'hata::admin.widgets.content', ContentWidget::mayViewAnyRoutableType(...), 'full', ContentWidget::getSort()))
            ->add(new DashboardWidget('recent-changes', 'hata::admin.widgets.recent-changes', ContentWidget::mayViewAnyType(...), 'full', RecentChangesWidget::getSort()));
    }

    /**
     * Hata's own list columns of the content lists (the users list's are `UserResource::table()`, a content type's own
     * are `ContentType::table()`, its terms' and records' `ContentServiceProvider`'s): the state (order 18, a type
     * with the `publication` part, outside the trash) and the day a trashed record goes for good (order 60), read
     * from the row; All blocks adds the type, the position, the author and the date.
     */
    private function registerListColumns(): void
    {
        $views = 'hata::partials.admin.lists.columns.content.';

        $this->app->make(TableColumns::class)->on('content.*')
            ->add(new TableColumn('status', 'hata::content.list.columns.status', $views.'status', visibleIn: fn (ListContext $context): bool => ! $context->isTrash() && $context->supports('publication'), order: 18, visibleFrom: 'md'))
            ->add(new TableColumn('removal', 'hata::content.list.columns.removal', $views.'removal', visibleIn: fn (ListContext $context): bool => $context->isTrash(), order: 60, visibleFrom: 'lg'));

        // All blocks (`BlocksResource`), after the title: a block's type (its label from the registry, no query) while
        // the list holds several types, and its position, read with the rows (a subquery, no query of its own).
        $this->app->make(TableColumns::class)->on('content.@blocks')
            ->add(new TableColumn('type', 'hata::blocks.list.columns.type', $views.'type', visibleIn: fn (ListContext $context): bool => count($context->types) > 1, order: 12, visibleFrom: 'md'))
            ->add(new TableColumn('author', 'hata::content.list.columns.author', $views.'author', visibleIn: fn (ListContext $context): bool => $context->supports('author'), order: 40, visibleFrom: 'lg'))
            ->add(new TableColumn(
                'date',
                'hata::content.list.columns.date',
                $views.'date',
                sort: fn ($query, string $direction) => $query->orderByRaw($direction === 'asc' ? 'coalesce(published_at, created_at) asc' : 'coalesce(published_at, created_at) desc'),
                visibleIn: fn (ListContext $context): bool => ! $context->isTrash(),
                order: 50,
                visibleFrom: 'lg',
            ))
            ->add(new TableColumn(
                'position',
                'hata::blocks.placement.position',
                $views.'position',
                with: fn (Builder $query) => $query->addSelect(['block_position' => BlockPlacement::query()
                    ->select('position')
                    ->whereColumn('block_placements.entry_group_id', 'entries.entry_group_id')
                    ->limit(1)]),
                order: 14,
            ));
    }

    /**
     * Hata's own sections of the site settings page; all registered here.
     */

    /**
     * Hata's models stored in a `*_type` column (`media_usages.usable_type`) get short names, so the database never
     * holds a `Hata\…` class name. Not enforced: the host's own polymorphic models keep their class names.
     */
    private function registerMorphMap(): void
    {
        Relation::morphMap([
            'entry' => Entry::class,
            'entry_group' => EntryGroup::class,
            'setting' => Setting::class,
            'inbox_form' => InboxForm::class,
            'inbox_message' => InboxMessage::class,
            'channel_connection' => ChannelConnection::class,
            'channel_delivery' => ChannelDelivery::class,
            'outgoing_message' => OutgoingSetting::class,
            'payment_gateway' => PaymentGateway::class,
            'payment' => Payment::class,
            'url_redirect' => UrlRedirect::class,
            'security_event' => SecurityEvent::class,
        ]);
    }

    /**
     * Gives spatie/laravel-permission its whole default config when the site has not published one (or only part of
     * it). Spatie's own provider merges its file one level deep, so a host `permission` array that holds just
     * `models.role` (which Hata sets below) would hide spatie's other `models` and every other key, and the
     * PermissionRegistrar would fail to build. Merging here, in register(), is independent of provider order: if
     * spatie registered first, its defaults are already there and this changes nothing. Keys the host sets win.
     */
    private function mergeSpatiePermissionDefaults(): void
    {
        $config = $this->app->make('config');

        if ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached() && $config->has('permission.models.permission')) {
            return;
        }

        $path = InstalledVersions::getInstallPath('spatie/laravel-permission');

        if ($path === null || ! is_file($file = $path.'/config/permission.php')) {
            return;
        }

        $config->set('permission', array_replace_recursive(require $file, (array) $config->get('permission', [])));
    }

    /**
     * The settings of Laravel's own packages that Hata depends on, set at runtime so the host's config files need no
     * edits: Fortify's features, views and home, and spatie's role model.
     */
    private function configurePackages(): void
    {
        config([
            'permission.models.role' => Role::class,
            'fortify.home' => '/dashboard',
            'fortify.views' => true,
            'fortify.lowercase_usernames' => true,
            // EnsureRegistrationIsEnabled answers 404 on the registration routes while registration is turned off
            // in the site settings (panel.registration_enabled). GuardGuestForms holds back floods (hata.security),
            // and HoldUnconfirmedUsers keeps two-factor and passkeys from who has yet to confirm the email.
            'fortify.middleware' => ['web', EnsureRegistrationIsEnabled::class, GuardGuestForms::class, HoldUnconfirmedUsers::class],
            'fortify.limiters' => [
                'login' => 'login',
                'two-factor' => 'two-factor',
                'passkeys' => 'passkeys',
            ],
            'fortify.features' => [
                // Always registered; EnsureRegistrationIsEnabled hides it while it's turned off.
                Features::registration(),
                Features::resetPasswords(),
                // Always registered; `IsHataUser::hasVerifiedEmail()` decides who is asked.
                Features::emailVerification(),
                Features::twoFactorAuthentication([
                    'confirm' => true,
                    'confirmPassword' => true,
                ]),
                Features::passkeys([
                    'confirmPassword' => true,
                ]),
            ],
        ]);
    }

    /**
     * `Route::localized(fn () => ...)` registers public routes twice: as they are (the default content language) and
     * under `/{locale}` with the names prefixed `localized.`. The prefix matches any code and any valid variant of the
     * language catalogue, which is code, so the routes never depend on the site settings and can be cached;
     * RedirectToLanguagePrefix sends an address to the prefix its language should have, and SetContentLocale decides
     * per request whether that language is on.
     */
    private function registerLocalizedRoutes(): void
    {
        Route::macro('localized', function (Closure $routes): void {
            // The prefixed copy first: a wildcard route of the default language ("{slug}/{child}") would
            // otherwise take "/de/about" for itself.
            Route::middleware([RedirectOldAddresses::class, RedirectToLanguagePrefix::class, SetContentLocale::class])
                ->prefix('{locale}')
                ->name(ContentLocales::ROUTE_PREFIX)
                ->where(['locale' => app(LanguageCatalog::class)->pattern()])
                ->group($routes);

            Route::middleware([RedirectOldAddresses::class, RedirectToLanguagePrefix::class, SetContentLocale::class])->group($routes);
        });
    }

    /**
     * Public error pages drawn with the theme in use (ThemeErrorPages decides when). A renderer on the exception
     * handler, so it answers a 404 thrown before the session as well as after it. Renderers run in the order they
     * were registered, so a site's own renderer registered before it still answers first.
     */
    private function registerThemeErrorPages(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if ($handler instanceof Handler) {
                // before the error page: an old address with a redirect is not an error
                $handler->renderable(fn (NotFoundHttpException $e, Request $request): ?Response => app(AnswerMisses::class)->answer($request));
                $handler->renderable(fn (Throwable $e, Request $request): ?Response => ThemeErrorPages::render($e, $request));
            }
        });
    }

    /**
     * Hata's versions of a few Flux components (`resources/views/flux`). Blade looks a `flux:` component up in the
     * paths of that prefix in the order they were added, and Flux adds its own at boot, so these are added as soon
     * as the compiler exists, before any provider boots.
     */
    private function registerFluxOverrides(): void
    {
        $this->callAfterResolving(BladeCompiler::class, function (BladeCompiler $blade): void {
            $blade->anonymousComponentPath(Hata::path('resources/views/flux'), 'flux');
        });
    }

    /**
     * While `config:cache` or `optimize` runs, the stored site settings are not applied, so the fresh application
     * Laravel boots to collect the config holds the `.env`-level values only (see
     * SiteSettings::buildingConfigCache()). The console's events carry the resolved command name, however it
     * was typed or called.
     */
    private function keepSettingsOutOfTheConfigCache(): void
    {
        Event::listen(function (CommandStarting $event): void {
            if (in_array($event->command, self::CONFIG_CACHE_COMMANDS, true)) {
                SiteSettings::suspend();
            }
        });

        Event::listen(function (CommandFinished $event): void {
            if (in_array($event->command, self::CONFIG_CACHE_COMMANDS, true)) {
                SiteSettings::resume();
            }
        });
    }

    /**
     * Re-apply the site settings before every queued job. A worker boots once, but the settings live in the database
     * and change while it runs; `stored()` reads a cache that saving clears, and `apply()` first restores the config
     * values of settings applied earlier, so a removed setting falls back to `.env` here too. Jobs on the `sync`
     * connection run inside the current request, which applied the settings at boot; re-applying there would write
     * the site default back into `app.locale` after `SetLocale` set the user's language. The storage link check is
     * forgotten too, so a worker does not keep answering "linked" after the link went away.
     */
    private function configureQueue(): void
    {
        Queue::before(function (JobProcessing $event): void {
            if ($event->connectionName === 'sync') {
                return;
            }

            $this->app->make(SiteSettings::class)->apply();
            $this->app->make(DirectServing::class)->refresh();
            // a role changed since the worker started
            $this->app->make(PermissionRegistrar::class)->clearPermissionsCollection();
            Mail::forgetMailers();
        });
    }

    /**
     * Pick the image driver and let Livewire accept the largest media file.
     */
    private function configureMedia(): void
    {
        config([
            'images.default' => extension_loaded('imagick') ? 'imagick' : 'gd',
            'livewire.temporary_file_upload.rules' => [
                'required',
                'file',
                'max:'.(max((int) config('hata.media.limits.image_mb'), (int) config('hata.media.limits.document_mb')) * 1024),
            ],
        ]);
    }

    /**
     * Let super admins pass every authorization check. Returning null for everyone else lets the regular permission
     * checks decide. The user model lives in the host, where Laravel would not guess Hata's policy for it, and where
     * a policy Laravel does guess (`App\Policies\UserPolicy`) would otherwise win over a match by interface: so the
     * configured class gets an exact mapping, and the interface stays as the fallback for a class configured later.
     * Neither throws, so a host that has not added the trait yet (before `hata:install`) still boots.
     */
    private function configureAuthorization(): void
    {
        $model = config('auth.providers.users.model');

        if (is_string($model) && is_subclass_of($model, HataUser::class)) {
            Gate::policy($model, UserPolicy::class);
        }

        Gate::policy(HataUser::class, UserPolicy::class);

        // first: the entries of a type that never removes records (the home page's) are refused to everyone, before the
        // super admin passes everything (in memory: the type from the registry)
        Gate::before(
            fn (mixed $user, string $ability, array $arguments): ?bool => in_array($ability, ['delete', 'forceDelete', 'restore'], true)
                && ($arguments[0] ?? null) instanceof Entry
                && app(ContentTypes::class)->find((string) $arguments[0]->type)?->removesRecords() === false ? false : null,
        );

        Gate::before(
            fn (mixed $user): ?bool => $user instanceof HataUser && $user->isSuperAdmin() ? true : null,
        );

        // whether the user may enter a panel: its provider's canAccess() (a super admin passes through the before above)
        Gate::define('hata.panel', fn (HataUser $user, Panel $panel): bool => $panel->provider()->canAccess($user));
    }

    /**
     * Laravel reads its own groups by their global names (`validation.required`, `auth.failed`, the password
     * broker and pagination lines), so Hata's lines for them (`resources/lang-framework`) cannot sit under the
     * `hata` namespace. They are inserted into the loader's paths between the framework's English and the site's
     * `lang/`, so a site's own file (lang:publish, laravel-lang) always wins over Hata, and Hata over Laravel.
     */
    private function registerFrameworkTranslations(): void
    {
        $this->app->extend('translation.loader', function ($loader, Application $app) {
            if (! $loader instanceof FileLoader) {
                return $loader;
            }

            $paths = $loader->paths();
            $sitePath = array_search($app->langPath(), $paths, true);
            array_splice($paths, is_int($sitePath) ? $sitePath : count($paths), 0, [Hata::path('resources/lang-framework')]);

            $extended = new FileLoader($app->make('files'), $paths);

            foreach ($loader->jsonPaths() as $jsonPath) {
                $extended->addJsonPath($jsonPath);
            }

            foreach ($loader->namespaces() as $namespace => $hint) {
                $extended->addNamespace($namespace, $hint);
            }

            return $extended;
        });
    }

    /**
     * The package's translations, and the literal strings that vendor packages pass to __().
     */
    private function configureTranslations(): void
    {
        $this->loadTranslationsFrom(Hata::path('resources/lang'), 'hata');

        Lang::handleMissingKeysUsing(
            fn (string $key, array $replace, ?string $locale): ?string => VendorTranslations::translate($key, $replace, $locale),
        );
    }

    private function forgetCompiledViewPaths(): void
    {
        if ($this->app->version() !== '13.50.0') {
            return;
        }

        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade): void {
            (new ReflectionProperty($blade, 'compiledPaths'))->setValue($blade, new ForgetfulPaths);
        });
    }

    /**
     * Everything is under `hata`, so nothing is added to the host's own view paths, anonymous component paths or
     * Livewire locations, and no unprefixed component name (welcome, layouts.app) can ever resolve to Hata:
     *
     * - views `hata::…` (`resources/views`; a site overrides one in `resources/views/vendor/hata`);
     * - anonymous Blade components `<x-hata::…>`, which Blade finds as the views `hata::components.…`;
     * - the layouts as components, `<x-hata::layouts.app>`: each is an alias of the view of the same name (LAYOUTS),
     *   so a site's override of the view is the component too;
     * - Livewire SFC pages and components `hata::…` (`resources/views/livewire`). The namespace is set on Livewire's
     *   finder directly: Livewire only (re)writes the namespaces listed in its `component_namespaces` config, which
     *   holds no `hata`, so the provider order does not matter. Full pages name their layout (`hata::layouts.app`).
     */
    private function configureViews(): void
    {
        $this->loadViewsFrom(Hata::path('resources/views'), 'hata');

        $this->callAfterResolving(BladeCompiler::class, function (BladeCompiler $blade): void {
            foreach (self::LAYOUTS as $layout) {
                $blade->component("hata::layouts.{$layout}", "hata::layouts.{$layout}");
            }
        });

        Livewire::addNamespace('hata', viewPath: Hata::path('resources/views/livewire'));
    }

    /**
     * The built admin and site assets are static files: published to `public/vendor/hata`, which Laravel's skeleton
     * refreshes on every `composer update` through the `laravel-assets` tag. Tags come from Hata's own Vite instance.
     */
    private function configureAssets(): void
    {
        $this->publishes([Hata::path('config/hata.php') => config_path('hata.php')], 'hata-config');

        $this->publishes(
            [Hata::path('dist') => public_path(HataAssets::DIRECTORY)],
            ['laravel-assets', 'hata-assets'],
        );

        Blade::directive('hataAssets', fn (string $entries): string => '<?php echo \\'.HataAssets::class."::tags({$entries}); ?>");
        Blade::directive('hataHead', fn (): string => "<?php echo view('hata::partials.site.head')->render(); ?>");
        Blade::directive('hataLanguages', fn (string $classes): string => "<?php echo view('hata::partials.site.language-switcher', ['classes' => ".(trim($classes) === '' ? '[]' : $classes).'])->render(); ?>');
        Blade::directive('hataConsent', fn (string $class): string => "<?php echo view('hata::partials.site.consent-link', ['class' => ".(trim($class) === '' ? "''" : $class).'])->render(); ?>');
        Blade::directive('hataBlocks', fn (string $position): string => '<?php echo app(\\'.Blocks::class."::class)->render({$position}); ?>");
        Blade::directive('hataBuilder', fn (string $arguments): string => '<?php echo app(\\'.BuilderBlocks::class."::class)->render({$arguments}); ?>");
        Blade::if('hataFeature', fn (string $key): bool => Hata::features()->active($key));
        Blade::directive('hataAuthHead', fn (): string => "<?php echo view('hata::partials.auth-head', ['title' => \$title ?? null, 'layers' => true])->render(); ?>");
        Blade::directive('hataAuthScripts', fn (): string => "<?php echo view('hata::partials.auth-scripts')->render(); ?>");
        Blade::directive('hataBotCheck', fn (string $key): string => '<?php echo app(\\'.FormAddresses::class."::class)->botCheck({$key})->toHtml(); ?>");
        Blade::directive('hataFormRecord', fn (string $record): string => '<?php echo \\'.MessageSubject::class."::field({$record})->toHtml(); ?>");
        Blade::directive('hataFonts', fn (): string => '<?php echo \\'.HataAssets::class.'::fonts(); ?>');
    }

    /**
     * `SetLocale` runs on the whole `web` group; `RedirectToLanguagePrefix` and then `LookUpContent` before the
     * session starts (routes/web.php), so a prefix redirect looks up nothing but an old address (`RedirectOldAddresses`). What a public form sends is stored as it
     * was typed, and a payment service signs what it sends, so Laravel's global trimming and emptying of input leave
     * their addresses alone.
     */
    private function configureMiddleware(): void
    {
        /** @var Kernel $kernel */
        $kernel = $this->app->make(HttpKernel::class);

        Route::aliasMiddleware('hata.feature', EnsureFeatureIsActive::class);

        // After Laravel's TrustProxies, which finds the visitor's own address, and before any session or route.
        $kernel->pushMiddleware(RefuseBlockedAddresses::class);

        // A changed password signs the user's other sessions out, at their next request (Livewire's updates are in the group too).
        $kernel->appendMiddlewareToGroup('web', AuthenticateSession::class);
        $kernel->appendMiddlewareToGroup('web', SetLocale::class);
        $kernel->appendMiddlewareToGroup('web', Impersonating::class);
        $kernel->appendMiddlewareToGroup('web', UseThemeForLivewire::class);

        $asSent = fn (Request $request): bool => $request->is(config('hata.forms.path').'/*', config('hata.payments.path').'/notify/*');
        TrimStrings::skipWhen($asSent);
        ConvertEmptyStringsToNull::skipWhen($asSent);

        $kernel->addToMiddlewarePriorityBefore(StartSession::class, LookUpContent::class);
        $kernel->addToMiddlewarePriorityBefore([StartSession::class, LookUpContent::class], RedirectToLanguagePrefix::class);
        $kernel->addToMiddlewarePriorityBefore(RedirectToLanguagePrefix::class, RedirectOldAddresses::class);
    }

    private function configureRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(Hata::path('routes/web.php'));
    }
}
