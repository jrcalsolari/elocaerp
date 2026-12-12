<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Rules\BrazilianDocument;
use App\Rules\UniquePartnerDocument;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Organization\TenantSettingService;
use App\Support\Field\FieldMobilePolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FieldMobileCustomerApiController extends Controller
{
    public function store(
        Request $request,
        TenantSettingService $settings,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $technician = $technicians->forUser($request->user());
        $policy = FieldMobilePolicy::forTechnician($settings, $technician);
        if (! ($policy['allow_create_customer'] ?? false)) {
            return response()->json(['message' => 'Criação de cliente desabilitada na política mobile.'], 403);
        }

        $personType = in_array($request->input('type'), ['pf', 'pj'], true) ? $request->input('type') : null;

        $data = $request->validate([
            'type' => ['nullable', Rule::in(['pf', 'pj'])],
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', new BrazilianDocument($personType), new UniquePartnerDocument],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'zip_code' => ['nullable', 'string', 'max:12'],
            'street' => ['nullable', 'string', 'max:255'],
            'number' => ['nullable', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:255'],
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:2'],
        ]);

        $partner = DB::transaction(function () use ($data) {
            $digits = preg_replace('/\D+/', '', (string) ($data['document'] ?? '')) ?? '';
            $type = $data['type'] ?? (strlen($digits) > 11 ? 'pj' : 'pf');
            $partner = Partner::query()->create([
                'name' => $data['name'],
                'legal_name' => $data['name'],
                'trade_name' => $type === 'pj' ? ($data['trade_name'] ?? null) : null,
                'document' => $data['document'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'type' => $type,
                'is_client' => true,
                'status' => 'active',
            ]);

            $hasAddress = collect(['street', 'number', 'complement', 'neighborhood', 'city', 'state', 'zip_code'])
                ->contains(fn (string $key) => filled($data[$key] ?? null));

            if ($hasAddress) {
                PartnerAddress::query()->create([
                    'partner_id' => $partner->id,
                    'zip_code' => $data['zip_code'] ?? null,
                    'street' => $data['street'] ?? '',
                    'number' => $data['number'] ?? null,
                    'complement' => $data['complement'] ?? null,
                    'neighborhood' => $data['neighborhood'] ?? null,
                    'city' => $data['city'] ?? '',
                    'state' => strtoupper((string) ($data['state'] ?? '')),
                    'country' => 'BR',
                    'is_primary' => true,
                ]);
            }

            return $partner;
        });

        return response()->json([
            'data' => ['id' => $partner->id, 'name' => $partner->name],
        ], 201);
    }
}
