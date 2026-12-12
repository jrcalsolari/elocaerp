<?php

namespace Database\Seeders\Demo;

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\CommercialDocument;
use App\Models\FieldActivityType;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\TenantMember;
use App\Services\Field\FieldVisitService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class DemoFieldVolumeSeeder extends Seeder
{
    public function run(DemoConstructionRentalContext $context): void
    {
        if ($context->adminUser) {
            Auth::login($context->adminUser);
        }

        $this->seedActivityTypes();
        $this->seedTechnicians();
        $this->seedVisits();

        Auth::logout();
    }

    private function seedActivityTypes(): void
    {
        if (FieldActivityType::query()->whereNull('archived_at')->count() >= 3) {
            return;
        }

        foreach ([
            ['name' => 'Instalação', 'color' => '#6366F1'],
            ['name' => 'Manutenção', 'color' => '#10B981'],
            ['name' => 'Vistoria', 'color' => '#F59E0B'],
        ] as $row) {
            FieldActivityType::query()->firstOrCreate(
                ['name' => $row['name']],
                ['color' => $row['color'], 'default_duration_minutes' => 60],
            );
        }
    }

    private function seedTechnicians(): void
    {
        if (FieldTechnician::query()->whereNull('archived_at')->count() >= 2) {
            $this->linkOperatorMember();

            return;
        }

        $employees = Partner::query()
            ->where('is_employee', true)
            ->where('status', 'active')
            ->limit(3)
            ->get();

        foreach ($employees as $employee) {
            FieldTechnician::query()->firstOrCreate(
                ['partner_id' => $employee->id],
                ['license_active' => true],
            );
        }

        $this->linkOperatorMember();
    }

    private function linkOperatorMember(): void
    {
        $operatorMember = TenantMember::query()->where('email', 'operador@gestaohub.test')->first();
        if ($operatorMember === null) {
            return;
        }

        if (FieldTechnician::query()->where('tenant_member_id', $operatorMember->getKey())->whereNull('archived_at')->exists()) {
            return;
        }

        FieldTechnician::query()
            ->whereNull('archived_at')
            ->whereNull('tenant_member_id')
            ->orderBy('created_at')
            ->limit(1)
            ->update(['tenant_member_id' => $operatorMember->getKey()]);
    }

    private function seedVisits(): void
    {
        $target = 8;
        $existing = FieldVisit::query()->whereNull('archived_at')->count();

        if ($existing >= $target) {
            return;
        }

        $activityType = FieldActivityType::query()->whereNull('archived_at')->value('id');
        $technician = FieldTechnician::query()->whereNull('archived_at')->value('id');
        $service = app(FieldVisitService::class);

        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereDoesntHave('fieldVisits')
            ->orderByDesc('created_at')
            ->limit($target - $existing)
            ->get();

        foreach ($orders as $index => $order) {
            if ($index < 2) {
                $service->create($order, [
                    'field_activity_type_id' => $activityType,
                    'responsible_technician_id' => $technician,
                    'status' => FieldVisitStatus::Pending->value,
                ]);

                continue;
            }

            $scheduledAt = $index < 5
                ? now()->setTime(9 + ($index - 2), 0)
                : now()->addDays($index - 4)->setTime(9, 0);

            $service->create($order, [
                'field_activity_type_id' => $activityType,
                'responsible_technician_id' => $technician,
                'scheduled_at' => $scheduledAt,
            ]);
        }
    }
}
