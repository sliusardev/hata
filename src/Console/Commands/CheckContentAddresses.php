<?php

namespace Hata\Console\Commands;

use Hata\Models\Entry;
use Hata\Resources\Resources;
use Hata\Support\Content\ContentTypes;
use Hata\Support\Localization\ContentLocales;
use Hata\Support\Localization\LanguageCatalog;
use Hata\Support\Resources\ResourcePaths;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * A type's base path (`blog` for posts) takes that first segment of the address for itself, so a record of a type
 * without a base that already sits at it, or under it, can no longer be reached: the router looks only in the type
 * that owns the base. New slugs are refused by the form; this finds the records stored before the base existed.
 *
 * The same holds for a language's prefix variant (`ua` for `uk`): the prefix route takes that first segment, so a
 * record stored at `/ua` before the variant existed is hidden. It also lists the variants dropped as invalid, and the
 * addresses at the root held by more than one root owner (the root is one address space since v0.23.0; before it two
 * root content types could each hold `/about`, and only the first registered answers).
 */
#[Signature('hata:content-check')]
#[Description('Check the base paths of the content types, list the records hidden by another type\'s base path and the addresses held twice at the root')]
class CheckContentAddresses extends Command
{
    public function handle(ContentTypes $types, ContentLocales $locales, LanguageCatalog $catalog): int
    {
        try {
            $types->assertValidBases();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $rootTypes = [];
        $bases = [];

        foreach ($locales->codes() as $locale) {
            foreach ($types->all() as $type) {
                // a block type has no addresses: its records are never reached, so a base cannot hide them
                if (! $type->routable()) {
                    continue;
                }

                $base = $type->publicBase($locale);

                if ($base === null) {
                    continue;
                }

                if ($base === '') {
                    $rootTypes[$locale][] = $type->key();
                } else {
                    $bases[$locale][$base] = $type->key();
                }
            }
        }

        $rows = [];

        foreach ($bases as $locale => $owners) {
            foreach ($owners as $base => $owner) {
                $hidden = Entry::withTrashed()
                    ->whereIn('type', $rootTypes[$locale] ?? [])
                    ->where('locale', $locale)
                    ->where(fn ($query) => $query->where('path', $base)->orWhere('path', 'like', $base.'/%'))
                    ->orderBy('path')
                    ->get(['id', 'type', 'locale', 'path', 'deleted_at']);

                foreach ($hidden as $entry) {
                    $rows[] = [$entry->id, $entry->type, $locale, '/'.$entry->path.($entry->trashed() ? ' (in the trash)' : ''), $owner];
                }
            }
        }

        $failed = false;

        foreach ($catalog->invalidVariants() as $invalid) {
            $this->components->error(sprintf('The prefix "%s" of %s is ignored: %s.', $invalid['variant'], $invalid['code'], match ($invalid['reason']) {
                'format' => 'a prefix is 2 to 10 of a-z, 0-9 and -',
                'code' => 'it is a language code',
                'repeated' => 'another language has it already',
            }));
            $failed = true;
        }

        if ($rows !== []) {
            $this->components->error(count($rows).' record(s) cannot be reached: their address starts with the base path of another type.');
            $this->table(['Id', 'Type', 'Language', 'Address', 'Base of'], $rows);
            $this->components->bulletList(['Change the slug of the record (its old address is kept as a redirect only inside its own type), or choose another base for the type.']);
            $failed = true;
        }

        $prefixRows = $this->recordsAtPrefixes($rootTypes, $catalog);

        if ($prefixRows !== []) {
            $this->components->error(count($prefixRows).' record(s) cannot be reached: their address starts with a language prefix.');
            $this->table(['Id', 'Type', 'Language', 'Address', 'Prefix of'], $prefixRows);
            $this->components->bulletList(['Change the slug of the record, or give that language a list without it in `hata.content.prefixes` (an empty list leaves it none).']);
            $failed = true;
        }

        $sharedRows = $this->pathsHeldTwiceAtRoot($locales);

        if ($sharedRows !== []) {
            $this->components->error(count($sharedRows).' address(es) at the root are held by more than one resource: the first registered answers, the others cannot be reached.');
            $this->table(['Language', 'Address', 'Held by'], $sharedRows);
            $this->components->bulletList(['The root is one address space since v0.23.0: change the slug of every record but one (trashed records count too).']);
            $failed = true;
        }

        if (! $failed) {
            $this->components->info('No record is hidden by the base path of another type or by a language prefix, and no address at the root is held twice.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    /**
     * The paths at the root held by more than one root owner in a language (`Resources::atRoot()`: content's types at
     * the root and the site's resources there), trashed records included: stored before the root was one address
     * space (v0.23.0), or written around Hata. Only languages with more than one root owner are read (one owner's
     * paths are kept unique by its table's index): one query per root owner and language, paths only.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function pathsHeldTwiceAtRoot(ContentLocales $locales): array
    {
        $resources = app(Resources::class);
        $rows = [];

        foreach ($locales->codes() as $locale) {
            $owners = $resources->atRoot($locale);

            if (count($owners) < 2) {
                continue;
            }

            $holders = [];

            foreach ($owners as $owner) {
                $model = $owner->newModel();
                $paths = ResourcePaths::narrow($model->newQueryWithoutScopes(), [$owner])
                    ->where($model->qualifyColumn('locale'), $locale)
                    ->pluck('path');

                foreach ($paths as $path) {
                    if (is_string($path) && $path !== '') {
                        $holders[$path][] = $owner->key();
                    }
                }
            }

            ksort($holders);

            foreach ($holders as $path => $keys) {
                if (count($keys) > 1) {
                    $rows[] = [$locale, '/'.$path, implode(', ', $keys)];
                }
            }
        }

        return $rows;
    }

    /**
     * The records, in the trash too, whose first segment is a language's prefix variant: only those of a type without
     * a base in the record's language, whose path is the top of the address (a tag at `/tags/ua` is reached). One
     * query over the variants.
     *
     * @param  array<string, list<string>>  $rootTypes  language => the keys of the routable types without a base in it
     * @return list<array{0: int, 1: string, 2: string, 3: string, 4: string}>
     */
    private function recordsAtPrefixes(array $rootTypes, LanguageCatalog $catalog): array
    {
        $owners = [];

        foreach ($catalog->variants() as $code => $variants) {
            foreach ($variants as $variant) {
                $owners[$variant] = $code;
            }
        }

        if ($owners === [] || $rootTypes === []) {
            return [];
        }

        $entries = Entry::withTrashed()
            ->where(function ($query) use ($rootTypes): void {
                foreach ($rootTypes as $locale => $keys) {
                    $query->orWhere(fn ($query) => $query->where('locale', $locale)->whereIn('type', $keys));
                }
            })
            ->where(function ($query) use ($owners): void {
                $query->whereIn('path', array_keys($owners));

                foreach (array_keys($owners) as $variant) {
                    $query->orWhere('path', 'like', $variant.'/%');
                }
            })
            ->orderBy('path')
            ->get(['id', 'type', 'locale', 'path', 'deleted_at']);

        $rows = [];

        foreach ($entries as $entry) {
            $rows[] = [$entry->id, $entry->type, $entry->locale, '/'.$entry->path.($entry->trashed() ? ' (in the trash)' : ''), $owners[explode('/', (string) $entry->path)[0]] ?? ''];
        }

        return $rows;
    }
}
