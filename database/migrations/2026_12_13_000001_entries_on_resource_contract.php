<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The values of a content type's shared fields move from their group (`entry_groups.shared`) to every record of it
 * (`entries.shared`, the same JSON on each, synced by the save as a resource's shared columns are), and the media
 * usages recorded on a group (`shared.<name>`) to each of its records, trashed ones too. `entry_groups` keeps `id`,
 * `type` and its timestamps: the anchor of a group that block placements, the home page and menu links point at.
 */
return new class extends Migration
{
    private const int CHUNK = 500;

    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->json('shared')->nullable()->after('fields');
        });

        DB::table('entry_groups')
            ->whereNotNull('shared')
            ->select(['id', 'shared'])
            ->chunkById(self::CHUNK, function ($groups): void {
                DB::transaction(function () use ($groups): void {
                    foreach ($groups as $group) {
                        DB::table('entries')->where('entry_group_id', $group->id)->update(['shared' => $group->shared]);
                    }
                });
            });

        DB::table('media_usages')
            ->where('usable_type', 'entry_group')
            ->select(['id', 'media_id', 'usable_id', 'field', 'created_at', 'updated_at'])
            ->chunkById(self::CHUNK, function ($usages): void {
                DB::transaction(function () use ($usages): void {
                    $entries = DB::table('entries')
                        ->whereIn('entry_group_id', $usages->pluck('usable_id')->unique()->values()->all())
                        ->get(['id', 'entry_group_id'])
                        ->groupBy('entry_group_id');
                    $rows = [];

                    foreach ($usages as $usage) {
                        foreach ($entries->get($usage->usable_id) ?? [] as $entry) {
                            $rows[] = [
                                'media_id' => $usage->media_id,
                                'usable_type' => 'entry',
                                'usable_id' => $entry->id,
                                'field' => $usage->field,
                                'created_at' => $usage->created_at,
                                'updated_at' => $usage->updated_at,
                            ];
                        }
                    }

                    foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                        DB::table('media_usages')->insertOrIgnore($chunk);
                    }

                    DB::table('media_usages')->whereIn('id', $usages->pluck('id')->all())->delete();
                });
            });

        Schema::table('entry_groups', function (Blueprint $table) {
            $table->dropColumn('shared');
        });
    }

    /**
     * Each group takes back the shared values of its first record (they are the same on every record of it), and the
     * usages its records hold through shared fields (`shared.<name>`) become the group's again.
     */
    public function down(): void
    {
        Schema::table('entry_groups', function (Blueprint $table) {
            $table->json('shared')->nullable()->after('type');
        });

        DB::table('entries')
            ->whereNotNull('shared')
            ->select(['id', 'entry_group_id', 'shared'])
            ->chunkById(self::CHUNK, function ($entries): void {
                DB::transaction(function () use ($entries): void {
                    foreach ($entries->unique('entry_group_id') as $entry) {
                        DB::table('entry_groups')->where('id', $entry->entry_group_id)->whereNull('shared')->update(['shared' => $entry->shared]);
                    }
                });
            });

        DB::table('media_usages')
            ->where('usable_type', 'entry')
            ->where('field', 'like', 'shared.%')
            ->select(['id', 'media_id', 'usable_id', 'field', 'created_at', 'updated_at'])
            ->chunkById(self::CHUNK, function ($usages): void {
                DB::transaction(function () use ($usages): void {
                    $groups = DB::table('entries')->whereIn('id', $usages->pluck('usable_id')->all())->pluck('entry_group_id', 'id');
                    $rows = [];

                    foreach ($usages as $usage) {
                        $group = $groups->get($usage->usable_id);

                        if ($group !== null) {
                            $rows["{$usage->media_id}|{$group}|{$usage->field}"] = [
                                'media_id' => $usage->media_id,
                                'usable_type' => 'entry_group',
                                'usable_id' => $group,
                                'field' => $usage->field,
                                'created_at' => $usage->created_at,
                                'updated_at' => $usage->updated_at,
                            ];
                        }
                    }

                    DB::table('media_usages')->insertOrIgnore(array_values($rows));
                    DB::table('media_usages')->whereIn('id', $usages->pluck('id')->all())->delete();
                });
            });

        Schema::table('entries', function (Blueprint $table) {
            $table->dropColumn('shared');
        });
    }
};
