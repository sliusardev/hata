<?php

namespace Hata\Enums;

/**
 * The fixed list of actions the maintenance page can run. Nothing outside it is ever passed to Artisan.
 */
enum MaintenanceAction: string
{
    case Migrate = 'migrate';
    case Seed = 'seed';
    case ClearCaches = 'clear_caches';
    case RebuildCaches = 'rebuild_caches';
    case ReindexSearch = 'reindex_search';
    case ReindexResourceSearch = 'reindex_resource_search';

    /**
     * The Artisan command and its options.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function command(?string $seeder = null): array
    {
        return match ($this) {
            self::Migrate => ['migrate', ['--force' => true]],
            self::Seed => ['db:seed', ['--class' => $seeder, '--force' => true]],
            self::ClearCaches => ['optimize:clear', []],
            self::RebuildCaches => ['optimize', []],
            self::ReindexSearch => ['hata:content-reindex-search', []],
            self::ReindexResourceSearch => ['hata:resources-reindex-search', []],
        };
    }

    public function label(): string
    {
        return __('hata::maintenance.actions.'.$this->value.'.title');
    }
}
