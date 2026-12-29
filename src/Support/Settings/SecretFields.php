<?php

namespace Hata\Support\Settings;

use Hata\Forms\Components\Section;
use Hata\Forms\Components\TextInput;

/**
 * The secrets among the fields of a channel or a payment provider: its `password()` inputs.
 */
final class SecretFields
{
    /**
     * @param  array<mixed>  $schema
     * @return list<TextInput>
     */
    public static function in(array $schema): array
    {
        $secrets = [];

        foreach ($schema as $item) {
            if ($item instanceof Section) {
                array_push($secrets, ...self::in($item->fields));
            } elseif ($item instanceof TextInput && $item->isPassword) {
                $secrets[] = $item;
            }
        }

        return $secrets;
    }
}
