<?php

namespace Hata\Inbox\Channels;

use Closure;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Inbox\DeliveryFailed;
use Hata\Inbox\PublicHttpAddress;
use Hata\Models\InboxMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * The message as JSON to an address of another system, signed when there is a secret (docs/specs/inbox.md, "Webhook").
 */
final class WebhookChannel implements Channel
{
    private const int TIMEOUT_SECONDS = 10;

    private const int URL_MAX = 2048;

    /**
     * A signed token (a JWT) is far longer than a password.
     */
    private const int TOKEN_MAX = 4096;

    public static function type(): string
    {
        return 'webhook';
    }

    public function label(): string
    {
        return (string) __('hata::inbox.channels.webhook.label');
    }

    public function schema(): array
    {
        return [
            TextInput::make('url')
                ->label('hata::inbox.channels.webhook.url')
                ->placeholder('https://example.com/hooks/form')
                ->url()
                ->maxLength(self::URL_MAX)
                ->required()
                ->rules([function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        PublicHttpAddress::resolve(is_string($value) ? $value : '');
                    } catch (InvalidArgumentException) {
                        $fail(__('hata::inbox.errors.address'));
                    }
                }]),
            Select::make('authorization')
                ->label('hata::inbox.channels.webhook.authorization')
                ->options([
                    'none' => 'hata::inbox.channels.webhook.authorization_none',
                    'bearer' => 'hata::inbox.channels.webhook.authorization_bearer',
                    'basic' => 'hata::inbox.channels.webhook.authorization_basic',
                ])
                ->default('none')
                ->selectablePlaceholder(false)
                ->required(),
            TextInput::make('token')->label('hata::inbox.channels.webhook.token')->maxLength(self::TOKEN_MAX)->password()->revealable()->visibleJs("\$get('authorization') === 'bearer'"),
            TextInput::make('username')->label('hata::inbox.channels.webhook.username')->visibleJs("\$get('authorization') === 'basic'"),
            TextInput::make('password')->label('hata::inbox.channels.webhook.password')->password()->revealable()->visibleJs("\$get('authorization') === 'basic'"),
            TextInput::make('secret')->label('hata::inbox.channels.webhook.secret')->helperText('hata::inbox.channels.webhook.secret_hint')->password()->revealable(),
        ];
    }

    /**
     * The scheme, the host and the port. The rest is left out: many services have their token in the path.
     */
    public function target(array $settings): string
    {
        $url = self::text($settings, 'url');

        if (preg_match('~^(https?://)(?:[^/?#]*@)?([^/?#@]+)(.*)$~is', $url, $matches) !== 1) {
            return '';
        }

        return $matches[1].$matches[2].(in_array($matches[3], ['', '/'], true) ? '' : '/…');
    }

    public function send(InboxMessage $message, array $settings): Receipt
    {
        $url = self::text($settings, 'url');

        if ($url === '') {
            throw new DeliveryFailed('hata::inbox.errors.address', final: true);
        }

        if (! extension_loaded('curl')) {
            // without it the request would look the name up again, past the check
            throw new RuntimeException('A webhook needs the curl extension of PHP.');
        }

        try {
            $address = PublicHttpAddress::resolve($url);
        } catch (InvalidArgumentException) {
            // not final: a name may fail to resolve for a while
            throw new DeliveryFailed('hata::inbox.errors.address');
        }

        $body = self::body($message);

        try {
            $response = $this->request($address, $settings, $body)->post($address->url);
        } catch (ConnectionException) {
            // its text holds the address
            throw new DeliveryFailed('hata::inbox.errors.unreachable');
        }

        return $response->successful()
            ? new Receipt($response->status())
            : throw new DeliveryFailed('hata::inbox.errors.http', $response->status());
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function request(PublicHttpAddress $address, array $settings, string $body): PendingRequest
    {
        $request = Http::withBody($body, 'application/json')
            ->timeout(self::TIMEOUT_SECONDS)
            ->connectTimeout(self::TIMEOUT_SECONDS)
            ->withUserAgent('Hata')
            ->withOptions([
                'allow_redirects' => false,
                // a proxy from the environment would look the name up itself
                'proxy' => '',
                'curl' => $address->pin() === [] ? [] : [CURLOPT_RESOLVE => $address->pin()],
            ]);

        $secret = self::text($settings, 'secret');

        if ($secret !== '') {
            $timestamp = (string) now()->getTimestamp();
            $request->withHeaders([
                'X-Hata-Timestamp' => $timestamp,
                'X-Hata-Signature' => hash_hmac('sha256', $timestamp.'.'.$body, $secret),
            ]);
        }

        return match (self::text($settings, 'authorization')) {
            'bearer' => $request->withToken(self::text($settings, 'token')),
            'basic' => $request->withBasicAuth(self::text($settings, 'username'), self::text($settings, 'password')),
            default => $request,
        };
    }

    private static function body(InboxMessage $message): string
    {
        return json_encode([
            'event' => 'message.created',
            'form' => [
                'code' => $message->form->code,
                'key' => $message->form->key,
                'name' => $message->form->name,
            ],
            'message' => [
                'number' => $message->number,
                'created_at' => $message->created_at?->toIso8601String(),
                'page_url' => $message->page_url,
                // an object also when it is empty or its names are numbers
                'data' => (object) $message->data,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private static function text(array $settings, string $name): string
    {
        $value = $settings[$name] ?? '';

        return is_string($value) ? $value : '';
    }
}
