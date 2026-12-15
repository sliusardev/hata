<?php

use App\Models\User;
use Hata\Enums\SystemRole;
use Hata\Models\Entry;
use Hata\Models\Media;
use Hata\Models\MediaUsage;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Settings\SiteSettings;
use Livewire\Livewire;
use Tests\Fixtures\Content\LandingType;

beforeEach(function () {
    LandingType::$collapsed = true;
    app(ContentTypes::class)->register(new LandingType);
    seedRolesAndPermissions();

    app(SiteSettings::class)->put([
        'content_locales' => [['code' => 'en', 'active' => true]],
        'content_default_locale' => 'en',
    ]);

    $this->admin = User::factory()->withRole(SystemRole::SuperAdmin->value)->create();
});

/**
 * Stores a landing with the given blocks through the save action, as the admin form sends them.
 *
 * @param  list<mixed>  $blocks
 */
function storeLanding(User $actor, array $blocks): Entry
{
    return saveEntry($actor, 'landings', 'en', [
        'title' => 'Home', 'slug' => 'home', 'parent_id' => null, 'author_id' => null, 'image_id' => null,
        'status' => 'published', 'published_at' => null, 'excerpt' => null, 'seo_title' => null,
        'seo_description' => null, 'body' => null, 'fields' => ['content' => $blocks],
    ]);
}

it('records a hero\'s image, a text block\'s editor image and a gallery in a block\'s row as the field\'s usages', function () {
    [$hero, $inline, $photo, $other] = Media::factory()->image()->count(4)->create()->all();

    $entry = storeLanding($this->admin, [
        ['type' => 'hero', 'data' => ['image' => $hero->id, 'title' => 'Welcome']],
        ['type' => 'text', 'data' => ['text' => '<p>See</p><img src="/x.jpg" data-media-id="'.$inline->id.'">']],
        ['type' => 'faq', 'data' => ['heading' => 'FAQ', 'items' => [
            ['question' => 'Where?', 'answer' => '<p>Here</p>', 'photos' => [$photo->id, $other->id]],
        ]]],
    ]);

    expect(MediaUsage::query()->where('usable_id', $entry->id)->orderBy('media_id')->pluck('field', 'media_id')->all())
        ->toBe([$hero->id => 'fields.content', $inline->id => 'fields.content', $photo->id => 'fields.content', $other->id => 'fields.content']);

    MediaUsage::forgetAll([$photo]);
    $content = $entry->fresh()->fields['content'];

    expect(keysSorted($content[2]['data']['items']))->toBe(keysSorted([['question' => 'Where?', 'answer' => '<p>Here</p>', 'photos' => [$other->id]]]))
        ->and($content[2]['data']['heading'])->toBe('FAQ')
        ->and($content[0]['data']['image'])->toBe($hero->id)
        ->and(array_column($content, 'type'))->toBe(['hero', 'text', 'faq']);

    MediaUsage::forgetAll([$hero]);

    expect($entry->fresh()->fields['content'][0]['data'])->toMatchArray(['image' => null, 'title' => 'Welcome']);
});

it('leaves a block of an unknown kind out of the media usages and keeps it when a file is deleted', function () {
    $image = Media::factory()->image()->create();
    $entry = storeLanding($this->admin, [
        ['type' => 'hero', 'data' => ['image' => $image->id, 'title' => 'Welcome']],
        ['type' => 'pricing', 'data' => ['image' => $image->id]],
    ]);

    MediaUsage::forgetAll([$image]);

    expect(keysSorted($entry->fresh()->fields['content'][1]))->toBe(keysSorted(['type' => 'pricing', 'data' => ['image' => $image->id]]));
});

it('tracks a link in a block as a row\'s link is: the form loads the title of the record it leads to', function () {
    $about = Entry::factory()->published()->create(['type' => 'pages', 'locale' => 'en', 'title' => 'About us', 'slug' => 'about', 'path' => 'about']);
    $entry = Entry::factory()->published()->create(['type' => 'landings', 'locale' => 'en', 'title' => 'Home', 'slug' => 'home', 'path' => 'home', 'fields' => ['content' => [
        ['type' => 'hero', 'data' => ['title' => 'Welcome', 'button' => ['kind' => 'entry', 'group' => $about->entry_group_id]]],
    ]]]);
    $this->actingAs($this->admin);

    $form = Livewire::test('hata::admin.resources.edit', ['resource' => 'landings', 'record' => $entry->id]);

    expect($form->instance()->holdsLinks())->toBeTrue()
        ->and(array_column($form->instance()->linkTitles(), 'title'))->toBe(['About us']);
});
