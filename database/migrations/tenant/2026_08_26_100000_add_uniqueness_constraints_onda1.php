<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->unique('code', 'warehouses_code_unique');
        });

        foreach ([
            'contact_types' => 'contact_types_name_unique',
            'address_types' => 'address_types_name_unique',
            'partner_origins' => 'partner_origins_name_unique',
            'partner_classifications' => 'partner_classifications_name_unique',
            'product_labels' => 'product_labels_name_unique',
            'payment_methods' => 'payment_methods_name_unique',
            'financial_accounts' => 'financial_accounts_name_unique',
        ] as $tableName => $indexName) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->unique('name', $indexName);
            });
        }
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropUnique('warehouses_code_unique');
        });

        foreach ([
            'contact_types' => 'contact_types_name_unique',
            'address_types' => 'address_types_name_unique',
            'partner_origins' => 'partner_origins_name_unique',
            'partner_classifications' => 'partner_classifications_name_unique',
            'product_labels' => 'product_labels_name_unique',
            'payment_methods' => 'payment_methods_name_unique',
            'financial_accounts' => 'financial_accounts_name_unique',
        ] as $tableName => $indexName) {
            Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                $table->dropUnique($indexName);
            });
        }
    }
};
