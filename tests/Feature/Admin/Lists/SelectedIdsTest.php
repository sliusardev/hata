<?php

use Hata\Livewire\Admin\Concerns\HasListExtensions;
use Hata\Support\Admin\Lists\ListContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A list's selected rows as the keys its model uses: integers for an integer key, strings (a ULID, a UUID) otherwise.
 */
function selectedIdsOf(string $keyType, array $selected): array
{
    $list = new class($keyType)
    {
        use HasListExtensions;

        public function __construct(private string $keyType) {}

        protected function listContext(): ListContext
        {
            throw new LogicException('not used');
        }

        protected function recordQuery(): Builder
        {
            $model = new class extends Model {};
            $model->setKeyType($this->keyType);

            return $model->newQuery();
        }

        protected function forgetList(): void {}

        protected function authorizeList(): void {}

        protected function listActions(string $placement): array
        {
            return [];
        }

        public function ids(): array
        {
            return $this->selectedIds();
        }
    };
    $list->selected = $selected;

    return $list->ids();
}

it('keeps the selected integer keys, dropping what is not a positive integer', function () {
    expect(selectedIdsOf('int', ['3', '3', '7', '0', '-2', 'abc', '1.5']))->toBe([3, 7]);
});

it('keeps string keys as strings for a model keyed by a ULID or UUID', function () {
    expect(selectedIdsOf('string', ['01hzy3k6v2', '01hzy3k6v2', '', '9']))->toBe(['01hzy3k6v2', '9']);
});

it('drops a crafted nested array or other non-key value instead of failing', function () {
    expect(selectedIdsOf('string', ['01hzy3k6v2', ['x'], null, true, 5]))->toBe(['01hzy3k6v2', '5'])
        ->and(selectedIdsOf('int', [['3'], '4']))->toBe([4]);
});
