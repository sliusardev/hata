<?php

use Hata\Hata;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * The script runs for real, in bash, with `git`, `php`, `composer` and `npm` replaced by commands that write down what
 * they were asked.
 */
beforeEach(function () {
    $this->site = sys_get_temp_dir().'/hata-deploy-'.Str::random(8);
    File::ensureDirectoryExists($this->site.'/bin');
    File::ensureDirectoryExists($this->site.'/vendor');
    File::put($this->site.'/vendor/autoload.php', '<?php');
    File::put($this->site.'/package-lock.json', '{}');
    File::copy(Hata::path('stubs/deploy.sh'), $this->site.'/deploy.sh');

    foreach (['git', 'php', 'composer', 'npm'] as $command) {
        File::put("{$this->site}/bin/{$command}", <<<'BASH'
            #!/usr/bin/env bash
            line="$(basename "$0") $*"
            echo "${line//$SITE\/bin\//}" >> "$SITE/log"
            if [ -n "${FAIL:-}" ] && [[ "$line" == *"$FAIL"* ]]; then exit 1; fi
            BASH);
        chmod("{$this->site}/bin/{$command}", 0755);
    }
});

afterEach(function () {
    File::deleteDirectory($this->site);
});

function deploy(string $fail = '', string|false $php = false): ProcessResult
{
    $site = test()->site;

    return Process::path($site)
        ->env(['PATH' => "{$site}/bin:".getenv('PATH'), 'SITE' => $site, 'FAIL' => $fail, 'PHP' => $php, 'COMPOSER_BIN' => false])
        ->run(['bash', 'deploy.sh']);
}

/**
 * @return list<string>
 */
function deployed(): array
{
    return explode("\n", trim(File::get(test()->site.'/log')));
}

it('closes the site, takes the new code and opens it again', function () {
    expect(deploy()->successful())->toBeTrue()
        ->and(deployed())->toBe([
            'git fetch',
            'php artisan down --retry=60',
            'php artisan config:clear',
            'php artisan route:clear',
            'php artisan event:clear',
            'git merge --ff-only @{u}',
            'composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader',
            'npm ci --include=dev',
            'npm run build',
            'php artisan migrate --force',
            'php artisan hata:permissions-sync',
            'php artisan optimize',
            'php artisan queue:restart',
            'php artisan up',
        ]);
});

it('leaves the site closed when a step fails', function () {
    $result = deploy(fail: 'artisan migrate');

    expect($result->failed())->toBeTrue()
        ->and($result->errorOutput())->toContain('stays in maintenance mode')
        ->and(deployed())->not->toContain('php artisan up', 'php artisan optimize');
});

it('changes nothing when git cannot be reached', function () {
    expect(deploy(fail: 'git fetch')->failed())->toBeTrue()
        ->and(deployed())->toBe(['git fetch']);
});

it('does not close a site that is not installed yet, and links themes where they are linked', function () {
    File::deleteDirectory($this->site.'/vendor');
    File::ensureDirectoryExists($this->site.'/public/themes');

    expect(deploy()->successful())->toBeTrue()
        ->and(deployed())->not->toContain('php artisan down --retry=60')
        ->toContain('php artisan hata:themes-link');
});

it('runs Composer with the PHP it was given', function () {
    expect(deploy(php: "{$this->site}/bin/php")->successful())->toBeTrue()
        ->and(deployed())->toContain('php composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader');
});
