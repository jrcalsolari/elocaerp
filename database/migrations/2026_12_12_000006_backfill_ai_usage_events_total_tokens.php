<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eventos gravados antes do log completo não tinham total_tokens nem custo.
 * O total é recomposto aqui; o custo vem depois com `artisan ai-usage:reprice`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('central')->table('ai_usage_events')
            ->where('total_tokens', 0)
            ->update(['total_tokens' => DB::raw('input_tokens + cached_input_tokens + cache_write_input_tokens + output_tokens')]);
    }

    public function down(): void
    {
        //
    }
};
