<?php

namespace Hata\Models;

use Hata\Channels\ChannelMessage;
use Hata\Channels\Deliverable;
use Hata\Channels\HasDeliveries;
use Hata\Database\Factories\InboxMessageFactory;
use Hata\Enums\MessageStatus;
use Hata\Hata;
use Hata\Inbox\Contacts;
use Hata\Inbox\Messages;
use Hata\Inbox\Relations\SubjectOfMessage;
use Hata\Models\Concerns\HasSearchIndex;
use Hata\Support\Localization\ContentLocales;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What a visitor sent to a public form. `data` holds the fields as they were typed, never escaped: whatever shows them
 * escapes them. `ip` is masked (`MaskedIp`); `search_text` follows `data` on save.
 *
 * @property int $id
 * @property int $form_id
 * @property int $number
 * @property string|null $subject_type
 * @property int|null $subject_id the record it is about (`MessageSubject`); it stays when the record is deleted
 * @property array<array-key, string|array<array-key, mixed>> $data
 * @property MessageStatus $status
 * @property string|null $note
 * @property string|null $search_text
 * @property string|null $page_url
 * @property string|null $locale the language the visitor read the site in, when it is one of the site's
 * @property string|null $user_agent
 * @property string|null $ip
 * @property Carbon|null $created_at
 * @property Carbon|null $read_at
 * @property-read Model|null $subject
 */
#[Fillable(['form_id', 'number', 'subject_type', 'subject_id', 'data', 'status', 'note', 'page_url', 'locale', 'user_agent', 'ip', 'read_at'])]
#[UseFactory(InboxMessageFactory::class)]
class InboxMessage extends Model implements Deliverable
{
    use HasDeliveries;

    /** @use HasFactory<InboxMessageFactory> */
    use HasFactory;

    use HasSearchIndex;

    /**
     * How much of the first field `senderName()` keeps.
     */
    private const int SENDER_MAX = 80;

    public const null UPDATED_AT = null;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'new'];

    protected static function booted(): void
    {
        // whatever changes the count of new messages; an update past the models clears it itself (`Messages`)
        static::saved(function (InboxMessage $message): void {
            if ($message->wasRecentlyCreated ? $message->status === MessageStatus::New : $message->wasChanged('status')) {
                app(Messages::class)->forgetCount();
            }
        });
        static::deleted(fn () => app(Messages::class)->forgetCount());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'form_id' => 'integer',
            'number' => 'integer',
            'subject_id' => 'integer',
            'data' => 'json:unicode',
            'status' => MessageStatus::class,
            'read_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<InboxForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(InboxForm::class, 'form_id');
    }

    /**
     * The record it is about; null for none, one in the trash and one that is gone.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @template TRelatedModel of Model
     * @template TDeclaringModel of Model
     *
     * @param  Builder<TRelatedModel>  $query
     * @param  TDeclaringModel  $parent
     * @param  string  $foreignKey
     * @param  string|null  $ownerKey
     * @param  string  $type
     * @param  string  $relation
     * @return SubjectOfMessage<TRelatedModel, TDeclaringModel>
     */
    protected function newMorphTo(Builder $query, Model $parent, $foreignKey, $ownerKey, $type, $relation): SubjectOfMessage
    {
        return new SubjectOfMessage($query, $parent, $foreignKey, $ownerKey, $type, $relation);
    }

    /**
     * The fields that were filled in, each as one text, not escaped: a group of checkboxes or a nested name as "a, b".
     *
     * @return array<array-key, string> name => text
     */
    public function filledFields(): array
    {
        $texts = array_map(
            fn (string|array $value): string => implode(', ', array_filter(Arr::flatten([$value]), fn (mixed $item): bool => $item !== '')),
            $this->data,
        );

        return array_filter($texts, fn (string $text): bool => trim($text) !== '');
    }

    /**
     * Who wrote, as a list shows it, on one line, not escaped. Null when nothing was filled in.
     */
    public function senderName(): ?string
    {
        $field = $this->senderField();

        return $field === null ? null : Str::limit(Str::squish($this->filledFields()[$field]), self::SENDER_MAX);
    }

    /**
     * The field that says who wrote: `name`, wherever it stands in the form, else the first that was filled in.
     */
    public function senderField(): int|string|null
    {
        $fields = $this->filledFields();

        return isset($fields['name']) ? 'name' : array_key_first($fields);
    }

    /**
     * `form` must be loaded or loadable.
     */
    public function toChannelMessage(): ChannelMessage
    {
        return new ChannelMessage(
            title: (string) __('hata::inbox.mail.subject', ['number' => $this->number, 'form' => $this->form->name], app(ContentLocales::class)->interfaceDefault()),
            fields: $this->filledFields(),
            url: $this->adminUrl(),
            pageUrl: $this->page_url,
            replyTo: Contacts::email($this),
            payload: [
                'form' => [
                    'code' => $this->form->code,
                    'key' => $this->form->key,
                    'name' => $this->form->name,
                ],
                'message' => [
                    'number' => $this->number,
                    'created_at' => $this->created_at?->toIso8601String(),
                    'page_url' => $this->page_url,
                    'locale' => $this->locale,
                    // an object also when it is empty or its names are numbers
                    'data' => (object) $this->data,
                ],
            ],
        );
    }

    /**
     * Its page in the admin; null for a made-up one. On the site's own address (`app.url`): the request may be the
     * visitor's, who chooses its host.
     */
    private function adminUrl(): ?string
    {
        return $this->exists
            ? rtrim((string) config('app.url'), '/').Hata::panel('admin')->route('form-messages.edit', ['record' => $this->id], absolute: false)
            : null;
    }

    protected function searchIndexColumn(): string
    {
        return 'search_text';
    }

    /**
     * Every value, a line each; without null bytes, which PostgreSQL's text refuses.
     */
    protected function searchIndexSource(): string
    {
        return str_replace("\0", '', implode("\n", array_filter(Arr::flatten($this->data), fn (mixed $value): bool => $value !== '')));
    }
}
