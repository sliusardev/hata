<?php

namespace Hata\Actions\Concerns;

use Hata\Contracts\HataUser;
use Hata\Exports\ExportColumn;
use Hata\Exports\ExportFormat;
use Hata\Exports\ExportRequest;
use Hata\Exports\Exports;
use Hata\Forms\Components\CheckboxList;
use Hata\Forms\Components\Radio;
use Hata\Jobs\ExportRecords;
use Hata\Livewire\Admin\ResourceListPage;
use Hata\Resources\Resource;
use Hata\Support\Admin\Lists\ListContext;
use Hata\Tables\ListState;
use Illuminate\Support\Js;
use LogicException;

/**
 * What `ExportAction` and `ExportBulkAction` share: the dialog (the format, the columns) and the start of the export with
 * the list's state, streamed to the browser or, with `queued()`, written by a job that tells the user in the bell.
 */
trait ExportsRecords
{
    use ActsOnResourceRecords;

    protected bool $isQueued = false;

    protected bool $hasColumnMapping = true;

    /**
     * @var list<ExportFormat>
     */
    protected array $formats = [ExportFormat::Xlsx, ExportFormat::Csv, ExportFormat::CsvComma];

    public static function getDefaultName(): ?string
    {
        return 'export';
    }

    protected function setUp(): void
    {
        $this->icon('arrow-down-tray')
            ->guard(fn (HataUser $user, ?ListContext $context): bool => $this->getResource($context)?->getExporter() !== null && $this->getResource($context)->allows('export', $user))
            ->modalHeading('hata::exports.heading')
            ->modalSubmitActionLabel('hata::actions.export')
            ->schema(fn (?ListContext $context): array => $this->exportFields($this->exported($context)))
            ->fillForm(fn (?ListContext $context): array => [
                'format' => $this->formats[0]->value,
                'columns' => array_values(array_map(fn (ExportColumn $column): string => $column->name, array_filter($this->exported($context)->getExporter()::getColumns(), fn (ExportColumn $column): bool => $column->isEnabledByDefault()))),
            ]);
    }

    /**
     * Writes the file in a job and sends the user a notification with a link: for lists that take minutes.
     */
    public function queued(bool $condition = true): static
    {
        $this->isQueued = $condition;

        return $this;
    }

    /**
     * Whether the dialog lets the user choose the columns.
     */
    public function columnMapping(bool $condition = true): static
    {
        $this->hasColumnMapping = $condition;

        return $this;
    }

    /**
     * The formats the dialog offers, the first one chosen.
     *
     * @param  non-empty-list<ExportFormat>  $formats
     */
    public function formats(array $formats): static
    {
        $this->formats = $formats;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<int|string>|null  $keys
     */
    protected function export(array $data, HataUser $user, ?ListContext $context, ?array $keys = null): string
    {
        $resource = $this->exported($context);
        $list = $this->getLivewire();

        if (! $list instanceof ResourceListPage) {
            throw new LogicException('The action [export] works on a resource\'s list only.');
        }

        $all = array_map(fn (ExportColumn $column): string => $column->name, $resource->getExporter()::getColumns());
        $request = new ExportRequest(
            $list->panelId,
            $resource->key(),
            $user->getAuthIdentifier(),
            app()->getLocale(),
            ExportFormat::from((string) ($data['format'] ?? $this->formats[0]->value)),
            $this->hasColumnMapping ? array_values(array_intersect($all, (array) ($data['columns'] ?? []))) : $all,
            new ListState($list->openTabKey(), $list->filters, $list->search, $list->sort, $list->dir),
            $keys,
        );

        if ($this->isQueued) {
            ExportRecords::dispatch($request->toArray())->onQueue(config('hata.exports.queue'));

            return (string) __('hata::exports.queued');
        }

        // not a redirect: the browser downloads the file and the page stays as it is
        $list->js('window.location.assign('.Js::from(app(Exports::class)->url($request)).')');

        return (string) __('hata::exports.started');
    }

    /**
     * @return list<Radio|CheckboxList>
     */
    private function exportFields(Resource $resource): array
    {
        $formats = [];
        $columns = [];

        foreach ($this->formats as $format) {
            $formats[$format->value] = $format->label();
        }

        foreach ($resource->getExporter()::getColumns() as $column) {
            $columns[$column->name] = $column->heading($resource);
        }

        return [
            Radio::make('format')->label('hata::exports.format')->options($formats)->required(),
            ...($this->hasColumnMapping ? [CheckboxList::make('columns')->label('hata::exports.columns')->options($columns)->bulkToggleable()->required()] : []),
        ];
    }

    private function exported(?ListContext $context): Resource
    {
        return $this->getResource($context) ?? throw new LogicException('The action [export] has no resource.');
    }
}
