<?php

use App\Support\Field\FieldActivityColor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('field_activity_types')->select(['id', 'color'])->get() as $row) {
            $hex = FieldActivityColor::hex($row->color);

            if (strcasecmp((string) $row->color, $hex) === 0) {
                continue;
            }

            DB::table('field_activity_types')
                ->where('id', $row->id)
                ->update(['color' => $hex]);
        }
    }
};
