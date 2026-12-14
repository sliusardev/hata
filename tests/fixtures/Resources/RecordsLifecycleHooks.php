<?php

namespace Tests\Fixtures\Resources;

use Closure;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * A test resource's lifecycle hooks, each noted in `$log` in the order they ran (`afterCommit` with its operation);
 * the one named by `$throwIn` throws. The mutators run `$mutate[<hook>]` on the data when it is set.
 */
trait RecordsLifecycleHooks
{
    /** @var list<string> */
    public array $log = [];

    public ?string $throwIn = null;

    /** @var array<string, Closure(array<string, mixed>, ?Model): array<string, mixed>> */
    public array $mutate = [];

    /** @var array<string, mixed> what a hook saw, by hook name (`beforeDelete`/`afterDelete`: whether the row is still live) */
    public array $seen = [];

    private function note(string $hook): void
    {
        $this->log[] = $hook;

        if ($this->throwIn === $hook) {
            throw new RuntimeException("{$hook} failed.");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mutated(string $hook, array $data, ?Model $record): array
    {
        $this->note($hook);
        $this->seen[$hook] = $data;

        return isset($this->mutate[$hook]) ? ($this->mutate[$hook])($data, $record) : $data;
    }

    public function beforeFill(?Model $record): void
    {
        $this->note('beforeFill');
    }

    public function mutateFormDataBeforeFill(array $data, Model $record): array
    {
        return $this->mutated('mutateFormDataBeforeFill', $data, $record);
    }

    public function afterFill(array $state, ?Model $record): array
    {
        return $this->mutated('afterFill', $state, $record);
    }

    public function beforeValidate(?Model $record, array $data): void
    {
        $this->note('beforeValidate');
        $this->seen['beforeValidate'] = $data;
    }

    public function afterValidate(?Model $record, array $data): void
    {
        $this->note('afterValidate');
        $this->seen['afterValidate'] = $data;
    }

    public function mutateFormDataBeforeCreate(array $data): array
    {
        return $this->mutated('mutateFormDataBeforeCreate', $data, null);
    }

    public function mutateFormDataBeforeSave(array $data, Model $record): array
    {
        return $this->mutated('mutateFormDataBeforeSave', $data, $record);
    }

    public function beforeCreate(Model $record, array $data): void
    {
        $this->seen['beforeCreate'] = [$record->exists, $data];
        $this->note('beforeCreate');
    }

    public function beforeSave(Model $record, array $data): void
    {
        $this->seen['beforeSave'] = [$record->getAttribute('name') ?? $record->getAttribute('title'), $data];
        $this->note('beforeSave');
    }

    public function afterCreate(Model $record, array $data): void
    {
        $this->seen['afterCreate'] = $record->exists;
        $this->note('afterCreate');
    }

    public function afterSave(Model $record, array $data): void
    {
        $this->note('afterSave');
    }

    public function beforeDelete(Model $record): void
    {
        $this->seen['beforeDelete'] = $record->newQuery()->whereKey($record->getKey())->exists();
        $this->note('beforeDelete');
    }

    public function afterDelete(Model $record): void
    {
        $this->seen['afterDelete'] = $record->newQuery()->whereKey($record->getKey())->exists();
        $this->note('afterDelete');
    }

    public function afterCommit(Model $record, string $operation): void
    {
        $this->note("afterCommit:{$operation}");
    }
}
