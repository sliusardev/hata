<?php

use App\Models\User;
use Hata\Actions\ExportAction;
use Hata\Enums\MessageStatus;
use Hata\Exports\ExportColumn;
use Hata\Exports\Exporter;
use Hata\Exports\ExportFile;
use Hata\Exports\ExportFormat;
use Hata\Exports\ExportRequest;
use Hata\Exports\Exports;
use Hata\Inbox\MessageExporter;
use Hata\Jobs\ExportRecords;
use Hata\Models\InboxForm;
use Hata\Models\InboxMessage;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Resources\UserResource;
use Hata\Support\Permissions\PermissionRegistry;
use Hata\Tables\ListState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Fixtures\Resources\ExportedMachineResource;
use Tests\Fixtures\Resources\Machine;
use Tests\Fixtures\Resources\MachineExporter;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    // a test's response is never sent, so its file is not deleted after sending
    File::deleteDirectory(storage_path(Exports::WORK_FOLDER));
    app(Resources::class)->register(new ExportedMachineResource);
    seedRolesAndPermissions();
    $this->user = User::factory()->withPermissions(['admin.access', 'export-machines.view', 'export-machines.export', 'form-messages.view', 'form-messages.export'])->create();
    $this->actingAs($this->user);
});

function machine(string $name, ?Maker $maker = null, int $power = 1, bool $featured = false): Machine
{
    $machine = Machine::query()->forceCreate(['name' => $name, 'maker_id' => $maker?->id, 'power' => $power, 'featured' => $featured]);
    // two resources of one model here, so neither writes the search text
    $machine->forceFill(['search_index' => mb_strtolower($name)])->saveQuietly();

    return $machine;
}

function exportList(array $query = [], string $resource = 'export-machines'): Testable
{
    return Livewire::withQueryParams($query)->test('hata::admin.resources.index', ['resource' => $resource]);
}

/**
 * The address the action sent the browser to.
 */
function exportUrl(Testable $list): string
{
    preg_match('/window\\.location\\.assign\\((.+?)\\)/', (string) json_encode($list->effects, JSON_UNESCAPED_SLASHES), $found);

    return html_entity_decode(json_decode('"'.trim(stripslashes($found[1] ?? ''), "'\"").'"') ?? '');
}

/**
 * The rows of a downloaded CSV, the heading first.
 */
function csvRows(string $content, string $separator = ';'): array
{
    $stream = fopen('php://memory', 'w+');
    fwrite($stream, preg_replace('/^\x{FEFF}/u', '', $content));
    rewind($stream);
    $rows = [];

    while (($row = fgetcsv($stream, null, $separator, '"', '')) !== false) {
        $rows[] = $row;
    }

    return $rows;
}

function written(ExportFormat $format, array $rows): string
{
    $path = storage_path('export-'.bin2hex(random_bytes(6)));
    ExportFile::write($format, $rows, $path);

    return $path;
}

it('exports what the list shows: its filters, search and order', function () {
    [$acme, $other] = [Maker::query()->forceCreate(['name' => 'Acme']), Maker::query()->forceCreate(['name' => 'Other'])];
    machine('Drill B', $acme, 5);
    machine('Drill A', $acme, 7, true);
    machine('Saw', $acme);
    machine('Drill C', $other);

    $list = exportList(['q' => 'Drill', 'filter' => ['maker' => (string) $acme->id], 'sort' => 'name', 'dir' => 'desc']);
    $shown = $list->instance()->records->pluck('name')->all();
    $list->callAction('export', ['format' => 'csv', 'columns' => ['name', 'maker.name', 'power', 'featured']])->assertHasNoErrors();

    $response = $this->get(exportUrl($list))->assertOk();
    $content = $response->streamedContent();

    expect($shown)->toBe(['Drill B', 'Drill A'])
        ->and($content)->toStartWith("\u{FEFF}")
        ->and($response->headers->get('content-disposition'))->toContain('attachment', '.csv')
        ->and(csvRows($content))->toBe([
            ['Name', 'Maker', 'Power', 'Featured'],
            ['Drill B', 'Acme', '5', __('hata::exports.no')],
            ['Drill A', 'Acme', '7', __('hata::exports.yes')],
        ]);
});

it('exports the ticked rows only', function () {
    $machines = [machine('A'), machine('B'), machine('C')];

    $list = exportList()->set('selected', [(string) $machines[0]->id, (string) $machines[2]->id])
        ->callAction('export', ['format' => 'csv', 'columns' => ['name']], placement: 'bulk')->assertHasNoErrors();

    expect(array_column(csvRows($this->get(exportUrl($list))->streamedContent()), 0))->toEqualCanonicalizing(['Name', 'A', 'C']);
});

it('offers the default columns, and refuses none and unknown ones', function () {
    machine('A');
    $list = exportList()->mountAction('export');

    expect($list->get('mountedActionsData')[0] ?? null)->toMatchArray(['format' => 'xlsx', 'columns' => ['name', 'maker.name', 'power', 'featured', 'created_at']]);
    exportList()->callAction('export', ['format' => 'csv', 'columns' => []])->assertHasErrors();
    exportList()->callAction('export', ['format' => 'csv', 'columns' => ['password']])->assertHasErrors();
    exportList()->callAction('export', ['format' => 'pdf', 'columns' => ['name']])->assertHasErrors();
});

it('is for users with the permission alone', function () {
    $this->actingAs(User::factory()->withPermissions(['admin.access', 'export-machines.view'])->create());

    exportList()->assertActionHidden('export');

    expect(app(PermissionRegistry::class)->has('export-machines.export'))->toBeTrue()
        ->and(app(PermissionRegistry::class)->has('machines.export'))->toBeFalse()
        ->and(app(PermissionRegistry::class)->permissionLabel('export-machines.export'))->toBe(__('hata::actions.export'));
});

it('opens the address for its own user, while signed, known and allowed', function () {
    machine('A');
    $url = exportUrl(exportList()->callAction('export', ['format' => 'csv', 'columns' => ['name']]));

    $this->get($url)->assertOk();
    $this->get(preg_replace('/signature=[^&]+/', 'signature=x', $url))->assertForbidden();
    $this->actingAs(User::factory()->withRole('admin')->create())->get($url)->assertForbidden();

    $this->actingAs($this->user);
    $this->user->syncPermissions(['admin.access', 'export-machines.view']);
    $this->get($url)->assertForbidden();

    $this->user->syncPermissions(['admin.access', 'export-machines.view', 'export-machines.export']);
    $this->travel(6)->minutes();
    $this->get($url)->assertForbidden();
});

it('writes an XLSX whose texts stay texts', function () {
    machine('=1+1', power: 12);
    $list = exportList()->callAction('export', ['format' => 'xlsx', 'columns' => ['name', 'power', 'created_at']]);
    $response = $this->get(exportUrl($list))->assertOk();

    $reader = new Reader;
    $reader->open($response->baseResponse->getFile()->getPathname());
    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }

    $reader->close();

    expect($rows[1][0])->toBe('=1+1')->and($rows[1][1])->toBe(12)->and($rows[1][2])->toBeInstanceOf(DateTimeInterface::class);
});

it('keeps formulas harmless in a CSV and phones whole', function () {
    $values = ['=1+1', '+cmd|x', '-2+A1', '@SUM(A1)', "\t=1", '+380 (44) 123-45-67', '-5', 'Їжак; "лапки"', "two\nlines"];
    $path = written(ExportFormat::Csv, [['h'], ...array_map(fn (string $value): array => [$value], $values)]);

    expect(array_column(csvRows(file_get_contents($path)), 0))
        ->toBe(['h', "'=1+1", "'+cmd|x", "'-2+A1", "'@SUM(A1)", "'\t'=1", '+380 (44) 123-45-67', '-5', 'Їжак; "лапки"', "two\nlines"]);
});

it('separates by commas for other programs, with no mark', function () {
    expect(file_get_contents(written(ExportFormat::CsvComma, [['a', 'b'], [1, null]])))->toBe("a,b\r\n1,\r\n");
});

it('reads relations once per chunk and logs who took what', function () {
    $maker = Maker::query()->forceCreate(['name' => 'Acme']);
    collect(range(1, 12))->each(fn (int $i) => machine("M{$i}", $maker));
    Log::spy();
    $exports = app(Exports::class);
    $request = new ExportRequest('admin', 'export-machines', $this->user->id, 'uk', ExportFormat::Csv, ['name', 'maker.name'], new ListState);
    $resource = $exports->authorize($request, $this->user);
    DB::enableQueryLog();

    expect(iterator_to_array($exports->rows($request, $resource), false))->toHaveCount(13)
        // the keys, the machines, their makers
        ->and(DB::getQueryLog())->toHaveCount(3);

    $exports->write($request, $resource, storage_path('export-log'));
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === ['user' => $this->user->id, 'list' => 'resources.export-machines', 'format' => 'csv', 'rows' => 12]);
});

it('leaves out a record added while the file is written', function () {
    collect(range(1, 3))->each(fn (int $i) => machine("M{$i}"));
    $exports = app(Exports::class);
    $request = new ExportRequest('admin', 'export-machines', $this->user->id, 'uk', ExportFormat::Csv, ['name'], new ListState);
    $rows = $exports->rows($request, $exports->authorize($request, $this->user));
    $rows->current();
    machine('late');

    expect(array_column(iterator_to_array($rows, false), 0))->not->toContain('late')->toHaveCount(4);
});

it('writes a queued export in a job and brings it in the bell', function () {
    Storage::fake('local');
    machine('A');
    $resource = new class extends ExportedMachineResource
    {
        public function key(): string
        {
            return 'queued-machines';
        }

        public function getHeaderActions(string $page): array
        {
            return $page === 'index' ? ['export' => fn (ExportAction $action): ExportAction => $action->queued()] : [];
        }
    };
    app(Resources::class)->register($resource);
    $user = User::factory()->withRole('super-admin')->create();
    $this->actingAs($user);
    Queue::fake();
    exportList(resource: 'queued-machines')->callAction('export', ['format' => 'csv', 'columns' => ['name']])->assertHasNoErrors();
    Queue::assertPushed(ExportRecords::class, 1);

    auth()->forgetUser();
    app()->call([Queue::pushed(ExportRecords::class)->first(), 'handle']);

    expect(auth()->hasUser())->toBeFalse();
    $url = $user->notifications()->sole()->data['actions'][0]['url'];

    $response = $this->actingAs($user)->get($url)->assertOk();
    expect(array_column(csvRows($response->streamedContent()), 0))->toBe(['Name', 'A']);
    $this->actingAs($this->user)->get($url)->assertForbidden();

    $this->artisan('hata:exports-prune')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('hata-exports'))->toHaveCount(1);
    touch(Storage::disk('local')->path(Storage::disk('local')->allFiles('hata-exports')[0]), now()->subDays(8)->getTimestamp());
    $this->artisan('hata:exports-prune')->assertSuccessful();
    expect(Storage::disk('local')->allFiles('hata-exports'))->toBe([]);
});

it('gives each field of one form\'s messages a column, and spam only on its tab', function () {
    $form = InboxForm::factory()->create();
    InboxMessage::factory()->for($form, 'form')->create(['data' => ['name' => 'Оля', 'phone' => '+380441234567']]);
    InboxMessage::factory()->for($form, 'form')->create(['data' => ['name' => '=1+1', 'topics' => ['a', 'b']]]);
    InboxMessage::factory()->for($form, 'form')->status(MessageStatus::Spam)->create(['data' => ['name' => 'spammer']]);
    $rows = function (array $query): array {
        $list = exportList($query, 'form-messages')->callAction('export', ['format' => 'csv', 'columns' => ['data', 'status']])->assertHasNoErrors();

        return csvRows($this->get(exportUrl($list))->streamedContent());
    };

    expect($rows(['tab' => 'all']))->toEqualCanonicalizing([
        ['name', 'phone', 'topics', __('hata::exports.status')],
        ['Оля', '+380441234567', '', __('hata::exports.statuses.new')],
        ["'=1+1", '', 'a, b', __('hata::exports.statuses.new')],
    ])->and($rows(['tab' => 'spam'])[1][0])->toBe('spammer');

    InboxMessage::factory()->create(['data' => ['city' => 'Львів']]);

    expect(array_column($rows(['tab' => 'all']), 0))->toContain(__('hata::exports.form_fields'), 'city: Львів', "name: Оля\nphone: +380441234567");
});

it('gathers a stranger\'s many fields in one column past the limit', function () {
    $form = InboxForm::factory()->create();
    InboxMessage::factory()->for($form, 'form')->create(['data' => array_combine(array_map(fn (int $i): string => "f{$i}", range(1, 103)), array_map(strval(...), range(1, 103)))]);
    $exports = app(Exports::class);
    $request = new ExportRequest('admin', 'form-messages', $this->user->id, 'uk', ExportFormat::Csv, ['data'], new ListState('all'));
    [$heading, $row] = iterator_to_array($exports->rows($request, $exports->authorize($request, $this->user)), false);

    expect($heading)->toHaveCount(MessageExporter::MAX_FIELDS + 1)->and($row[100])->toBe("f101: 101\nf102: 102\nf103: 103");
});

it('heads a column as the list does and names the file in the site\'s transliteration', function () {
    app()->setLocale('uk');
    app('translator')->addLines(['hata_resources.export-machines.fields.maker' => 'Виробник', 'hata_resources.export-machines.plural' => 'Запити'], 'uk');
    $resource = new ExportedMachineResource;

    expect(ExportColumn::make('maker.name')->heading($resource))->toBe('Виробник')
        ->and(ExportColumn::make('spare.part_no')->heading($resource))->toBe('Spare Part No')
        ->and(MachineExporter::getFileName($resource))->toStartWith('zapyty-20');
});

function exportRequest(User $user, array $columns = ['name'], string $resource = 'export-machines', ExportFormat $format = ExportFormat::Csv): ExportRequest
{
    return new ExportRequest('admin', $resource, $user->id, 'uk', $format, $columns, new ListState);
}

it('keeps every row of the start when others leave the list meanwhile', function () {
    $form = InboxForm::factory()->create();
    InboxMessage::factory()->count(1100)->for($form, 'form')->create(['data' => ['name' => 'x']]);
    $exports = app(Exports::class);
    $request = new ExportRequest('admin', 'form-messages', $this->user->id, 'uk', ExportFormat::Csv, ['number'], new ListState('new'));
    $rows = $exports->rows($request, $exports->authorize($request, $this->user));
    $numbers = [];

    foreach ($rows as $row) {
        $numbers[] = $row[0];

        // a colleague reads the messages while the file is written
        if (count($numbers) === 200) {
            InboxMessage::query()->toBase()->update(['status' => MessageStatus::Read->value]);
        }
    }

    expect(array_unique($numbers))->toHaveCount(1101);
});

it('writes days without a time and decimals as numbers', function () {
    config(['hata.panel.timezone' => 'America/New_York']);
    $machine = machine('A', power: 1);
    $machine->forceFill(['released_on' => '2026-12-23'])->save();
    $record = $machine->fresh()->mergeCasts(['power' => 'decimal:2']);
    $row = [ExportColumn::make('released_on')->valueFor($record), ExportColumn::make('power')->valueFor($record->forceFill(['power' => '12.50'])), 1.5];

    expect(csvRows(file_get_contents(written(ExportFormat::Csv, [['a', 'b', 'c'], $row])))[1])->toBe(['2026-12-23', '12,5', '1,5'])
        ->and(csvRows(file_get_contents(written(ExportFormat::CsvComma, [['a', 'b', 'c'], $row])), ',')[1])->toBe(['2026-12-23', '12.5', '1.5']);
});

it('keeps a formula harmless after the other separator too', function (string $value, string $written) {
    expect(csvRows(file_get_contents(written(ExportFormat::Csv, [['h'], [$value]])))[1][0])->toBe($written);
})->with([
    ['x,=1+1', "x,'=1+1"],
    ['x;@SUM(A1)', "x;'@SUM(A1)"],
    ["x\n=1+1", "x\n'=1+1"],
    ['x, =1+1', "x,' =1+1"],
    ["name: Ann\n+380 44 123-45-67", "name: Ann\n+380 44 123-45-67"],
    ['1,-5', '1,-5'],
    ['a=b, c-d', 'a=b, c-d'],
]);

it('logs the start and leaves no file when an export fails', function (string $format) {
    machine('A');
    $exporter = new class extends Exporter
    {
        public static function getColumns(): array
        {
            return [ExportColumn::make('name')->state(fn () => throw new RuntimeException('broken'))];
        }
    };
    $resource = new class extends ExportedMachineResource
    {
        public static function use(string $exporter): void
        {
            self::$exporter = $exporter;
        }
    };
    $before = (new ExportedMachineResource)->getExporter();
    $resource::use($exporter::class);
    Log::spy();

    try {
        expect(fn () => app(Exports::class)->writeFile(exportRequest($this->user, format: ExportFormat::from($format)), $resource))->toThrow(RuntimeException::class, 'broken');
    } finally {
        $resource::use($before);
    }

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context): bool => $context['user'] === $this->user->id);
    expect(glob(storage_path(Exports::WORK_FOLDER.'/*')))->toBe([]);
})->with(['xlsx', 'csv']);

it('refuses a queued file to a user who lost the export', function () {
    Storage::fake('local');
    Storage::disk('local')->put('hata-exports/'.($file = str_repeat('A', 26).'.csv'), 'x');
    $url = URL::temporarySignedRoute('exports.file', now()->addDay(), ['file' => $file, 'user' => $this->user->id, 'panel' => 'admin', 'resource' => 'export-machines', 'name' => 'x.csv']);

    $this->get($url)->assertOk();
    $this->user->syncPermissions(['admin.access', 'export-machines.view']);
    $this->get($url)->assertForbidden();
});

it('runs the panel\'s own middleware on the address', function () {
    machine('A');
    $url = app(Exports::class)->url(exportRequest($this->user));
    app(Panels::class)->get('admin')->authMiddleware([RefuseEveryone::class]);

    $this->get($url)->assertStatus(418);
});

class RefuseEveryone
{
    public function handle(mixed $request, Closure $next): never
    {
        abort(418);
    }
}

it('stops a job before the queue hands it out again', function () {
    config(['queue.connections.database.retry_after' => 90, 'hata.exports.connection' => 'database']);
    expect(new ExportRecords([])->timeout)->toBe(80);

    config(['queue.connections.database.retry_after' => 7200]);
    expect(new ExportRecords([])->timeout)->toBe(1800);
});

it('registers the permission of a core resource a site gave an exporter', function () {
    $users = new class extends UserResource
    {
        protected static ?string $exporter = MachineExporter::class;
    };
    $resources = new Resources($registry = new PermissionRegistry, ...array_slice(array_map(fn (ReflectionParameter $parameter): mixed => app($parameter->getType()->getName()), (new ReflectionMethod(Resources::class, '__construct'))->getParameters()), 1));
    $resources->register($users);

    expect($registry->has('users.export'))->toBeTrue();
});

it('heads a column by a group\'s label, and a visitor\'s field by its own name', function () {
    app('translator')->addLines(['hata_resources.export-machines.fields.maker' => ['label' => 'Maker', 'add' => 'Add']], app()->getLocale());

    expect(ExportColumn::make('maker.name')->heading(new ExportedMachineResource))->toBe('Maker')
        ->and(ExportColumn::make('data')->label('auth.failed', translate: false)->heading(new ExportedMachineResource))->toBe('auth.failed');
});

it('clears what a dead export left behind', function () {
    Storage::fake('local');
    $folder = storage_path(Exports::WORK_FOLDER);
    File::ensureDirectoryExists("{$folder}/old");
    File::put("{$folder}/old.xlsx", 'x');
    File::put("{$folder}/new.xlsx", 'x');
    touch("{$folder}/old", now()->subDays(2)->getTimestamp());
    touch("{$folder}/old.xlsx", now()->subDays(2)->getTimestamp());

    $this->artisan('hata:exports-prune')->assertSuccessful();
    expect(array_map(basename(...), glob("{$folder}/*")))->toBe(['new.xlsx']);
    File::deleteDirectory($folder);
});

it('makes the columns of an XLSX wide enough for a date', function () {
    $path = written(ExportFormat::Xlsx, [['Added'], [now()]]);
    $zip = new ZipArchive;
    $zip->open($path);

    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toMatch('/defaultColWidth="20(\.0)?"/')
        ->and($zip->getFromName('xl/styles.xml'))->toContain('<b/>');
});
