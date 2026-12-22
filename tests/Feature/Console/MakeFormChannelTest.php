<?php

use App\Hata\FormChannels\ViberChannel;
use Hata\Hata;
use Hata\Inbox\Channels\Channels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->originals = [$this->app->path(), $this->app->configPath()];
    $this->root = sys_get_temp_dir().'/make-form-channel-'.Str::random(12);
    File::ensureDirectoryExists($this->root.'/config');
    File::copy(Hata::path('config/hata.php'), $this->root.'/config/hata.php');
    $this->app->useAppPath($this->root.'/app');
    $this->app->useConfigPath($this->root.'/config');
});

afterEach(function () {
    $this->app->useAppPath($this->originals[0]);
    $this->app->useConfigPath($this->originals[1]);
    File::deleteDirectory($this->root);
});

it('writes a channel that works and lists it in the config', function () {
    $this->artisan('hata:form-channel', ['name' => 'Viber'])->expectsOutputToContain('Form channel [viber] created.')->assertSuccessful();

    require $this->root.'/app/Hata/FormChannels/ViberChannel.php';
    $config = require $this->root.'/config/hata.php';
    expect($config['forms']['channels'])->toBe([ViberChannel::class]);

    config(['hata.forms.channels' => $config['forms']['channels']]);
    app()->forgetInstance(Channels::class);
    $channel = Hata::channels()->channel('viber');

    expect(Hata::channels()->types())->toBe(['email', 'telegram', 'slack', 'webhook', 'viber'])
        ->and($channel)->toBeInstanceOf(ViberChannel::class)->and($channel->label())->toBe('Viber')
        ->and($channel->target(['chat' => 'managers', 'token' => 'secret']))->toBe('managers');
    Http::preventStrayRequests();

    $this->artisan('hata:form-channel', ['name' => 'Viber'])->assertFailed();
});

it('gives the lines to add by hand when the config has another shape', function () {
    File::put($this->root.'/config/hata.php', "<?php\n\nreturn ['forms' => ['path' => 'f']];\n");

    $this->artisan('hata:form-channel', ['name' => 'SmsChannel'])->expectsOutputToContain('Add these lines by hand')->assertSuccessful();
    expect(File::exists($this->root.'/app/Hata/FormChannels/SmsChannel.php'))->toBeTrue();
});

it('refuses a bad name and one that is taken', function (string $name) {
    $this->artisan('hata:form-channel', ['name' => $name])->assertFailed();
    expect(File::exists($this->root.'/app'))->toBeFalse();
})->with(['1x', 'Telegram', 'Slack', str_repeat('Long', 20)]);
