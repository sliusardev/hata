<?php

use Hata\Content\Types\HomeType;
use Hata\Hata;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Content\HomeTypeGenerator;
use Hata\Support\Permissions\PermissionRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * `hata:home` on a copy of the project's own config, so a change to its shape that the generator cannot follow fails
 * here.
 */
beforeEach(function () {
    $this->root = sys_get_temp_dir().'/make-home-'.Str::random(12);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');

    $this->app->bind(HomeTypeGenerator::class, fn (): HomeTypeGenerator => new HomeTypeGenerator($this->root.'/app/Hata/HomeType.php', $this->root.'/config/hata.php'));
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

it('writes the site\'s home type and names it in the config', function () {
    $this->artisan('hata:home')->assertSuccessful()->expectsOutputToContain('Home page type created.');

    $config = require $this->root.'/config/hata.php';

    expect($config['content']['home'])->toBe('App\Hata\HomeType')
        ->and(substr_count(File::get($this->root.'/config/hata.php'), "'home' =>"))->toBe(1);

    require_once $this->root.'/app/Hata/HomeType.php';

    $type = new App\Hata\HomeType;
    (new ContentTypes(new PermissionRegistry))->register($type);

    expect($type)->toBeInstanceOf(HomeType::class)
        ->and($type->ownsLayout())->toBeTrue()
        ->and(array_map(fn ($field): string => $field->name, $type->valueFields()))->toBe(['hero_title', 'hero_text', 'cta_label', 'cta_url'])
        // the button's link is a web address a view may print in an `href`
        ->and(fn () => validator(['cta_url' => 'javascript:alert(1)'], ['cta_url' => $type->field('cta_url')->validationRules()])->validate())->toThrow(ValidationException::class);

    expect(File::get($this->root.'/app/Hata/HomeType.php'))->toContain("\$record->fieldValue('hero_title')");
});

it('adds the line to a config that has none, and refuses to overwrite the class', function () {
    $file = $this->root.'/config/hata.php';
    File::put($file, preg_replace("/^ {8}'home' => [^\\n]*,\\n/m", '', File::get($file)));

    $this->artisan('hata:home')->assertSuccessful();

    expect((require $file)['content']['home'])->toBe('App\Hata\HomeType');

    $this->artisan('hata:home')->assertFailed()->expectsOutputToContain('already exists');
});

it('replaces only the content section\'s home line, not another section\'s home key', function () {
    $file = $this->root.'/config/hata.php';
    File::put($file, str_replace("    'panels' => [\n", "    'panels' => [\n        'home' => 'keep-me',\n", File::get($file)));

    $this->artisan('hata:home')->assertSuccessful();

    $config = require $file;

    expect($config['panels']['home'])->toBe('keep-me')
        ->and($config['content']['home'])->toBe('App\Hata\HomeType');
});

it('gives the line to add by hand when the config has another shape', function () {
    File::put($this->root.'/config/hata.php', "<?php\n\nreturn array();\n");

    $this->artisan('hata:home')->assertSuccessful()->expectsOutputToContain('Add these lines by hand');

    expect(File::get($this->root.'/config/hata.php'))->toBe("<?php\n\nreturn array();\n")
        ->and(File::exists($this->root.'/app/Hata/HomeType.php'))->toBeTrue();
});
