<?php

namespace Hata\Livewire\Admin\Media;

use Closure;
use Hata\Actions\Media\CreateFolder;
use Hata\Actions\Media\DeleteFolder;
use Hata\Actions\Media\DeleteMedia;
use Hata\Actions\Media\MoveFolder;
use Hata\Actions\Media\MoveMedia;
use Hata\Actions\Media\PruneMediaDeletions;
use Hata\Actions\Media\RenameFolder;
use Hata\Actions\Media\ReplaceMediaFile;
use Hata\Actions\Media\RestoreOriginal;
use Hata\Actions\Media\UpdateMedia;
use Hata\Actions\Media\ZipMedia;
use Hata\Contracts\HataUser;
use Hata\Exceptions\MediaChangedException;
use Hata\Exceptions\MediaUploadException;
use Hata\Livewire\Forms\MediaDetailsForm;
use Hata\Models\Media;
use Hata\Models\MediaFolder;
use Hata\Models\MediaUsage;
use Hata\Notifications\Notification;
use Hata\Pages\Page;
use Hata\Support\Media\MediaFilters;
use Hata\Support\Media\MediaIds;
use Hata\Support\Media\StoreUploadedMedia;
use Hata\Support\Media\UploaderConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;
use ZipArchive;

/**
 * The media library (`/admin/media`, decision 53): Hata's own page `media`, its shell (route, menu item, permission,
 * title, width) from `Page`, its own view (`hata::admin.media.index`) with the islands `bulk`, `files` and `details`.
 * It uses none of the page's table, form or actions.
 *
 * @property-read Media|null $selectedMedia
 * @property-read EloquentCollection<int, MediaUsage> $selectedUsages
 * @property-read EloquentCollection<int, Media> $deletingMedia
 * @property-read EloquentCollection<int, MediaUsage> $deletingUsages
 * @property-read MediaFolder|null $movingFolder
 * @property-read list<array{id: int, name: string, depth: int, parent: int|null}> $moveFolderTargets
 * @property-read array{locale: string, forms: array<int, string>} $dragLabels
 * @property-read MediaFolder|null $deletingFolder
 * @property-read array{folders: int, files: int, used: int}|null $folderDeletionSummary
 * @property-read LengthAwarePaginator<int, Media> $media
 * @property-read array<int, array{folder: MediaFolder, depth: int}> $folders
 * @property-read array<int, array{folder: MediaFolder, depth: int}> $folderList
 * @property-read Collection<int, MediaFolder> $subfolders
 * @property-read bool $hasSubfolders
 * @property-read array<string, string> $months
 * @property-read MediaFolder|null $currentFolder
 * @property-read Collection<int, MediaFolder> $breadcrumb
 * @property-read array{all: int, none: int} $totals
 * @property-read array<string, mixed> $uploaderConfig
 */
final class MediaLibraryPage extends Page
{
    use WithFileUploads {
        _startUpload as startTemporaryUpload;
        _finishUpload as finishTemporaryUpload;
    }

    private const array SORTABLE = ['created_at', 'name', 'size'];

    private const array VIEWS = ['grid', 'list'];

    /**
     * Files the grid shows at first and adds on "Show more".
     */
    public const int GRID_STEP = 40;

    /**
     * The most files the grid shows at once; past this, the list view pages through them.
     */
    public const int GRID_MAX = 400;

    /**
     * Files per page of the list view.
     */
    public const int LIST_PER_PAGE = 25;

    private const array FILTERS = ['folder', 'search', 'type', 'month', 'unused'];

    /**
     * null = all files, 'none' = files without a folder, otherwise a folder id.
     */
    #[Url]
    public ?string $folder = null;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    /**
     * '' or a month as Y-m in the admin timezone.
     */
    #[Url(except: '')]
    public string $month = '';

    #[Url(except: false)]
    public bool $unused = false;

    #[Url(except: 'grid')]
    public string $view = 'grid';

    #[Url(except: 'created_at')]
    public string $sortBy = 'created_at';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    #[Locked]
    public int $gridLimit = self::GRID_STEP;

    /**
     * The file open in the details panel. Changed only through select(), so the unsaved-changes guard can't be skipped.
     */
    #[Locked]
    public ?int $selectedId = null;

    /**
     * The file a Shift + click selects from: the one picked last.
     */
    #[Locked]
    public ?int $selectionAnchor = null;

    public MediaDetailsForm $details;

    /**
     * The details form as it was loaded, to detect unsaved changes.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $savedDetails = [];

    /**
     * The file to open once unsaved changes are discarded; 0 closes the panel.
     */
    #[Locked]
    public ?int $pendingSelectId = null;

    public bool $showDiscardModal = false;

    /**
     * Files the open delete confirmation is about (one file, or the bulk selection).
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $deletingIds = [];

    public bool $showDeleteModal = false;

    public string $folderName = '';

    /**
     * The folder the name dialog renames; null when it creates a new one.
     */
    #[Locked]
    public ?int $renamingFolderId = null;

    public bool $showFolderModal = false;

    #[Locked]
    public ?int $movingFolderId = null;

    /**
     * The folder the "Move to…" dialog picked as the new parent; '' is the top level.
     */
    public string $moveFolderTarget = '';

    public bool $showMoveFolderModal = false;

    #[Locked]
    public ?int $deletingFolderId = null;

    /**
     * The folder name typed to confirm deleting a folder with many files.
     */
    public string $confirmName = '';

    public bool $showFolderDeleteModal = false;

    /**
     * Files picked for bulk actions. Ids come from the client, so every use re-checks them.
     *
     * @var array<int, int>
     */
    public array $selected = [];

    /**
     * Whether a click on a grid tile selects it for bulk actions instead of opening its details.
     */
    public bool $selecting = false;

    /**
     * The file the upload queue just sent with $wire.upload(); storeUpload() turns it into a library file.
     */
    public ?TemporaryUploadedFile $upload = null;

    /**
     * Size of the file the user picked, before the browser shrank it.
     */
    public ?int $uploadPickedSize = null;

    /**
     * Extension of the file the user picked, before the browser converted it (e.g. HEIC to JPEG).
     */
    public ?string $uploadPickedExtension = null;

    /**
     * The folder that was open when the file was queued (null = no folder), so switching folders mid-queue doesn't move it.
     */
    public ?int $uploadFolderId = null;

    /**
     * The file the details panel's "Replace" just sent with $wire.upload(); replaceConfirmed() puts it in place of the open file.
     */
    public ?TemporaryUploadedFile $replacement = null;

    public ?int $replacementPickedSize = null;

    public ?string $replacementPickedExtension = null;

    /**
     * The file the open replace confirmation is about.
     */
    #[Locked]
    public ?int $replacingId = null;

    public bool $showReplaceModal = false;

    /**
     * The file the open restore confirmation is about.
     */
    #[Locked]
    public ?int $restoringId = null;

    public bool $showRestoreModal = false;

    /**
     * The open folder after a subfolder was created in it, so the tree expands it and shows the new folder.
     * Forgotten as soon as another folder is opened.
     */
    #[Locked]
    public ?int $expandFolderId = null;

    /**
     * This request's calls and property updates of this component (see requestChanges()); false until asked.
     *
     * @var array{calls: int, updates: int}|null|false
     */
    protected array|null|false $requestChanges = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Media::class);

        // At most once an hour, after the response is sent: replaced cloud files whose delay is over.
        if (Cache::add(PruneMediaDeletions::PAGE_GUARD, true, now()->addHour())) {
            defer(function (): void {
                try {
                    app(PruneMediaDeletions::class)->handle(PruneMediaDeletions::PAGE_LIMIT);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }

        $this->forgetMissingFolder();

        if (! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'grid';
        }
    }

    public function updated(string $property): void
    {
        if ($property === 'folder') {
            $this->expandFolderId = null;
            $this->forgetMissingFolder();
        }

        if ($property === 'view' && ! in_array($this->view, self::VIEWS, true)) {
            $this->view = 'grid';
        }

        if (in_array($property, [...self::FILTERS, 'view'], true)) {
            $this->resetPage();
            $this->gridLimit = self::GRID_STEP;
        }

        if (in_array($property, self::FILTERS, true)) {
            $this->selected = [];
            $this->closeDetailsWhenHidden(askFirst: $property === 'folder');
        }

        if ($property === 'selected' || str_starts_with($property, 'selected.')) {
            $this->selected = MediaIds::existing($this->selected);
        }
    }

    /**
     * Only the "upload" property (with media.upload) and the "replacement" property (with media.edit on the open file)
     * take temporary uploads, one file at a time.
     *
     * Renderless like Livewire's own method (an override doesn't inherit the attribute): starting a transfer
     * changes nothing the server renders.
     *
     * @param  array<int, mixed>  $fileInfo
     */
    #[Renderless]
    public function _startUpload(string $name, array $fileInfo, bool $isMultiple): void
    {
        abort_unless(in_array($name, ['upload', 'replacement'], true) && ! $isMultiple, 403);

        if ($name === 'replacement') {
            $media = $this->selectedMedia;

            abort_if($media === null, 403);
            $this->authorize('update', $media);
        } else {
            $this->authorize('create', Media::class);
        }

        $this->startTemporaryUpload($name, $fileInfo, $isMultiple);
    }

    /**
     * Renderless, unlike Livewire's own method: the queue is drawn by the browser, and a finished replacement is
     * followed by confirmReplace(), which renders. The attribute only skips the render when every call of the
     * request is renderless, so an action sent along with it still gets its page.
     *
     * @param  string  $name
     * @param  iterable<int, string>  $tmpPath
     * @param  bool  $isMultiple
     * @param  bool  $append
     */
    #[Renderless]
    public function _finishUpload($name, $tmpPath, $isMultiple, $append = true): void
    {
        $this->finishTemporaryUpload($name, $tmpPath, $isMultiple, $append);
    }

    /**
     * Turn the file the upload queue just sent into a library file in the folder it was queued in.
     * A rejected file returns its error text instead of throwing, so the queue shows it on the tile and goes on.
     *
     * With $defer the page isn't rendered: the queue keeps the file's tile itself and refreshes the page once for
     * several files (resources/js/media-uploader.js), instead of re-rendering the whole library after each one.
     *
     * @return array{ok: bool, id?: int, name?: string, meta?: string, error?: string}
     */
    public function storeUpload(StoreUploadedMedia $storeUploadedMedia, bool $defer = false): array
    {
        $this->authorize('create', Media::class);

        // Only when nothing else rides along: another action in the same request still needs its render.
        if ($defer && ($this->requestChanges()['calls'] ?? 0) === 1) {
            $this->skipRender();
        }

        $file = $this->upload;
        $pickedSize = $this->uploadPickedSize !== null && $this->uploadPickedSize > 0 ? $this->uploadPickedSize : null;
        $pickedExtension = $this->uploadPickedExtension;
        $folderId = $this->uploadFolderId;
        $this->reset('upload', 'uploadPickedSize', 'uploadPickedExtension', 'uploadFolderId');

        if (! $file instanceof TemporaryUploadedFile) {
            return ['ok' => false, 'error' => __('hata::media.upload.failed')];
        }

        $result = $storeUploadedMedia->handle($this->actor(), $file, $folderId, $pickedSize, $pickedExtension);

        if ($result['ok']) {
            unset($this->media, $this->totals, $this->folders, $this->months);
        }

        return $result;
    }

    /**
     * Ask before replacing the open file with the one just uploaded; replaceConfirmed() then does it.
     */
    public function confirmReplace(): void
    {
        $media = $this->selectedMedia;

        if ($media === null || ! $this->replacement instanceof TemporaryUploadedFile) {
            return;
        }

        if (! $this->authorizedOrToast('update', $media)) {
            $this->forgetReplacement();

            return;
        }

        $this->replacingId = $media->id;
        $this->showReplaceModal = true;
    }

    /**
     * Replace the file of the open confirmation. Errors come back as a danger toast and in the result.
     *
     * @return array{ok: bool, error?: string}
     */
    public function replaceConfirmed(ReplaceMediaFile $replaceMediaFile): array
    {
        $file = $this->replacement;
        $media = $this->replacingId === null ? null : Media::query()->find($this->replacingId);
        $pickedSize = $this->replacementPickedSize !== null && $this->replacementPickedSize > 0 ? $this->replacementPickedSize : null;
        $pickedExtension = $this->replacementPickedExtension;

        $this->showReplaceModal = false;
        $this->reset('replacement', 'replacementPickedSize', 'replacementPickedExtension', 'replacingId');

        if (! $file instanceof TemporaryUploadedFile || $media === null) {
            $file?->delete();

            return ['ok' => false];
        }

        try {
            $replaceMediaFile->handle($this->actor(), $media, $file, $pickedSize, $pickedExtension);
        } catch (MediaUploadException $exception) {
            Notification::refused($exception)->send();

            return ['ok' => false, 'error' => $exception->getMessage()];
        } catch (MediaChangedException $exception) {
            Notification::refused($exception->userMessage())->send();

            return ['ok' => false, 'error' => $exception->userMessage()];
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return ['ok' => false, 'error' => __('hata::media.errors.forbidden')];
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title(__('hata::media.replace.failed'))->danger()->send();

            return ['ok' => false, 'error' => __('hata::media.replace.failed')];
        } finally {
            $file->delete();
        }

        $this->refreshAfterFileChange();
        Notification::make()->title(__('hata::media.replace.done'))->success()->send();

        return ['ok' => true];
    }

    /**
     * Ask before restoring the open file's original; restoreConfirmed() then does it.
     */
    public function confirmRestore(): void
    {
        $media = $this->selectedMedia;

        if ($media === null || ! $this->authorizedOrToast('update', $media)) {
            return;
        }

        if ($media->original_path === null || $media->original_path === '') {
            return;
        }

        $this->restoringId = $media->id;
        $this->showRestoreModal = true;
    }

    public function restoreConfirmed(RestoreOriginal $restoreOriginal): void
    {
        $media = $this->restoringId === null ? null : Media::query()->find($this->restoringId);

        $this->showRestoreModal = false;
        $this->restoringId = null;

        if ($media === null) {
            return;
        }

        try {
            $restoreOriginal->handle($this->actor(), $media);
        } catch (ValidationException $exception) {
            Notification::make()->title($exception->errors()['original'][0] ?? __('hata::media.restore.failed'))->danger()->send();

            return;
        } catch (MediaChangedException $exception) {
            Notification::refused($exception->userMessage())->send();

            return;
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()->title(__('hata::media.restore.failed'))->danger()->send();

            return;
        }

        $this->refreshAfterFileChange();
        Notification::make()->title(__('hata::media.restore.done'))->success()->send();
    }

    /**
     * Ctrl/Cmd + click ("toggle") adds a file to the selection or takes it out; Shift + click ("range")
     * selects every file shown between the last clicked one and this one, in the order they're shown.
     */
    public function pick(int $id, string $mode, bool $narrow = false): void
    {
        if ($mode !== 'range') {
            $this->toggleSelected($id, $narrow);

            return;
        }

        $this->renderOnly($narrow, 'files', 'bulk');

        $shown = $this->media->getCollection()->modelKeys();
        $from = $this->selectionAnchor === null ? false : array_search($this->selectionAnchor, $shown, true);
        $to = array_search($id, $shown, true);

        if ($from === false || $to === false) {
            $this->toggleSelected($id, $narrow);

            return;
        }

        $range = array_slice($shown, min($from, $to), abs($to - $from) + 1);
        $this->selected = MediaIds::existing([...$this->selected, ...$range]);
    }

    /**
     * The mouse box in the grid: selects the files it touched, added to the selection with
     * Shift or Ctrl/Cmd held, otherwise in place of it.
     *
     * @param  array<int|string>  $ids
     */
    public function selectBox(array $ids, bool $add = false, bool $narrow = false): void
    {
        $this->renderOnly($narrow, 'files', 'bulk');
        $ids = MediaIds::normalize($ids);

        $this->selected = MediaIds::existing($add ? [...$this->selected, ...$ids] : $ids);

        if ($ids !== []) {
            $this->selectionAnchor = end($ids);
        }
    }

    /**
     * A list checkbox ticked or unticked by hand becomes the anchor for the next Shift + click.
     *
     * @param  mixed  $value  the whole new selection (a nested "selected.N" update is ignored)
     */
    public function updatingSelected(mixed $value, ?string $key = null): void
    {
        if ($key !== null || ! is_array($value)) {
            return;
        }

        $changed = array_merge(
            array_diff(MediaIds::normalize($value), $this->selected),
            array_diff($this->selected, MediaIds::normalize($value)),
        );

        if (count($changed) === 1) {
            $this->selectionAnchor = (int) reset($changed);
        }
    }

    /**
     * Add a file to the bulk selection or take it out ("Select several" in the grid).
     */
    public function toggleSelected(int $id, bool $narrow = false): void
    {
        $this->renderOnly($narrow, 'files', 'bulk');
        $this->selectionAnchor = $id;

        if (in_array($id, $this->selected, true)) {
            $this->selected = array_values(array_diff($this->selected, [$id]));

            return;
        }

        $this->selected = MediaIds::existing([...$this->selected, $id]);
    }

    /**
     * Select every file shown on this page, or unselect them when all of them already are.
     */
    public function togglePageSelection(bool $narrow = false): void
    {
        $this->renderOnly($narrow, 'files', 'bulk');
        $pageIds = $this->media->getCollection()->modelKeys();

        $this->selected = array_diff($pageIds, $this->selected) === []
            ? array_values(array_diff($this->selected, $pageIds))
            : MediaIds::existing([...$this->selected, ...$pageIds]);
    }

    public function toggleSelecting(): void
    {
        $this->selecting = ! $this->selecting;
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selecting = false;
        $this->selectionAnchor = null;
    }

    /**
     * Ask before deleting the selected files; deleteConfirmed() then deletes them.
     */
    public function confirmBulkDelete(): void
    {
        $ids = MediaIds::existing($this->selected);
        $this->selected = $ids;

        if ($ids === []) {
            return;
        }

        if (! $this->authorizedOrToast('delete', Media::query()->findOrFail($ids[0]))) {
            return;
        }

        $this->deletingIds = $ids;
        unset($this->deletingMedia, $this->deletingUsages);
        $this->showDeleteModal = true;
    }

    /**
     * Download the selected files as one ZIP archive: the browser goes to the admin.media.zip route, which streams it.
     */
    public function downloadZip(): void
    {
        $this->authorize('viewAny', Media::class);

        $ids = MediaIds::existing($this->selected);

        if ($ids === [] || ! class_exists(ZipArchive::class)) {
            return;
        }

        if (count($ids) > ZipMedia::MAX_FILES) {
            Notification::make()->title(__('hata::media.bulk.zip_too_large', ['files' => ZipMedia::MAX_FILES]))->danger()->send();

            return;
        }

        $this->redirect(route('admin.media.zip', ['ids' => $ids]));
    }

    public function sortFiles(string $column, bool $narrow = false): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        // The page links are outside the islands, so going back to page 1 needs the whole page.
        $this->renderOnly($narrow && $this->getPage() === 1, 'files');
        $this->resetPage();
    }

    public function showMore(bool $narrow = false): void
    {
        $this->renderOnly($narrow, 'files');
        $this->gridLimit = min($this->gridLimit + self::GRID_STEP, self::GRID_MAX);
    }

    /**
     * Open a file in the details panel, or ask first when the open one has unsaved changes.
     */
    public function select(int $id, bool $narrow = false): void
    {
        $this->authorize('viewAny', Media::class);
        $this->selectionAnchor = $id;

        if ($id === $this->selectedId) {
            $this->renderOnly($narrow);

            return;
        }

        if (! Media::query()->whereKey($id)->exists()) {
            return;
        }

        if ($this->hasUnsavedDetails()) {
            $this->pendingSelectId = $id;
            $this->showDiscardModal = true;

            return;
        }

        $this->openDetails($id);
        $this->renderOnly($narrow, 'files', 'details');
    }

    /**
     * Close the details panel (the × button, a click on empty space, Escape), or ask first when it has unsaved changes.
     */
    public function closeDetails(bool $narrow = false): void
    {
        if ($this->selectedId === null) {
            $this->renderOnly($narrow);

            return;
        }

        if ($this->closeDetailsOrAsk()) {
            $this->renderOnly($narrow, 'files', 'details');
        }
    }

    /**
     * Whether the panel closed; false when it has unsaved changes and the discard dialog was opened instead.
     */
    private function closeDetailsOrAsk(): bool
    {
        if ($this->hasUnsavedDetails()) {
            $this->pendingSelectId = 0;
            $this->showDiscardModal = true;

            return false;
        }

        $this->openDetails(null);

        return true;
    }

    /**
     * With $narrow, render only the named islands (none: nothing) instead of the whole page. The browser passes
     * true for the hot actions (a tile or row click, the mouse box, a checkbox, "Show more", a sort, closing the
     * panel), so a click in a grid of hundreds of tiles runs the files' query and the panel's, not the folder
     * tree, counters and months. Everything else renders the whole page as usual: other actions, these without
     * the flag, and a request that carries anything besides this one call, because a second call or a property
     * update may change something outside the islands.
     */
    private function renderOnly(bool $narrow, string ...$islands): void
    {
        $changes = $narrow ? $this->requestChanges() : null;

        if ($changes === null || $changes['calls'] !== 1 || $changes['updates'] !== 0) {
            return;
        }

        $this->skipRender();

        foreach ($islands as $island) {
            parent::triggerImplicitIslandRender($island);
        }
    }

    /**
     * How many action calls and property updates this request carries for this component, read from Livewire's
     * update payload; null when it can't be read (the payload's shape changed), which callers treat as "render
     * the whole page".
     *
     * @return array{calls: int, updates: int}|null
     */
    private function requestChanges(): ?array
    {
        if ($this->requestChanges !== false) {
            return $this->requestChanges;
        }

        $components = array_values((array) request()->input('components', []));

        // The usual request has one component; only a bundled one needs its snapshots read to find ours.
        $own = count($components) === 1 ? $components[0] : collect($components)->first(
            fn (mixed $component): bool => data_get(json_decode((string) data_get($component, 'snapshot', ''), true), 'memo.id') === $this->getId(),
        );

        return $this->requestChanges = is_array($own) && is_array($own['calls'] ?? null)
            ? ['calls' => count($own['calls']), 'updates' => count((array) ($own['updates'] ?? []))]
            : null;
    }

    /**
     * Livewire calls this after an action started by a wire: directive inside an island, and would then render
     * only that island (and send such actions in parallel with the page's other requests). Here the islands are
     * render targets only, so nothing inside them uses a wire: action (Alpine calls $wire instead, see the
     * partials); should one be added, it renders the whole page, because most actions change something outside
     * their island (a dialog, the folder tree, the counters).
     *
     * @param  string  $name
     * @param  string  $mode
     * @param  bool  $mount
     */
    public function triggerImplicitIslandRender($name, $mode = 'morph', $mount = false): void {}

    /**
     * Drop the unsaved changes and go where the user asked to.
     */
    public function discardChanges(): void
    {
        $target = $this->pendingSelectId ?? $this->selectedId;

        $this->showDiscardModal = false;
        $this->pendingSelectId = null;
        $this->openDetails($target === 0 ? null : $target);
    }

    public function saveDetails(UpdateMedia $updateMedia): void
    {
        $media = $this->selectedMedia;

        if ($media === null) {
            return;
        }

        $this->resetErrorBag();

        try {
            $updateMedia->handle($this->actor(), $media, $this->details->payload());
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('details.'.$field, $messages[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->openDetails($media->id);
        unset($this->media, $this->totals, $this->folders);
        $this->closeDetailsWhenHidden();
        Notification::make()->title(__('hata::media.messages.saved'))->success()->send();
    }

    #[Computed]
    public function selectedMedia(): ?Media
    {
        if ($this->selectedId === null) {
            return null;
        }

        return Media::query()->with('uploader')->withCount('usages')->find($this->selectedId);
    }

    /**
     * The places the open file is used in, as far as the panel names them (`usages_count` counts all).
     *
     * @return EloquentCollection<int, MediaUsage>
     */
    #[Computed]
    public function selectedUsages(): EloquentCollection
    {
        $media = $this->selectedMedia;

        return $media === null || (int) $media->usages_count === 0 ? new EloquentCollection : MediaUsage::shownFor($media->id);
    }

    public function confirmDelete(int $id): void
    {
        $media = Media::query()->find($id);

        if ($media === null) {
            return;
        }

        if (! $this->authorizedOrToast('delete', $media)) {
            return;
        }

        $this->deletingIds = [$media->id];
        unset($this->deletingMedia, $this->deletingUsages);
        $this->showDeleteModal = true;
    }

    /**
     * Delete the files the open confirmation is about.
     */
    public function deleteConfirmed(DeleteMedia $deleteMedia): void
    {
        $items = $this->deletingMedia;

        $this->showDeleteModal = false;
        $this->deletingIds = [];

        if ($items->isEmpty()) {
            return;
        }

        try {
            $count = $deleteMedia->handle($this->actor(), $items);
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->forgetDeletedMedia();
        Notification::make()->title(trans_choice('hata::media.messages.deleted', $count))->success()->send();
    }

    /**
     * @return EloquentCollection<int, Media>
     */
    #[Computed]
    public function deletingMedia(): EloquentCollection
    {
        if ($this->deletingIds === []) {
            return new EloquentCollection;
        }

        return Media::query()->withCount('usages')->whereKey($this->deletingIds)->get();
    }

    /**
     * The places the one file being deleted is used in, as far as the dialog names them; none for several files, whose
     * dialog counts the used ones.
     *
     * @return EloquentCollection<int, MediaUsage>
     */
    #[Computed]
    public function deletingUsages(): EloquentCollection
    {
        $media = $this->deletingMedia->count() === 1 ? $this->deletingMedia->first() : null;

        return $media === null || (int) $media->usages_count === 0 ? new EloquentCollection : MediaUsage::shownFor($media->id);
    }

    /**
     * Forget what a closed or cancelled delete dialog was about, so a later call can't act on it.
     */
    public function cancelPending(): void
    {
        $this->showDeleteModal = false;
        $this->deletingIds = [];
        $this->showFolderDeleteModal = false;
        $this->deletingFolderId = null;
        $this->showMoveFolderModal = false;
        $this->movingFolderId = null;
        $this->moveFolderTarget = '';
        $this->confirmName = '';
        $this->resetErrorBag('confirmName');
        $this->showReplaceModal = false;
        $this->forgetReplacement();
        $this->showRestoreModal = false;
        $this->restoringId = null;
    }

    /**
     * Move files into a folder (null = "No folder"); dropping tiles onto a folder calls this.
     *
     * @param  array<int, mixed>  $ids
     */
    public function moveTo(array $ids, ?int $folderId, MoveMedia $moveMedia): void
    {
        $ids = MediaIds::normalize($ids);

        $folder = $folderId === null ? null : MediaFolder::query()->find($folderId);
        $items = Media::query()->whereKey($ids)->get();

        if (($folderId !== null && $folder === null) || $items->isEmpty()) {
            return;
        }

        try {
            $moveMedia->handle($this->actor(), $items, $folder);
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->selected = array_values(array_diff($this->selected, $items->modelKeys()));

        if ($this->selectedId !== null && in_array($this->selectedId, $ids, true)) {
            $folderValue = $folder === null ? '' : (string) $folder->id;
            $this->details->folder_id = $folderValue;
            $this->savedDetails['folder_id'] = $folderValue;
        }

        unset($this->folders, $this->folderList, $this->totals, $this->media);
        $this->closeDetailsWhenHidden();
        Notification::make()->title(trans_choice('hata::media.messages.moved', $items->count()))->success()->send();
    }

    /**
     * "Move to…" in the bulk bar: moves every selected file into the folder (null = no folder).
     */
    public function moveSelected(?int $folderId, MoveMedia $moveMedia): void
    {
        $this->moveTo($this->selected, $folderId, $moveMedia);
    }

    public function openNewFolder(): void
    {
        if (! $this->authorizedOrToast('manageFolders', Media::class)) {
            return;
        }

        $this->renamingFolderId = null;
        $this->folderName = '';
        $this->resetErrorBag('folderName');
        $this->showFolderModal = true;
    }

    public function openRenameFolder(int $id): void
    {
        if (! $this->authorizedOrToast('manageFolders', Media::class)) {
            return;
        }

        $folder = MediaFolder::query()->find($id);

        if ($folder === null) {
            return;
        }

        $this->renamingFolderId = $folder->id;
        $this->folderName = $folder->name;
        $this->resetErrorBag('folderName');
        $this->showFolderModal = true;
    }

    /**
     * Submit the folder name dialog.
     */
    public function saveFolder(): void
    {
        $this->renamingFolderId === null
            ? $this->createFolder($this->folderName)
            : $this->renameFolder($this->renamingFolderId, $this->folderName);
    }

    /**
     * Create a folder inside the open one ("All files" and "No folder" create at the top level).
     */
    public function createFolder(string $name): void
    {
        $this->runFolderAction(function () use ($name): void {
            app(CreateFolder::class)->handle($this->actor(), $name, $this->currentFolder);
            $this->expandFolderId = $this->currentFolder?->id;
        }, __('hata::media.messages.folder_created'));
    }

    public function renameFolder(int $id, string $name): void
    {
        $folder = MediaFolder::query()->find($id);

        if ($folder === null) {
            return;
        }

        $this->runFolderAction(function () use ($folder, $name): void {
            app(RenameFolder::class)->handle($this->actor(), $folder, $name);
        }, __('hata::media.messages.folder_renamed'));
    }

    /**
     * Move a folder under another one (null = top level); dropping a folder onto a folder calls this.
     */
    public function moveFolder(int $id, ?int $targetId): void
    {
        $folder = MediaFolder::query()->find($id);
        $target = $targetId === null ? null : MediaFolder::query()->find($targetId);

        if ($folder === null || ($targetId !== null && $target === null)) {
            unset($this->folders, $this->folderList, $this->currentFolder, $this->breadcrumb, $this->subfolders, $this->hasSubfolders);

            return;
        }

        if ($folder->parent_id === $target?->id) {
            return;
        }

        try {
            app(MoveFolder::class)->handle($this->actor(), $folder, $target);
        } catch (ValidationException $exception) {
            Notification::make()->title(collect($exception->errors())->flatten()->first() ?? __('hata::media.errors.folder_into_itself'))->danger()->send();

            return;
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->expandFolderId = $target?->id;
        unset($this->folders, $this->folderList, $this->currentFolder, $this->breadcrumb, $this->subfolders, $this->hasSubfolders);
        Notification::make()->title(__('hata::media.messages.folder_moved'))->success()->send();
    }

    public function openMoveFolder(int $id): void
    {
        if (! $this->authorizedOrToast('manageFolders', Media::class)) {
            return;
        }

        $folder = MediaFolder::query()->find($id);

        if ($folder === null) {
            return;
        }

        $this->movingFolderId = $folder->id;
        $this->moveFolderTarget = '';
        unset($this->moveFolderTargets, $this->movingFolder);
        $this->showMoveFolderModal = true;
    }

    /**
     * Submit the "Move to…" dialog of a folder.
     */
    public function moveFolderConfirmed(): void
    {
        $id = $this->movingFolderId;

        if ($id === null) {
            $this->showMoveFolderModal = false;

            return;
        }

        if ($this->moveFolderTarget === '') {
            return;
        }

        $targetId = $this->moveFolderTarget === 'top' ? null : (int) $this->moveFolderTarget;

        $this->moveFolder($id, $targetId);
        $this->showMoveFolderModal = false;
        $this->movingFolderId = null;
        $this->moveFolderTarget = '';
    }

    /**
     * The folder of the "Move to…" dialog.
     */
    #[Computed]
    public function movingFolder(): ?MediaFolder
    {
        return $this->movingFolderId === null ? null : MediaFolder::query()->find($this->movingFolderId);
    }

    /**
     * Where the folder of the "Move to…" dialog can go: every folder but itself and its descendants, in tree order.
     *
     * @return list<array{id: int, name: string, depth: int, parent: int|null}>
     */
    #[Computed]
    public function moveFolderTargets(): array
    {
        $moving = $this->movingFolder;

        if ($moving === null) {
            return [];
        }

        $excluded = [$moving->id, ...$moving->descendantIds()];
        $targets = [];

        foreach ($this->folderList as $row) {
            if (! in_array($row['folder']->id, $excluded, true)) {
                $targets[] = [
                    'id' => $row['folder']->id,
                    'name' => $row['folder']->name,
                    'depth' => $row['depth'],
                    'parent' => $row['folder']->parent_id,
                ];
            }
        }

        return $targets;
    }

    public function confirmFolderDelete(int $id): void
    {
        $folder = MediaFolder::query()->find($id);

        if ($folder === null) {
            return;
        }

        if (! $this->authorizedOrToast('deleteFolders', Media::class)) {
            return;
        }

        $this->deletingFolderId = $folder->id;
        $this->confirmName = '';
        $this->resetErrorBag('confirmName');
        unset($this->deletingFolder, $this->folderDeletionSummary);
        $this->showFolderDeleteModal = true;
    }

    /**
     * Delete the folder of the open confirmation with its subfolders and files.
     * A folder with more than 10 files needs its exact name typed; that is checked here, not only in the browser.
     */
    public function deleteFolder(DeleteFolder $deleteFolder): void
    {
        $folder = $this->deletingFolder;
        $summary = $this->folderDeletionSummary;

        if ($folder === null || $summary === null) {
            $this->showFolderDeleteModal = false;

            return;
        }

        if ($summary['files'] > 10 && trim($this->confirmName) !== $folder->name) {
            $this->addError('confirmName', __('hata::media.folders.delete.name_mismatch'));

            return;
        }

        $removedIds = [$folder->id, ...$folder->descendantIds()];

        try {
            $deleteFolder->handle($this->actor(), $folder);
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->showFolderDeleteModal = false;
        $this->deletingFolderId = null;
        $this->confirmName = '';

        if ($this->folder !== null && in_array((int) $this->folder, $removedIds, true)) {
            $this->folder = null;
            $this->resetPage();
        }

        unset($this->folders, $this->folderList, $this->currentFolder, $this->breadcrumb, $this->subfolders, $this->hasSubfolders);
        $this->forgetDeletedMedia();
        Notification::make()->title(__('hata::media.messages.folder_deleted'))->success()->send();
    }

    /**
     * The "N files" drag badge text for resources/js/media-drag.js, rendered once for the page:
     * the plural forms for 1, 2 and 5 (":count" kept), which the browser maps through Intl.PluralRules.
     *
     * @return array{locale: string, forms: array<int, string>}
     */
    #[Computed]
    public function dragLabels(): array
    {
        return [
            'locale' => app()->getLocale(),
            'forms' => collect([1, 2, 5])
                ->mapWithKeys(fn (int $count): array => [$count => trans_choice('hata::media.bulk.dragging', $count, ['count' => ':count'])])
                ->all(),
        ];
    }

    #[Computed]
    public function deletingFolder(): ?MediaFolder
    {
        return $this->deletingFolderId === null ? null : MediaFolder::query()->find($this->deletingFolderId);
    }

    /**
     * @return array{folders: int, files: int, used: int}|null
     */
    #[Computed]
    public function folderDeletionSummary(): ?array
    {
        return $this->deletingFolder?->deletionSummary();
    }

    /**
     * The grid shows the first $gridLimit files; the list pages by 25.
     *
     * @return LengthAwarePaginator<int, Media>
     */
    #[Computed]
    public function media(): LengthAwarePaginator
    {
        $sortBy = in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'created_at';
        $direction = $this->sortDirection === 'asc' ? 'asc' : 'desc';

        $query = $this->filteredQuery()
            ->withCount('usages')
            ->orderBy($sortBy, $direction)
            ->orderBy('id', $direction);

        return $this->view === 'list'
            ? $query->paginate(self::LIST_PER_PAGE)
            : $query->paginate(min(max($this->gridLimit, self::GRID_STEP), self::GRID_MAX), page: 1);
    }

    /**
     * Folders in tree order (each followed by its subfolders), with their depth.
     *
     * @return array<int, array{folder: MediaFolder, depth: int}>
     */
    #[Computed]
    public function folders(): array
    {
        $counts = MediaFolder::fileCounts();

        foreach ($this->folderList as $row) {
            $row['folder']->setFileCount($counts[$row['folder']->id] ?? 0);
        }

        return $this->folderList;
    }

    /**
     * The same rows without file counts: one query on the folders table. Enough for the open folder, the
     * breadcrumb and the "Move to" menus, so a render that shows no folder tree never counts the files.
     *
     * @return array<int, array{folder: MediaFolder, depth: int}>
     */
    #[Computed]
    public function folderList(): array
    {
        return MediaFolder::treeRows(withCounts: false);
    }

    /**
     * Direct subfolders of the open folder, by name, for the tiles above the files. Empty for "All files",
     * "No folder" and while a filter is active (the list then shows matching files, not the folder's content).
     *
     * @return Collection<int, MediaFolder>
     */
    #[Computed]
    public function subfolders(): Collection
    {
        return $this->hasSubfolders ? MediaFolder::childrenOf($this->folders, $this->currentFolder?->id) : collect();
    }

    /**
     * Whether subfolders() has anything, answered from the folder list alone (no file counts).
     */
    #[Computed]
    public function hasSubfolders(): bool
    {
        $current = $this->currentFolder;

        if ($current === null || $this->search !== '' || $this->type !== '' || $this->month !== '' || $this->unused) {
            return false;
        }

        return collect($this->folderList)->contains(fn (array $row): bool => $row['folder']->parent_id === $current->id);
    }

    /**
     * Every month from the oldest upload to now, newest first, as Y-m => label in the admin timezone.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function months(): array
    {
        return MediaFilters::monthOptions();
    }

    #[Computed]
    public function currentFolder(): ?MediaFolder
    {
        if ($this->folder === null || $this->folder === 'none') {
            return null;
        }

        return collect($this->folderList)->firstWhere('folder.id', (int) $this->folder)['folder'] ?? null;
    }

    /**
     * @return Collection<int, MediaFolder>
     */
    #[Computed]
    public function breadcrumb(): Collection
    {
        return $this->currentFolder?->breadcrumb(collect($this->folderList)->pluck('folder')) ?? collect();
    }

    /**
     * @return array{all: int, none: int}
     */
    #[Computed]
    public function totals(): array
    {
        return [
            'all' => Media::query()->count(),
            'none' => Media::query()->whereNull('folder_id')->count(),
        ];
    }

    /**
     * Config of the mediaUploader Alpine component (see resources/js/media-uploader.js).
     *
     * Browser resizing only runs while optimization is on; uploadCap is PHP's upload cap in bytes (null = none).
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function uploaderConfig(): array
    {
        return [...UploaderConfig::for($this->actor()), 'deferRefresh' => true];
    }

    /**
     * @return Builder<Media>
     */
    private function filteredQuery(): Builder
    {
        return $this->mediaFilters()->apply(Media::query());
    }

    private function mediaFilters(): MediaFilters
    {
        return new MediaFilters(
            search: $this->search,
            type: $this->type,
            month: $this->month,
            folder: $this->currentFolder,
            noFolder: $this->folder === 'none',
            unused: $this->unused,
        );
    }

    private function actor(): HataUser
    {
        $user = Auth::user();

        abort_unless($user instanceof HataUser, 403);

        return $user;
    }

    private function toastForbidden(): void
    {
        Notification::make()->title(__('hata::media.errors.forbidden'))->danger()->send();
    }

    /**
     * Authorize the ability, showing the forbidden toast (instead of a 403 page) when it is denied.
     */
    private function authorizedOrToast(string $ability, mixed $arguments): bool
    {
        try {
            $this->authorize($ability, $arguments);
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return false;
        }

        return true;
    }

    /**
     * Run a folder create/rename, showing name errors on the dialog's field.
     */
    private function runFolderAction(Closure $action, string $success): void
    {
        $this->resetErrorBag('folderName');

        try {
            $action();
        } catch (ValidationException $exception) {
            $this->addError('folderName', $exception->errors()['name'][0] ?? __('hata::media.errors.folder_name'));

            return;
        } catch (AuthorizationException) {
            $this->toastForbidden();

            return;
        }

        $this->showFolderModal = false;
        $this->folderName = '';
        $this->renamingFolderId = null;
        unset($this->folders, $this->folderList, $this->currentFolder, $this->breadcrumb, $this->subfolders, $this->hasSubfolders);
        Notification::make()->title($success)->success()->send();
    }

    /**
     * Drop the pending replacement and delete its temporary upload.
     */
    private function forgetReplacement(): void
    {
        $file = $this->replacement;
        $this->reset('replacement', 'replacementPickedSize', 'replacementPickedExtension', 'replacingId');

        if ($file instanceof TemporaryUploadedFile) {
            $file->delete();
        }
    }

    /**
     * The open file changed on disk (name, size, version): reload what the panel and the lists show.
     * Unsaved edits of alt text and the like are kept.
     */
    private function refreshAfterFileChange(): void
    {
        unset($this->selectedMedia, $this->selectedUsages, $this->media, $this->totals);
    }

    /**
     * Close the open file's details once the file is no longer shown (another folder, a filter that excludes it,
     * moved out of the open folder). Goes through closeDetails(), so unsaved changes ask first, except when $askFirst is false (search and filter keystrokes: the panel then stays open while it has unsaved changes); if the user cancels
     * that dialog the panel stays open on a file that is no longer listed.
     */
    private function closeDetailsWhenHidden(bool $askFirst = true): void
    {
        if ($this->selectedId === null || $this->filteredQuery()->whereKey($this->selectedId)->exists()) {
            return;
        }

        if (! $askFirst && $this->hasUnsavedDetails()) {
            return;
        }

        $this->closeDetailsOrAsk();
    }

    private function hasUnsavedDetails(): bool
    {
        return $this->selectedId !== null && $this->details->differsFrom($this->savedDetails);
    }

    /**
     * Load a file into the details panel (null closes it) and remember its saved state.
     */
    private function openDetails(?int $id): void
    {
        $this->selectedId = $id;
        unset($this->selectedMedia, $this->selectedUsages);
        $this->resetErrorBag();

        $media = $this->selectedMedia;

        if ($media === null) {
            $this->selectedId = null;
            $this->details->reset();
            $this->savedDetails = [];

            return;
        }

        $this->details->fillFromMedia($media);
        $this->savedDetails = $this->details->all();
    }

    /**
     * After files were deleted, close their details and drop them from the bulk selection.
     */
    private function forgetDeletedMedia(): void
    {
        if ($this->selectedId !== null && ! Media::query()->whereKey($this->selectedId)->exists()) {
            $this->openDetails(null);
        }

        $this->selected = $this->selected === []
            ? []
            : Media::query()->whereKey($this->selected)->pluck('id')->all();

        unset($this->media, $this->totals, $this->folders, $this->months);
    }

    /**
     * A folder id that no longer exists (or isn't an id) falls back to "All files".
     */
    private function forgetMissingFolder(): void
    {
        if ($this->folder === null || $this->folder === 'none') {
            return;
        }

        if (! ctype_digit($this->folder) || ! MediaFolder::query()->whereKey((int) $this->folder)->exists()) {
            $this->folder = null;
        }
    }

    public function key(): string
    {
        return 'media';
    }

    public function title(): string
    {
        return (string) __('hata::media.index.title');
    }

    public function navigationLabel(): string
    {
        return (string) __('hata::navigation.media');
    }

    public function navigationIcon(): string
    {
        return 'photo';
    }

    public function navigationGroup(): string
    {
        return 'content';
    }

    public function navigationSort(): int
    {
        return 900;
    }

    public function permission(): string
    {
        return 'media.view';
    }

    /**
     * The Media item stays current on the library's other screens: crop and the routes under `admin.media.*`, and the
     * optimize and move pages opened from Settings → Media.
     *
     * @return list<string>
     */
    public function navigationActiveRoutes(): array
    {
        return ['admin.media.*', 'admin.pages.media-optimize', 'admin.pages.media-move'];
    }

    /**
     * The library fills the width; no form to ask.
     */
    protected function naturalContentWidth(): string
    {
        return 'full';
    }

    public function render(): View
    {
        return view('hata::admin.media.index');
    }
}
