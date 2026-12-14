<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Content's old paths join the resources' (release 6b): a content type is a resource with public pages, so its
 * redirects are rows of `resource_redirects` (`resource` = the type's key, `record_key` = the entry's id), and
 * `entry_redirects` goes. `down()` recreates it and moves back the rows that point at an entry of their type.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('resource_redirects')->insertUsing(
            ['resource', 'locale', 'path', 'record_key', 'created_at', 'updated_at'],
            DB::table('entry_redirects')->select(['type', 'locale', 'path', 'entry_id', 'created_at', 'updated_at'])->orderBy('id'),
        );

        Schema::drop('entry_redirects');
    }

    public function down(): void
    {
        Schema::create('entry_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('locale', 12);
            $table->string('path');
            $table->foreignId('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['type', 'locale', 'path']);
        });

        // a content row: its record is an entry of its type, in a language (content's records always have one)
        $content = fn (Builder $query) => $query->select(DB::raw(1))
            ->from('entries')
            ->whereColumn('entries.id', 'resource_redirects.record_key')
            ->whereColumn('entries.type', 'resource_redirects.resource');

        DB::table('entry_redirects')->insertUsing(
            ['type', 'locale', 'path', 'entry_id', 'created_at', 'updated_at'],
            DB::table('resource_redirects')
                ->select(['resource', 'locale', 'path', 'record_key', 'created_at', 'updated_at'])
                ->whereNotNull('locale')
                ->whereExists($content)
                ->orderBy('id'),
        );

        DB::table('resource_redirects')->whereNotNull('locale')->whereExists($content)->delete();
    }
};
