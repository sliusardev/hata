<?php

namespace Hata\Inbox\Channels;

use Closure;
use Hata\Forms\Components\TextInput;
use Hata\Inbox\DeliveryFailed;
use Hata\Inbox\MessageText;
use Hata\Models\InboxMessage;
use Illuminate\Support\Str;

/**
 * The message as plain text to the Slack channel of an incoming webhook
 * (https://docs.slack.dev/messaging/sending-messages-using-incoming-webhooks). Whoever has its address may post, so the
 * address is a secret.
 */
final class SlackChannel implements Channel
{
    private const string URL = '~^https://hooks\.slack\.com/services/[A-Za-z0-9]+/[A-Za-z0-9]+/[A-Za-z0-9]+$~D';

    /**
     * What Slack advises; a longer text may be split.
     */
    private const int TEXT_MAX = 4000;

    /**
     * Its answers that mean the webhook is of no use any more.
     */
    private const array GONE = ['no_service', 'no_service_id', 'no_active_hooks', 'no_team', 'team_disabled', 'invalid_token', 'channel_not_found', 'user_not_found'];

    private const array DENIED = ['action_prohibited', 'posting_to_general_channel_denied'];

    public static function type(): string
    {
        return 'slack';
    }

    public function label(): string
    {
        return 'Slack';
    }

    public function schema(): array
    {
        return [
            TextInput::make('url')
                ->label('hata::inbox.channels.slack.url')
                ->helperText('hata::inbox.channels.slack.url_hint')
                ->password()
                ->revealable()
                ->required()
                ->rules([function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || preg_match(self::URL, trim($value)) !== 1) {
                        $fail(__('hata::inbox.channels.slack.url_invalid'));
                    }
                }]),
        ];
    }

    public function target(array $settings): string
    {
        return 'hooks.slack.com/…';
    }

    public function send(InboxMessage $message, array $settings): Receipt
    {
        $url = is_string($settings['url'] ?? null) ? trim($settings['url']) : '';

        if (preg_match(self::URL, $url) !== 1) {
            throw new DeliveryFailed('hata::inbox.errors.slack_gone', final: true);
        }

        $response = OutgoingRequest::post(OutgoingRequest::make(), $url, [
            // these three are Slack's own signs: escaped, `<!channel>` and `<@U1>` are only text
            'text' => strtr(MessageText::of($message, self::TEXT_MAX), ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;']),
            'mrkdwn' => false,
            'unfurl_links' => false,
            'unfurl_media' => false,
        ]);

        if ($response->successful()) {
            return new Receipt($response->status());
        }

        $said = Str::limit(trim($response->body()), 64, '');

        throw match (true) {
            $said === 'channel_is_archived' => new DeliveryFailed('hata::inbox.errors.slack_archived', $response->status(), final: true),
            in_array($said, self::DENIED, true) => new DeliveryFailed('hata::inbox.errors.slack_denied', $response->status(), final: true),
            in_array($said, self::GONE, true) => new DeliveryFailed('hata::inbox.errors.slack_gone', $response->status(), final: true),
            default => new DeliveryFailed('hata::inbox.errors.http', $response->status()),
        };
    }
}
