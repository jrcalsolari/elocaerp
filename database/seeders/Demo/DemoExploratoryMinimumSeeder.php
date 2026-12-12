<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Enums\PartnerType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldActivityType;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\User;
use App\Services\Field\FieldVisitService;
use App\Services\Operation\ServiceOrderService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Dados mínimos para explorar Construtor (O.S., visitas) sem o volume completo Obra Fácil.
 */
class DemoExploratoryMinimumSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@gestaohub.test')->first();

        if ($admin) {
            Auth::login($admin);
        }

        try {
            $this->seedExploratoryRecords();
        } finally {
            Auth::logout();
        }
    }

    private function seedExploratoryRecords(): void
    {
        $branch = Branch::query()->where('is_main', true)->first() ?? Branch::query()->first();

        if (! $branch) {
            return;
        }

        FieldActivityType::query()->firstOrCreate(
            ['name' => 'Vistoria demo'],
            ['color' => '#F59E0B', 'default_duration_minutes' => 60],
        );

        $employee = Partner::query()->firstOrCreate(
            ['document_digits' => '11144477735'],
            [
                'name' => 'Técnico Demo',
                'legal_name' => 'Técnico Demo',
                'type' => PartnerType::Pf,
                'document' => '111.444.777-35',
                'is_employee' => true,
                'status' => 'active',
            ],
        );

        FieldTechnician::query()->firstOrCreate(
            ['partner_id' => $employee->id],
            ['license_active' => true],
        );

        if (CommercialDocument::query()->where('type', CommercialDocumentType::ServiceOrder)->count() < 2) {
            $client = Partner::query()->where('is_client', true)->first();
            $serviceOrder = app(ServiceOrderService::class);

            foreach (['OS-DEMO-001', 'OS-DEMO-002'] as $index => $number) {
                if (CommercialDocument::query()->where('number', $number)->exists()) {
                    continue;
                }

                if (! $client) {
                    break;
                }

                $order = $serviceOrder->create([
                    'branch_id' => $branch->id,
                    'partner_id' => $client->id,
                    'notes' => 'Ordem de serviço demo Construtor #'.($index + 1),
                ]);

                if (FieldVisit::query()->where('commercial_document_id', $order->id)->exists()) {
                    continue;
                }

                $activityType = FieldActivityType::query()->whereNull('archived_at')->value('id');
                $technician = FieldTechnician::query()->whereNull('archived_at')->value('id');

                app(FieldVisitService::class)->create($order, [
                    'field_activity_type_id' => $activityType,
                    'responsible_technician_id' => $technician,
                    'status' => FieldVisitStatus::Pending->value,
                ]);
            }
        }
    }
}
