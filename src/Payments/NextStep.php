<?php

namespace Hata\Payments;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * Where the buyer goes to pay: `Redirect`, `FormPost` or `ProviderView`. It is stored with the attempt, encrypted, and
 * given again to a buyer who comes back, until `$expiresAt` (a moment that has passed: never given again).
 */
abstract readonly class NextStep
{
    public const int EXTERNAL_ID_MAX = 100;

    /**
     * @param  string|null  $externalId  the provider's id of the attempt, at most 100 characters
     * @param  array<string, mixed>  $data  references of the provider's own that later calls will need
     * @param  CarbonInterface|null  $reuseUntil  where the step goes stale before the attempt ends: then a new attempt is
     *                                            made, and this one is still asked about until `$expiresAt`
     */
    public function __construct(
        public ?string $externalId = null,
        public ?CarbonInterface $expiresAt = null,
        public array $data = [],
        public ?CarbonInterface $reuseUntil = null,
    ) {
        if ($externalId !== null && mb_strlen($externalId) > self::EXTERNAL_ID_MAX) {
            throw new InvalidArgumentException('The external id of a payment attempt is longer than '.self::EXTERNAL_ID_MAX.' characters.');
        }
    }

    /**
     * What the attempt keeps of it.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * Whether a buyer who comes back may be given it again.
     */
    public function isReusable(): bool
    {
        return $this->reuseUntil === null || $this->reuseUntil->isFuture();
    }

    /**
     * The step an attempt kept; null when it is none.
     *
     * @param  array<string, mixed>  $stored
     */
    public static function fromArray(array $stored): ?self
    {
        return match ($stored['step'] ?? null) {
            'redirect' => new Redirect($stored['url']),
            'form' => new FormPost($stored['url'], $stored['fields'], reuseUntil: isset($stored['reuse_until']) ? Date::createFromTimestamp($stored['reuse_until']) : null),
            'view' => new ProviderView($stored['view'], $stored['data']),
            default => null,
        };
    }
}
