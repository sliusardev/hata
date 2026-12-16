<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Models\Entry;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Pest\Browser\Api\AwaitableWebpage;
use Tests\Fixtures\Content\LandingType;
use Tests\Fixtures\Resources\Machine;

beforeEach(function () {
    LandingType::$collapsed = true;
    app(ContentTypes::class)->register(new LandingType);
    seedRolesAndPermissions();
    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->actingAs(User::factory()->withRole(SystemRole::SuperAdmin->value)->create());
});

/**
 * A landing of three blocks, the last a list of three questions, opened in its edit form once its drags are ready.
 */
function openLanding(): AwaitableWebpage
{
    $question = fn (string $text): array => ['question' => $text, 'answer' => '<p>'.$text.'</p>', 'photos' => []];
    $landing = Entry::factory()->published()->create(['type' => 'landings', 'locale' => 'en', 'title' => 'Home', 'slug' => 'home', 'path' => 'home', 'fields' => ['content' => [
        ['type' => 'hero', 'data' => ['image' => null, 'title' => 'Welcome', 'text' => null, 'button' => null]],
        ['type' => 'text', 'data' => ['text' => '<p>About us</p>']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [$question('Why'), $question('How'), $question('When')]]],
    ]]]);

    $page = visit(route('admin.content.edit', ['resource' => 'landings', 'record' => $landing->id]))->assertNoJavaScriptErrors();
    test()->waitUntil($page, 'window.Alpine?.$data(document.querySelector("[data-sort-row] [data-sort-handle]"))?.sorter');

    return $page;
}

/**
 * The headers of the rows of one list (its own rows, not those of a list inside them), in the drawn order.
 *
 * @return list<string>
 */
function rowHeaders(AwaitableWebpage $page, string $test): array
{
    return $page->script('Array.from(document.querySelectorAll("[data-test^=\''.$test.'-header-\']")).filter((header) => /^'.preg_quote($test, '/').'-header-\\d+$/.test(header.dataset.test)).map((header) => header.textContent.trim().replace(/\\s+/g, " "))');
}

it('drags a builder\'s last block to the first place and back, and keeps each block\'s values', function () {
    $page = openLanding();
    $blocks = 'builder-fields.content';

    expect(rowHeaders($page, $blocks))->toHaveCount(3)
        ->and(rowHeaders($page, $blocks)[0])->toContain('Welcome');

    $this->dragTo($page, "[data-test=\"{$blocks}-row-2\"] [data-sort-handle]", "[data-test=\"{$blocks}-row-0\"]", 60, 4);
    $this->waitUntil($page, 'document.querySelector(\'[data-test="'.$blocks.'-header-0"]\').textContent.includes("FAQ")');

    expect(rowHeaders($page, $blocks)[1])->toContain('Welcome');

    // and by the keyboard: the FAQ block down to the last place again
    $page->keys("[data-test=\"{$blocks}-row-0\"] [data-sort-handle]", ['ArrowDown', 'ArrowDown', 'ArrowDown', 'Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-test="'.$blocks.'-header-2"]\').textContent.includes("FAQ")');

    expect(rowHeaders($page, $blocks)[0])->toContain('Welcome');
});

it('drags the rows of a list inside a block, and the block\'s own order stays', function () {
    LandingType::$collapsed = false;
    $page = openLanding();
    $questions = 'repeater-items';
    $this->waitUntil($page, 'document.querySelector(\'[data-test="'.$questions.'-row-2"] [data-sort-handle]\')?.checkVisibility()');

    expect(rowHeaders($page, $questions))->toBe(['Row 1 · Why', 'Row 2 · How', 'Row 3 · When']);

    $this->dragTo($page, "[data-test=\"{$questions}-row-0\"] [data-sort-handle]", "[data-test=\"{$questions}-row-2\"]", 60, -4);
    $this->waitUntil($page, 'document.querySelector(\'[data-test="'.$questions.'-header-2"]\').textContent.includes("Why")');

    expect(rowHeaders($page, $questions))->toBe(['Row 1 · How', 'Row 2 · When', 'Row 3 · Why'])
        ->and(rowHeaders($page, 'builder-fields.content')[0])->toContain('Welcome');
});

it('keeps a relationship row\'s values with their row after a drag', function () {
    $machine = new Machine;
    $machine->forceFill(['name' => 'Press'])->save();

    foreach (['Weight', 'Height', 'Power'] as $position => $name) {
        $machine->specs()->forceCreate(['name' => $name, 'value' => (string) ($position + 1), 'position' => $position]);
    }

    $page = visit(route('admin.resources.edit', ['resource' => 'machines', 'record' => $machine->id]))->assertNoJavaScriptErrors();
    $this->waitUntil($page, 'window.Alpine?.$data(document.querySelector("[data-test=has-many-specs-rows] [data-sort-handle]"))?.sorter');

    $values = fn (): array => $page->script('Array.from(document.querySelectorAll("[data-test=has-many-specs-rows] [data-sort-row]")).map((row) => Array.from(row.querySelectorAll("input")).slice(0, 2).map((input) => input.value).join("="))');

    expect($values())->toBe(['Weight=1', 'Height=2', 'Power=3']);

    $this->dragTo($page, '[data-test="has-many-specs-row-2"] [data-sort-handle]', '[data-test="has-many-specs-row-0"]', 60, 2);
    $this->waitUntil($page, 'document.querySelector(\'[data-test="has-many-specs-row-0"] input\').value === "Power"');

    expect($values())->toBe(['Power=3', 'Weight=1', 'Height=2']);
});

it('moves the rows of a list inside a block by the keyboard, and only them', function () {
    LandingType::$collapsed = false;
    $page = openLanding();
    $questions = 'repeater-items';

    $page->keys("[data-test=\"{$questions}-row-0\"] [data-sort-handle]", ['ArrowDown', 'Enter']);
    $this->waitUntil($page, 'document.querySelector(\'[data-test="'.$questions.'-header-1"]\').textContent.includes("Why")');

    expect(rowHeaders($page, $questions))->toBe(['Row 1 · How', 'Row 2 · Why', 'Row 3 · When'])
        ->and(rowHeaders($page, 'builder-fields.content')[0])->toContain('Welcome')
        ->and(rowHeaders($page, 'builder-fields.content')[2])->toContain('FAQ');
});
