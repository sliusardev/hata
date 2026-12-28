<?php

namespace Hata\Livewire\Admin\Security;

use Closure;
use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\TextInput;
use Hata\Security\AddressRefused;
use Hata\Security\Blocklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The action "Block" of the Security pages: a header button with an empty address, or a record's with the record's.
 */
final class BlockAddress
{
    private const array TERMS = ['hour', 'day', 'month', 'forever'];

    /**
     * @param  (Closure(Model): ?string)|null  $address  the record's address, as it is stored
     */
    public static function make(?Closure $address = null): Action
    {
        $action = Action::make('block')
            ->label('hata::security.blocked.block')
            ->icon('no-symbol')
            ->authorize('security.manage')
            ->modalHeading('hata::security.blocked.heading')
            ->modalDescription('hata::security.blocked.description')
            ->modalSubmitActionLabel('hata::security.blocked.block')
            ->schema([
                TextInput::make('network')
                    ->label('hata::security.blocked.network')
                    ->helperText('hata::security.blocked.network_hint')
                    ->placeholder('203.0.113.7')
                    ->maxLength(64)
                    ->required(),
                Select::make('term')
                    ->label('hata::security.blocked.term')
                    ->options(array_combine(self::TERMS, array_map(fn (string $term): string => "hata::security.blocked.terms.{$term}", self::TERMS)))
                    ->selectablePlaceholder(false)
                    ->default('day')
                    ->required(),
                TextInput::make('reason')->label('hata::security.blocked.reason')->helperText('hata::security.blocked.reason_hint'),
            ])
            ->action(fn (array $data, HataUser $user): string => self::block($data, $user));

        if ($address === null) {
            return $action->button()->color('primary');
        }

        return $action
            ->fillForm(fn (Model $record): array => ['network' => $address($record), 'term' => 'day'])
            ->visible(fn (Model $record): bool => ($ip = $address($record)) !== null && ! app(Blocklist::class)->has(explode('/', $ip)[0]));
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private static function block(array $data, HataUser $user): string
    {
        try {
            $blocked = app(Blocklist::class)->add((string) $data['network'], $data['reason'] ?? null, self::until((string) $data['term']), $user, request()->ip(), is_string($server = request()->server('SERVER_ADDR')) ? $server : null);
        } catch (AddressRefused $refused) {
            throw ValidationException::withMessages(['network' => $refused->text()]);
        }

        return (string) __('hata::security.blocked.done', ['address' => $blocked->label()]);
    }

    private static function until(string $term): ?Carbon
    {
        return match ($term) {
            'hour' => now()->addHour(),
            'day' => now()->addDay(),
            'month' => now()->addMonth(),
            default => null,
        };
    }
}
