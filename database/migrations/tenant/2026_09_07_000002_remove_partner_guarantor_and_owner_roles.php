<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('form_required_fields')) {
            DB::table('form_required_fields')
                ->whereIn('scope', ['guarantors', 'owners'])
                ->delete();
        }

        if (Schema::hasTable('partner_roles')) {
            DB::table('partner_roles')
                ->whereIn('role_key', ['guarantor', 'owner'])
                ->delete();
        }

        $hasGuarantor = Schema::hasColumn('partners', 'is_guarantor');
        $hasOwner = Schema::hasColumn('partners', 'is_owner');

        if ($hasGuarantor || $hasOwner) {
            $roleColumns = [
                'is_lead',
                'is_client',
                'is_supplier',
                'is_carrier',
                'is_representative',
                'is_employee',
            ];

            $onlyRemovedRole = function ($query) use ($hasGuarantor, $hasOwner, $roleColumns) {
                $query->where(function ($q) use ($hasGuarantor, $hasOwner) {
                    if ($hasGuarantor) {
                        $q->orWhere('is_guarantor', true);
                    }
                    if ($hasOwner) {
                        $q->orWhere('is_owner', true);
                    }
                });

                foreach ($roleColumns as $column) {
                    if (Schema::hasColumn('partners', $column)) {
                        $query->where($column, false);
                    }
                }
            };

            $orphanIds = DB::table('partners')
                ->where($onlyRemovedRole)
                ->pluck('id');

            if ($orphanIds->isNotEmpty()) {
                if (Schema::hasTable('partner_roles')) {
                    DB::table('partner_roles')->whereIn('partner_id', $orphanIds)->delete();
                }

                DB::table('partners')->whereIn('id', $orphanIds)->delete();
            }
        }

        $columns = collect(['is_guarantor', 'is_owner'])
            ->filter(fn (string $column) => Schema::hasColumn('partners', $column))
            ->values()
            ->all();

        if ($columns === []) {
            return;
        }

        Schema::table('partners', function (Blueprint $table) use ($columns) {
            $table->dropColumn($columns);
        });
    }

    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            if (! Schema::hasColumn('partners', 'is_guarantor')) {
                $table->boolean('is_guarantor')->default(false)->after('is_representative')
                    ->comment('Indica avalista ou fiador em contratos');
            }
        });

        Schema::table('partners', function (Blueprint $table) {
            if (! Schema::hasColumn('partners', 'is_owner')) {
                $after = Schema::hasColumn('partners', 'is_guarantor') ? 'is_guarantor' : 'is_representative';
                $table->boolean('is_owner')->default(false)->after($after)
                    ->comment('Indica proprietário de bens locados ou cedidos');
            }
        });
    }
};
