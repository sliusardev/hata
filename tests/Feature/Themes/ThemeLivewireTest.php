<?php

use Hata\Support\Settings\SiteSettings;
use Hata\Themes\Themes;
use Illuminate\Support\Facades\File;

/**
 * A theme "lively" whose home page holds its own Livewire component, the site's theme.
 */
function themeWithLivewireComponent(): void
{
    useThemesFolder(['lively' => "<?php\n\nreturn ['name' => 'Lively'];\n"]);

    $folder = config('hata.themes.path').'/lively';
    File::put("{$folder}/home.blade.php", '<main><livewire:theme::counter /></main>');
    File::ensureDirectoryExists("{$folder}/livewire");
    File::put("{$folder}/livewire/counter.blade.php", <<<'BLADE'
        <?php

        use Livewire\Component;

        new class extends Component
        {
            public int $count = 0;

            public function add(): void
            {
                $this->count++;
            }
        };
        ?>

        <div>Counted {{ $count }}</div>
        BLADE);

    app(SiteSettings::class)->put([Themes::SETTING => 'lively']);
}

it('draws a Livewire component kept in the theme and answers its updates', function () {
    themeWithLivewireComponent();

    $page = $this->get('/')->assertOk()->assertSee('Counted 0');

    preg_match('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $match);
    $snapshot = html_entity_decode($match[1], ENT_QUOTES);

    // a browser's update is a request of its own: nothing of the page's request is left
    app()->forgetInstance(Themes::class);
    app('livewire.finder')->addNamespace('theme', viewPath: sys_get_temp_dir().'/hata-no-theme');

    $this->postJson(route('default-livewire.update'), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'add', 'params' => []]]]],
    ], ['X-Livewire' => '1'])
        ->assertOk()
        ->assertSee('Counted 1');

    // the theme was put in use for the update itself (UseThemeForLivewire), not left over from the page
    expect(app(Themes::class)->using()?->key())->toBe('lively');
});

it('puts no theme in use for the update of a component that is not the theme\'s', function () {
    themeWithLivewireComponent();

    $this->postJson(route('default-livewire.update'), ['components' => []], ['X-Livewire' => '1']);

    expect(app(Themes::class)->using())->toBeNull();
});

it('puts no theme in use for an update whose text only mentions a theme view', function () {
    themeWithLivewireComponent();

    $snapshot = json_encode(['data' => ['body' => 'theme::blocks.text'], 'memo' => ['name' => 'hata::admin.resources.edit']]);

    $this->postJson(route('default-livewire.update'), ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]]], ['X-Livewire' => '1']);

    expect(app(Themes::class)->using())->toBeNull();
});
