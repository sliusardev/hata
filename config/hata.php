<?php

use Hata\Content\Types\Blocks\ContactsBlock;
use Hata\Content\Types\Blocks\MenuBlock;
use Hata\Content\Types\Blocks\SliderBlock;
use Hata\Content\Types\Blocks\TextBlock;
use Hata\Content\Types\CategoriesType;
use Hata\Content\Types\HomeType;
use Hata\Content\Types\PagesType;
use Hata\Content\Types\PostsType;
use Hata\Content\Types\TagsType;
use Hata\Livewire\Account\ProfilePage;
use Hata\Panels\AdminPanelProvider;
use Hata\Resources\RoleResource;
use Hata\Resources\UserResource;
use Hata\Support\PublicSite\Transliterators\Kmu2010Transliterator;

/*
| Hata's settings. Publish with `php artisan vendor:publish --tag=hata-config`;
| keys missing from the published file keep the package's defaults. A list
| (such as content.types) replaces the default list as a whole.
*/

return [

    /*
    | The admin panel: its address, its languages, who may register, how it
    | looks and its first super admin.
    */

    'panel' => [

        /*
        |--------------------------------------------------------------------------
        | Panel Path
        |--------------------------------------------------------------------------
        |
        | The address of the admin panel, one segment of lowercase letters, digits
        | and hyphens (`cp-7f3k`), so the usual `/admin` is not probed by bots. It
        | cannot be a content language code, a language prefix variant (`ua`) or
        | the first segment of another route.
        | Set it in .env as HATA_PANEL_PATH and rebuild the route cache
        | (`php artisan optimize`). Route names stay `admin.*`.
        |
        */

        'path' => env('HATA_PANEL_PATH', 'admin'),

        /*
        |--------------------------------------------------------------------------
        | Interface Languages
        |--------------------------------------------------------------------------
        |
        | Languages of the admin panel and sign-in pages: code => name. Each one
        | needs a hata::* translation (the package ships en and uk; add another in
        | lang/vendor/hata/<code>/). Not the content languages (see below).
        |
        */

        'interface_locales' => [
            'en' => 'English',
            'uk' => 'Українська',
        ],

        /*
        |--------------------------------------------------------------------------
        | Public Registration
        |--------------------------------------------------------------------------
        |
        | When enabled, visitors can create an account. New accounts receive the
        | default role below (none by default). Values stored in the site settings
        | (admin panel) override the ones from .env.
        |
        */

        'registration_enabled' => (bool) env('HATA_REGISTRATION_ENABLED', false),

        /*
        |--------------------------------------------------------------------------
        | Confirmed Email Of Registered Users
        |--------------------------------------------------------------------------
        |
        | When on, whoever signs up gets a letter and enters only after following
        | its link, so the site must be able to send mail. Asked of accounts made
        | while it is on; nobody else, before or after, is ever locked out.
        |
        */

        'registration_confirms_email' => false,

        /*
        |--------------------------------------------------------------------------
        | Default Role Of Registered Users
        |--------------------------------------------------------------------------
        |
        | Name of the role given to users who register themselves. Null means no
        | role. Like the options above, it can be changed in the site settings.
        |
        */

        'default_role' => env('HATA_DEFAULT_ROLE'),

        /*
        |--------------------------------------------------------------------------
        | Display Timezone
        |--------------------------------------------------------------------------
        |
        | Dates are stored in app.timezone (UTC) and shown in this timezone.
        |
        */

        'timezone' => env('HATA_TIMEZONE', 'UTC'),

        /*
        |--------------------------------------------------------------------------
        | Color Scheme
        |--------------------------------------------------------------------------
        |
        | Colors of the admin panel and the sign-in pages, set in the site settings.
        | See Hata\Support\ColorScheme\ColorScheme.
        |
        */

        'colors' => [
            // A ColorScheme::PRESETS key or "custom" (uses accent and gray below).
            'scheme' => env('HATA_COLOR_SCHEME', 'neutral'),
            'accent' => null,
            'gray' => 'neutral',
            'tint_sidebar' => true,
        ],

        /*
        |--------------------------------------------------------------------------
        | Site Logo
        |--------------------------------------------------------------------------
        |
        | Ids of the media library files chosen as the light and dark theme logos
        | in the site settings. Null means the default Hata mark. With hide_name
        | the panel shows such a logo alone, without the name beside it.
        |
        */

        'logo' => [
            'light' => null,
            'dark' => null,
            'hide_name' => false,
        ],

        /*
        |--------------------------------------------------------------------------
        | Sign-in Pages
        |--------------------------------------------------------------------------
        |
        | The frame around the forms of the six sign-in pages: `layout` is
        | 'simple', 'card' or 'split'; `image` a media library id; `heading` and
        | `text` (shown by 'split') a text per language code. All are set in the
        | site settings, and a theme with an auth.blade.php draws its own frame.
        |
        */

        'auth' => [
            'layout' => 'simple',
            'image' => null,
            'heading' => null,
            'text' => null,
        ],

        /*
        |--------------------------------------------------------------------------
        | Content Width And Alignment
        |--------------------------------------------------------------------------
        |
        | The central area of every admin page (its header, table or form; not
        | the sidebar). `max_content_width`: 'full' or one of '3xl', '4xl',
        | '5xl', '6xl', '7xl', 'screen-2xl'; null keeps each page's own width (a
        | list full, a two-column form 6xl, a one-column form 3xl).
        | `content_alignment`: 'left' or 'center'. A resource, a content type or
        | a page may set its own with maxContentWidth() and contentAlignment().
        | The header's toggle switches left, center and full in the browser.
        |
        */

        'max_content_width' => null,

        'content_alignment' => 'left',

        /*
        |--------------------------------------------------------------------------
        | Card Width
        |--------------------------------------------------------------------------
        |
        | The width of a card in a table drawn as fixed-width cards (a page's or a
        | resource's contentGrid() 'cards', as many as fit): a number with rem,
        | px, em or ch. A page or a resource may set its own with cardWidth().
        |
        */

        'card_width' => '22rem',

        /*
        |--------------------------------------------------------------------------
        | Initial Super Admin
        |--------------------------------------------------------------------------
        |
        | Used by HataSeeder (and hata:install) to create the first super admin
        | on hosting without SSH access. Leave HATA_EMAIL empty to skip it, and remove the
        | password from the environment after the first deploy.
        |
        */

        'initial_admin' => [
            'name' => env('HATA_NAME', 'Administrator'),
            'email' => env('HATA_EMAIL'),
            'password' => env('HATA_PASSWORD'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Panels
    |--------------------------------------------------------------------------
    |
    | The areas behind sign-in, one PanelProvider class each, in this order
    | (the first a user may enter is where /dashboard sends them). The admin
    | is Hata\Panels\AdminPanelProvider (or a subclass of it, in its place);
    | add a panel of your own after it.
    |
    */

    'panels' => [
        AdminPanelProvider::class,
    ],

    'content' => [

        /*
        |--------------------------------------------------------------------------
        | Content types
        |--------------------------------------------------------------------------
        |
        | The content types of the site, one ContentType class each, registered in
        | this order by ContentServiceProvider. Block types (BlockType classes,
        | drawn inside the pages and never at an address of their own) are listed
        | here too, after the content types. `php artisan hata:content-type`
        | writes a new class and adds it here. A module may register its own type
        | from its service provider instead (see docs/specs/content.md).
        |
        */

        'types' => [
            PagesType::class,
            PostsType::class,
            CategoriesType::class,
            TagsType::class,
            TextBlock::class,
            ContactsBlock::class,
            SliderBlock::class,
            MenuBlock::class,
        ],

        /*
        |--------------------------------------------------------------------------
        | Home page
        |--------------------------------------------------------------------------
        |
        | The content type of the site's home page: one record per content
        | language, edited from the "Home page" menu item and drawn at `/`. A
        | subclass of HomeType gives the home its own fields (`php artisan
        | hata:home` writes one and sets it here); null switches the home type
        | off. It is not listed in `types` above.
        |
        */

        'home' => HomeType::class,

        /*
        |--------------------------------------------------------------------------
        | Menu depth
        |--------------------------------------------------------------------------
        |
        | How many levels deep the built-in Menu block's items may go: 1 is a
        | flat list, 3 by default, no upper limit. A theme may draw fewer in a
        | position (`menuDepth` in its manifest), and the editor then holds to
        | that. A subclass of MenuBlock with its own `maxDepth()` wins over this.
        |
        */

        'menu_depth' => 3,

        /*
        |--------------------------------------------------------------------------
        | Content languages
        |--------------------------------------------------------------------------
        |
        | The languages of the site's content, chosen in Site settings → Languages
        | and stored as site settings (`content_locales`, `content_default_locale`).
        | With nothing stored the site has one language, the default interface
        | language. `locales` is a list of ['code' => string, 'active' => bool].
        |
        | `interface_default` is written when the site settings are applied: the
        | site's default interface language. Read it instead of `app.locale`, which
        | holds the current request's language once the middleware has run.
        |
        */

        'locales' => null,

        'default_locale' => null,

        'interface_default' => null,

        /*
        |--------------------------------------------------------------------------
        | Language address prefixes
        |--------------------------------------------------------------------------
        |
        | `prefixes`: the spellings a language's address prefix may take besides
        | its code, chosen per language in Site settings → Languages. The language
        | catalogue ships the well-known ones (`uk` → `ua`, `cs` → `cz`, …); a
        | language listed here replaces the catalogue's list: ['uk' => ['ua']],
        | and 'uk' => [] leaves it none. Each variant is a reserved slug and part
        | of the route pattern. An invalid one (not 2 to 10 of a-z, 0-9 and `-`,
        | a language code, or already another language's) is dropped and listed
        | by `php artisan hata:content-check`.
        |
        | `prefix_default` is written when the site settings are applied: whether
        | the default language's prefix is in its addresses too.
        |
        */

        'prefixes' => [],

        'prefix_default' => false,

        /*
        |--------------------------------------------------------------------------
        | Trash
        |--------------------------------------------------------------------------
        |
        | Days a trashed record is kept before it is deleted for good. Its path
        | stays reserved meanwhile.
        |
        */

        'trash_days' => 30,

        /*
        |--------------------------------------------------------------------------
        | Reserved slugs
        |--------------------------------------------------------------------------
        |
        | Names content may not use as the first segment of its address, besides
        | every language code and the first segment of every service route (see
        | Hata\Support\Localization\ReservedSlugs): what the web server answers
        | itself from the public folder.
        |
        */

        'reserved_slugs' => [
            'storage', 'build', 'vendor', 'themes', 'index.php', 'favicon.ico', 'favicon.svg', 'apple-touch-icon.png',
            'robots.txt', 'sitemap.xml', '.well-known',
        ],

        /*
        |--------------------------------------------------------------------------
        | Transliterators
        |--------------------------------------------------------------------------
        |
        | How a title becomes the Latin letters of a new slug (and a media file
        | name): one Hata\Contracts\Transliterator class per content language
        | code ("*" for every language without its own). Ukrainian follows the
        | passport standard (KMU resolution No. 55 of 2010): Віталій Слюсар →
        | vitalii-sliusar. A language without a class, or set to null, gets
        | Laravel's Str::slug() rules for it; so does what a class leaves.
        |
        */

        'transliterators' => [
            'uk' => Kmu2010Transliterator::class,
        ],

    ],

    'seo' => [

        /*
        |--------------------------------------------------------------------------
        | Site description and share image
        |--------------------------------------------------------------------------
        |
        | `description` is the fallback meta description per content language
        | (['en' => '…']) and `image` the id of the media file shown when a page is
        | shared; both are chosen in Site settings (`site_description`, `og_image`).
        |
        */

        'description' => [],

        'image' => null,

        /*
        |--------------------------------------------------------------------------
        | Site name per language
        |--------------------------------------------------------------------------
        |
        | The site's name in each content language (['uk' => '…']), chosen in Site
        | settings (`site_names`); a language without one shows `app.name`. Public
        | pages and themes print it with `site_name()`.
        |
        */

        'site_names' => [],

        /*
        |--------------------------------------------------------------------------
        | Sitemap and robots.txt
        |--------------------------------------------------------------------------
        |
        | Whether Hata answers /sitemap.xml and /robots.txt. Turn one off when the
        | site serves its own file.
        |
        */

        'sitemap' => env('HATA_SITEMAP', true),

        'robots' => env('HATA_ROBOTS', true),

    ],

    'media' => [

        /*
        |--------------------------------------------------------------------------
        | Media Disk
        |--------------------------------------------------------------------------
        |
        | Filesystem disk (see config/filesystems.php) that stores the media
        | library files. The default "public" disk serves raster images as
        | static files through the storage:link symlink (originals, SVG and
        | documents stay on the private "local" disk and go through the app).
        | Set "local" to serve everything through the application, which needs
        | no symlink. The admin panel's Media tab can switch it to "s3" (any
        | S3-compatible storage; connection settings override the AWS_* values
        | of the s3 disk).
        |
        */

        'disk' => env('HATA_MEDIA_DISK', 'public'),

        /*
        |--------------------------------------------------------------------------
        | Image Optimization
        |--------------------------------------------------------------------------
        |
        | Applied to uploaded raster images. "max_side" is the longest side in
        | pixels, "quality" is 1-100, "format" is the output format. EXIF data is
        | removed when "strip_exif" is on. "client_resize" shrinks images in the
        | browser before upload (to "client_side" pixels). "keep_originals" keeps
        | the uploaded file next to the optimized one.
        |
        */

        'optimize' => [
            'enabled' => true,
            'max_side' => 2560,
            'quality' => 80,
            'format' => 'webp',
            'strip_exif' => true,
            'client_resize' => true,
            'keep_originals' => true,
        ],

        'client_side' => 3840,

        /*
        |--------------------------------------------------------------------------
        | Upload Limits
        |--------------------------------------------------------------------------
        |
        | Maximum file size in megabytes. The Livewire temporary upload rule is
        | raised to the larger of the two. PHP's upload_max_filesize and
        | post_max_size must allow it too.
        |
        */

        'limits' => [
            'image_mb' => 30,
            'document_mb' => 20,
        ],

        /*
        |--------------------------------------------------------------------------
        | Thumbnails
        |--------------------------------------------------------------------------
        |
        | Long side of the WebP preview in pixels. Page sizes of the library are
        | constants of the page (GRID_STEP, GRID_MAX, LIST_PER_PAGE).
        |
        */

        'thumb_side' => 400,

    ],

    /*
    |--------------------------------------------------------------------------
    | Resources
    |--------------------------------------------------------------------------
    |
    | The site's own models in the admin, one Resource class each (a list, a
    | form, a menu item and the permissions view, create, edit and delete
    | under the resource's key), registered in this order by
    | ResourcesServiceProvider. A module may register its own from its
    | service provider instead.
    |
    */

    'resources' => [],

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | The bell's notifications (a panel's ->databaseNotifications()) are rows
    | of Laravel's notifications table. hata:notifications-prune, run daily by
    | Hata's schedule, deletes the ones read more than this many days ago;
    | null keeps them. Unread ones are never pruned.
    |
    */

    'notifications' => [
        'prune_read_after_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Exports
    |--------------------------------------------------------------------------
    |
    | Lists are exported straight to the browser. The files of queued exports
    | (ExportAction::queued()) are written to "disk" by the queue "queue" of
    | "connection" (null: the default ones) and deleted after "keep_days" days
    | by hata:exports-prune, run daily by Hata's schedule. Keep the disk
    | private. An export is stopped shortly before the connection's
    | "retry_after" (90 seconds on a stock site): raise it for longer ones.
    |
    */

    'exports' => [
        'disk' => 'local',
        'connection' => null,
        'queue' => null,
        'keep_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Forms
    |--------------------------------------------------------------------------
    |
    | The public forms: an address that takes what any HTML form sends. "path"
    | is the first segment of the addresses (/f/aB3dE6gH), one segment of
    | lowercase letters, digits and hyphens. "max_per_minute" is the ceiling of
    | one form for all its visitors together (each visitor's own limit is set in
    | the form). "queue" names the queue the deliveries go to (null: the
    | default one). "prune" deletes messages older than "retention_months";
    | both are chosen in Site settings.
    |
    */

    'forms' => [
        'path' => 'f',
        'max_per_minute' => 120,
        'queue' => null,
        'prune' => false,
        'retention_months' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Security
    |--------------------------------------------------------------------------
    |
    | How often guests may use the sign-in pages: accounts made and password
    | reset letters asked for in an hour, by one visitor and by the whole
    | site, and one visitor's failed sign-ins in ten minutes. 0 is no limit.
    | Behind a proxy or a CDN set Laravel's trusted proxies, or all visitors
    | count as one. "unconfirmed_days" is when an account that signed up itself
    | and never confirmed its email is deleted (0 keeps it). "mails_per_minute" is
    | how fast letters held by a pause of the mail go out after it. The two
    | keys of Cloudflare Turnstile switch on its check for robots. A site
    | setting overrides each.
    |
    */

    'security' => [
        'sign_ups_per_visitor' => 5,
        'sign_ups_per_hour' => 30,
        'resets_per_visitor' => 5,
        'resets_per_hour' => 60,
        'sign_in_failures' => 30,
        'unconfirmed_days' => 7,
        'mails_per_minute' => 60,
        'turnstile' => [
            'site_key' => env('TURNSTILE_SITE_KEY'),
            'secret' => env('TURNSTILE_SECRET_KEY'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Analytics
    |--------------------------------------------------------------------------
    |
    | The counters of the public site: the numbers of Google Analytics (G-…),
    | Google Tag Manager (GTM-…) and the Facebook (Meta) Pixel. With "consent"
    | on nothing loads before the visitor agrees. "consent_text" is the
    | banner's text and "privacy_link" its privacy page, each per content
    | language (['en' => '…']). All are chosen in Site settings; a counter Hata
    | does not know is added with Hata::trackers().
    |
    */

    'analytics' => [
        'google' => null,
        'gtm' => null,
        'meta' => null,
        'consent' => true,
        'consent_text' => [],
        'privacy_link' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Channels
    |--------------------------------------------------------------------------
    |
    | The ways messages leave the site, a public form's among them. "classes"
    | lists the site's own, one Channel class each, beside Hata's email,
    | Telegram, Slack and webhook (php artisan hata:channel).
    | "allow_private_webhooks" lets a webhook call private and local addresses:
    | for development only.
    |
    */

    'channels' => [
        'classes' => [],
        'allow_private_webhooks' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Outgoing messages
    |--------------------------------------------------------------------------
    |
    | What the site writes to its team and customers (Hata::outbox()). `queue`
    | is the queue their deliveries are sent on, null for the default one.
    | `layouts_path` holds the site's own email layouts, a folder a message;
    | null is resources/views/hata/mail.
    |
    */

    'outbox' => [
        'queue' => null,
        'layouts_path' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    |
    | Online payments. "path" is the first segment of their addresses
    | (/pay/…), one segment of lowercase letters, digits and hyphens.
    | "providers" lists the site's own payment services, one PaymentProvider
    | class each, beside Hata's.
    |
    */

    'payments' => [
        'path' => 'pay',
        'providers' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    |
    | The users in the admin are Hata's own resource. To add fields, columns
    | or filters, write a subclass of Hata\Resources\UserResource (call
    | parent::form(), parent::table(), parent::filters()) and name it here;
    | the protection rules stay in the base class.
    |
    */

    'users' => [
        'resource' => UserResource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | The roles in the admin are Hata's own resource, as the users are. To add
    | fields or columns, write a subclass of Hata\Resources\RoleResource
    | (call parent::form(), parent::table()) and name it here; the
    | protection rules stay in the base class.
    |
    */

    'roles' => [
        'resource' => RoleResource::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Account
    |--------------------------------------------------------------------------
    |
    | The signed-in user's own pages at /settings. To add fields to the
    | Profile page (relationship fields too, as on a resource of the user
    | model), write a subclass of Hata\Livewire\Account\ProfilePage (call
    | parent::form()) and name it here; saving the user, its relations and
    | the form cards stays in the base class.
    |
    */

    'account' => [
        'profile_page' => ProfilePage::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pages
    |--------------------------------------------------------------------------
    |
    | The site's own pages in the admin (a report, a tool), one Page class
    | each (a menu item, a route under the admin path and the permission
    | view under the page's key), registered in this order. A module may
    | add its own with Hata::pages()->add() instead. Write a new one with
    | `php artisan hata:page`.
    |
    */

    'pages' => [],

    'themes' => [

        /*
        |--------------------------------------------------------------------------
        | Themes Folder
        |--------------------------------------------------------------------------
        |
        | Where the site's themes live: one folder per theme, named by its key
        | (lowercase letters, digits and hyphens), each with a theme.php
        | manifest. A folder of another name is not a theme.
        |
        */

        'path' => base_path('themes'),

    ],

];
