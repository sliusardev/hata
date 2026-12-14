<?php

namespace Hata\Content\Types\Blocks;

use Hata\Blocks\MenuLink;
use Hata\Content\BlockType;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;

/**
 * The contacts of a business: phones, an e-mail and a map link the same in every language, an address and opening
 * hours written per language.
 */
class ContactsBlock extends BlockType
{
    public function translationPrefix(): string
    {
        return 'hata::';
    }

    public function key(): string
    {
        return 'contacts';
    }

    public function navigationIcon(): string
    {
        return 'phone';
    }

    protected function without(): array
    {
        return [...parent::without(), 'body', 'excerpt', 'author'];
    }

    public function fields(): array
    {
        return [
            Textarea::make('phones')->shared()->label('hata::blocks.fields.phones')->helperText('hata::blocks.fields.phones_help'),
            TextInput::make('email')->email()->shared()->label('hata::blocks.fields.email'),
            Textarea::make('address')->label('hata::blocks.fields.address'),
            Textarea::make('hours')->label('hata::blocks.fields.hours'),
            TextInput::make('map_url')->url()->shared()->label('hata::blocks.fields.map_url')->helperText('hata::blocks.fields.map_url_help'),
        ];
    }

    /**
     * Checked contacts: `phones` a list of `label` (the line as written) and `href` (a tel: link, null for a line
     * with no digits), `email` and `map_url` null unless they are an e-mail and a web address, `address` and `hours`
     * trimmed, null when empty.
     *
     * @return array{phones: list<array{label: string, href: ?string}>, email: ?string, address: ?string, hours: ?string, map_url: ?string}
     */
    public function present(array $fields): array
    {
        $email = $this->text($fields['email'] ?? null);
        $map = $this->text($fields['map_url'] ?? null);

        return [
            'phones' => $this->phones($this->text($fields['phones'] ?? null) ?? ''),
            'email' => $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
            'address' => $this->text($fields['address'] ?? null),
            'hours' => $this->text($fields['hours'] ?? null),
            'map_url' => $map !== null && preg_match('~^https?://~i', $map) === 1 && MenuLink::isAllowedUrl($map) ? $map : null,
        ];
    }

    /**
     * @return list<array{label: string, href: ?string}>
     */
    private function phones(string $lines): array
    {
        $phones = [];

        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $label = trim($line);

            if ($label === '') {
                continue;
            }

            $number = (str_starts_with($label, '+') ? '+' : '').preg_replace('/\D+/', '', $label);

            $phones[] = ['label' => $label, 'href' => in_array($number, ['', '+'], true) ? null : 'tel:'.$number];
        }

        return $phones;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
