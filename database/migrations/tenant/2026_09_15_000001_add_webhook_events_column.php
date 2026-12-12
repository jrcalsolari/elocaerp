<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhooks', function (Blueprint $table) {
            $table->json('events')->nullable()->after('event')
                ->comment('Lista JSON de eventos inscritos. Ref: App\Enums\WebhookEvent');
        });

        foreach (DB::table('webhooks')->orderBy('created_at')->get() as $row) {
            $event = $row->event ?? null;

            if (! filled($event)) {
                continue;
            }

            DB::table('webhooks')->where('id', $row->id)->update([
                'events' => json_encode([$event], JSON_THROW_ON_ERROR),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('webhooks', function (Blueprint $table) {
            $table->dropColumn('events');
        });
    }
};
