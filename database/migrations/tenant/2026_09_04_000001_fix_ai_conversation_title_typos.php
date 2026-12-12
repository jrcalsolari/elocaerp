<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('ai_conversations')->where('title', 'like', '%quantoas%')->get() as $conversation) {
            $title = preg_replace('/\bquantoas\b/iu', 'quantos ', (string) $conversation->title) ?? $conversation->title;
            $title = trim(preg_replace('/\s+/', ' ', $title) ?? $title);

            DB::table('ai_conversations')->where('id', $conversation->id)->update(['title' => $title]);
        }

        foreach (DB::table('ai_messages')->where('content', 'like', '%quantoas%')->get() as $message) {
            $content = preg_replace('/\bquantoas\b/iu', 'quantos ', (string) $message->content) ?? $message->content;
            $content = trim(preg_replace('/\s+/', ' ', $content) ?? $content);

            DB::table('ai_messages')->where('id', $message->id)->update(['content' => $content]);
        }
    }

    public function down(): void
    {
        // Correção de typo — irreversível com segurança.
    }
};
