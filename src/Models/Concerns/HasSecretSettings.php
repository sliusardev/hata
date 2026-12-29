<?php

namespace Hata\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * For a model whose `settings` (cast `encrypted:array`, and hidden) hold the keys of a service.
 *
 * @property array<string, mixed>|null $settings
 *
 * @phpstan-require-extends Model
 */
trait HasSecretSettings
{
    /**
     * The settings, empty when there are none.
     *
     * @return array<string, mixed>
     *
     * @throws DecryptException when they were stored under another `APP_KEY`
     */
    public function readSettings(): array
    {
        return $this->settings ?? [];
    }

    /**
     * Sets the given settings over the stored ones, which stay where nothing is given (a secret left empty in its
     * form). Settings that cannot be read are replaced. Stored secrets that no longer belong to the new settings are not
     * kept (`withoutStaleSecrets()`).
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws ValidationException naming the secrets to type again
     */
    public function mergeSettings(array $changes): static
    {
        try {
            $stored = $this->readSettings();
        } catch (DecryptException) {
            $stored = [];
            // a save compares the new value with the old one, which would try to read it again
            $this->original['settings'] = null;
        }

        $this->settings = [...$this->withoutStaleSecrets($stored, $changes), ...$changes];

        return $this;
    }

    /**
     * The stored settings less the secrets the changes make stale; none unless the model says so.
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     *
     * @throws ValidationException naming the secrets to type again
     */
    protected function withoutStaleSecrets(array $stored, array $changes): array
    {
        return $stored;
    }
}
