<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('central');

        if ($schema->hasTable('elocable_usage_events') && $schema->hasTable('construtor_usage_events')
            && DB::connection('central')->table('construtor_usage_events')->count() === 0) {
            $schema->drop('construtor_usage_events');
        }

        if ($schema->hasTable('elocable_usage_events') && ! $schema->hasTable('construtor_usage_events')) {
            $schema->rename('elocable_usage_events', 'construtor_usage_events');
        }

        if ($schema->hasTable('migrations')) {
            $central = DB::connection('central');
            $legacy = '2026_08_23_000024_create_elocable_usage_events';
            $current = '2026_08_23_000024_create_construtor_usage_events';

            if ($central->table('migrations')->where('migration', $legacy)->exists()
                && $central->table('migrations')->where('migration', $current)->exists()) {
                $central->table('migrations')->where('migration', $legacy)->delete();
            }
        }

        if (! $schema->hasTable('permissions')) {
            return;
        }

        DB::connection('central')->table('permissions')
            ->where('name', 'like', 'elocable.%')
            ->lazyById()
            ->each(function (object $permission): void {
                DB::connection('central')->table('permissions')->where('id', $permission->id)->update([
                    'name' => preg_replace('/^elocable\./', 'construtor.', (string) $permission->name),
                ]);
            });
    }

    public function down(): void
    {
        $schema = Schema::connection('central');

        if ($schema->hasTable('construtor_usage_events') && ! $schema->hasTable('elocable_usage_events')) {
            $schema->rename('construtor_usage_events', 'elocable_usage_events');
        }
    }
};
