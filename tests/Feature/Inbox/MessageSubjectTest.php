<?php

use App\Models\User;
use Hata\Enums\MessageStatus;
use Hata\Inbox\Messages;
use Hata\Inbox\MessageSubject;
use Hata\Models\Entry;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Resources\RelationManagers\RecordMessagesRelationManager;
use Hata\Resources\Resources;
use Hata\Testing\AssertsListQueries;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineResource;
use Tests\Fixtures\Resources\Product;
use Tests\Fixtures\Resources\ProductResource;

uses(AssertsListQueries::class);

beforeEach(function () {
    seedRolesAndPermissions();
    app(Resources::class)->register(new class extends ProductResource
    {
        public function key(): string
        {
            return 'products';
        }

        public function getRelations(): array
        {
            return [RecordMessagesRelationManager::class];
        }
    });
    $this->form = InboxForm::factory()->create();
});

function aboutProduct(string $name, array $attributes = []): Product
{
    return Product::query()->create(['name' => $name, 'slug' => Str::slug($name), 'locale' => 'en', ...$attributes]);
}

function messageAbout(?Product $product, array $data = ['name' => 'Olena'], MessageStatus $status = MessageStatus::New): InboxMessage
{
    return InboxMessage::factory()->for(test()->form, 'form')->status($status)
        ->create(['data' => $data, 'subject_type' => $product?->getMorphClass(), 'subject_id' => $product?->id]);
}

function subjectReader(array $permissions = ['form-messages.view', 'form-messages.edit']): void
{
    test()->actingAs(User::factory()->withPermissions(['admin.access', 'products.view', 'products.edit', ...$permissions])->create());
}

describe('receiving', function () {
    it('ties a message to the record of the page, and stores nothing of the field', function () {
        $product = aboutProduct('Porridge');

        $html = Blade::render('@hataFormRecord($record)', ['record' => $product]);
        preg_match('/name="_record" value="([^"]+)"/', $html, $match);

        $this->post("/f/{$this->form->code}", ['name' => 'Olena', '_record' => html_entity_decode($match[1])])->assertStatus(303);

        $message = InboxMessage::query()->sole();
        expect($message->subject)->toBeInstanceOf(Product::class)
            ->and($message->subject->is($product))->toBeTrue()
            ->and($message->data)->toBe(['name' => 'Olena']);
    });

    it('takes it from JSON, and for a content record', function () {
        $page = Entry::factory()->page()->published()->create();

        $this->postJson("/f/{$this->form->code}", ['name' => 'Olena', '_record' => MessageSubject::sign($page)])->assertOk();

        expect(InboxMessage::query()->sole())->subject_type->toBe('entry')->subject_id->toBe($page->id);
    });

    it('takes the message without a record when the field is not right', function (Closure $field) {
        $this->postJson("/f/{$this->form->code}", ['name' => 'Olena', '_record' => $field()])->assertOk();

        expect(InboxMessage::query()->sole())->subject_type->toBeNull()->subject_id->toBeNull();
    })->with([
        'another record' => fn () => fn () => preg_replace('/\|\d+\|/', '|'.(aboutProduct('Other')->id + 1).'|', MessageSubject::sign(aboutProduct('One'))),
        'no signature' => fn () => fn () => Product::class.'|1|',
        'not a model' => fn () => fn () => User::class.'x|1|'.str_repeat('a', 64),
        'a list' => fn () => fn () => ['a' => 'b'],
        'words' => fn () => fn () => 'product',
        'deleted since' => fn () => function () {
            $product = aboutProduct('Gone');
            $value = MessageSubject::sign($product);
            $product->forceDelete();

            return $value;
        },
    ]);

    it('asks nothing of the database for a field that is not signed', function () {
        DB::enableQueryLog();

        MessageSubject::read(Product::class.'|1|'.str_repeat('a', 64));

        expect(DB::getQueryLog())->toBe([]);
    });

    it('prints nothing without a stored record', function () {
        expect(Blade::render('@hataFormRecord(null)'))->toBe('')
            ->and(Blade::render('@hataFormRecord($record)', ['record' => new Product]))->toBe('');
    });

    it('is not alone: a field that only names a record is an empty message', function () {
        $this->postJson("/f/{$this->form->code}", ['_record' => MessageSubject::sign(aboutProduct('One'))])->assertStatus(422);
    });
});

describe('the record\'s tab', function () {
    it('lists what is about the record and its translations, and nothing else', function () {
        $product = aboutProduct('Porridge');
        $translation = aboutProduct('Каша', ['locale' => 'uk', 'translation_group' => $product->translation_group]);
        $here = messageAbout($product);
        $there = messageAbout($translation);
        messageAbout(aboutProduct('Other'));
        messageAbout(null);
        // the same key, another kind of record
        InboxMessage::factory()->for($this->form, 'form')->create(['subject_type' => 'entry', 'subject_id' => $product->id]);
        subjectReader();

        $list = Livewire::test(RecordMessagesRelationManager::class, ['ownerResource' => 'products', 'ownerKey' => $product->id])->assertOk();

        expect(collect($list->instance()->table->records->items())->pluck('id')->sort()->values()->all())->toBe([$here->id, $there->id]);
    });

    it('shows the fields, the status and the language of each', function () {
        $product = aboutProduct('Porridge');
        messageAbout($product, ['rating' => '9', 'name' => 'Olena', 'text' => 'Tasty <i>indeed</i>'])->update(['locale' => 'uk']);
        subjectReader();

        Livewire::test(RecordMessagesRelationManager::class, ['ownerResource' => 'products', 'ownerKey' => $product->id])
            ->assertSeeInOrder(['Olena', 'rating:', '9', 'text:', 'Tasty <i>indeed</i>', 'UK', __('hata::inbox.status.new')]);
    });

    it('follows a translation that is linked elsewhere', function () {
        $product = aboutProduct('Porridge');
        $translation = aboutProduct('Каша', ['locale' => 'uk', 'translation_group' => $product->translation_group]);
        messageAbout($translation);
        $manager = new RecordMessagesRelationManager;
        expect($manager->getBadge($product))->toBe('1');

        $translation->update(['translation_group' => (string) Str::ulid()]);

        expect($manager->getBadge($product))->toBeNull()->and($manager->getBadge($translation))->toBe('1');
    });

    it('stands on the edit page with its count, without spam and the archive, for who may view messages', function () {
        $product = aboutProduct('Porridge');
        messageAbout($product);
        messageAbout($product, status: MessageStatus::Read);
        messageAbout($product, status: MessageStatus::Spam);
        messageAbout($product, status: MessageStatus::Archived);
        $page = fn () => Livewire::test('hata::admin.resources.edit', ['resource' => 'products', 'record' => $product->id])->assertOk();

        expect((new RecordMessagesRelationManager)->getBadge($product))->toBe('2');

        subjectReader();
        $page()->assertSee(__('hata::inbox.messages.title'));

        subjectReader([]);
        $page()->assertDontSee(__('hata::inbox.messages.title'));
        Livewire::test(RecordMessagesRelationManager::class, ['ownerResource' => 'products', 'ownerKey' => $product->id])->assertForbidden();
    });

    it('works for a record without translations', function () {
        app(Resources::class)->register(new class extends MachineResource
        {
            public function key(): string
            {
                return 'asked-machines';
            }

            public function getRelations(): array
            {
                return [RecordMessagesRelationManager::class];
            }
        });
        $machine = Machine::query()->forceCreate(['name' => 'Mill']);
        $other = Machine::query()->forceCreate(['name' => 'Mill']);
        foreach ([$machine, $other] as $about) {
            InboxMessage::factory()->for($this->form, 'form')->create(['subject_type' => $about->getMorphClass(), 'subject_id' => $about->id]);
        }
        seedRolesAndPermissions();
        subjectReader(['form-messages.view', 'asked-machines.view']);

        $list = Livewire::test(RecordMessagesRelationManager::class, ['ownerResource' => 'asked-machines', 'ownerKey' => $machine->id]);

        expect($list->instance()->table->records->total())->toBe(1);
    });

    it('counts by the group in withCount() too', function () {
        $product = aboutProduct('Porridge');
        $translation = aboutProduct('Каша', ['locale' => 'uk', 'translation_group' => $product->translation_group]);
        messageAbout($translation);
        messageAbout(aboutProduct('Other'));
        app(Resources::class)->find('products');

        expect(Product::query()->withCount('formMessages')->findOrFail($product->id)->form_messages_count)->toBe(1);
    });
});

describe('the messages', function () {
    it('name the record and link to it for who may open it', function () {
        $product = aboutProduct('Porridge <b>');
        $message = messageAbout($product);
        subjectReader();

        $link = 'href="'.app(Resources::class)->find('products')->getUrl('edit', ['record' => $product->id]).'"';
        Livewire::test('hata::admin.resources.index', ['resource' => 'form-messages'])->assertSee('Porridge <b>')->assertSeeHtml($link);
        Livewire::test('hata::admin.resources.edit', ['resource' => 'form-messages', 'record' => $message->id])->assertSee('Porridge <b>')->assertSeeHtml($link);
    });

    it('stay when the record is deleted, and when the site has its model no more', function () {
        $product = aboutProduct('Porridge');
        $message = messageAbout($product);
        InboxMessage::factory()->for($this->form, 'form')->create(['subject_type' => 'App\Removed', 'subject_id' => 1]);
        $product->forceDelete();
        subjectReader();

        $list = Livewire::test('hata::admin.resources.index', ['resource' => 'form-messages'])->assertOk()->assertSee(__('hata::inbox.messages.subject_gone'));

        expect($list->instance()->records->total())->toBe(2);
        Livewire::test('hata::admin.resources.edit', ['resource' => 'form-messages', 'record' => $message->id])->assertSee(__('hata::inbox.messages.subject_gone'));
    });

    it('cost the list no query for each record', function () {
        subjectReader();

        $this->assertListQueriesStable(function (int $count): void {
            foreach (range(1, $count) as $number) {
                messageAbout(aboutProduct('Product '.Str::random(8)));
            }
            app(Messages::class)->newCount();
        }, fn () => $this->get('/admin/form-messages')->assertOk());
    });
});
