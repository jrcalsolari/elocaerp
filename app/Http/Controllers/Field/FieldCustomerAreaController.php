<?php

namespace App\Http\Controllers\Field;

use App\Enums\CommercialDocumentType;
use App\Http\Controllers\Concerns\RequiresFieldModule;
use App\Http\Controllers\Controller;
use App\Models\CommercialDocument;
use App\Models\FieldPublicLink;
use App\Models\Partner;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FieldCustomerAreaController extends Controller
{
    use RequiresFieldModule;

    public function loginForm(): Response
    {
        $this->requireFieldModule('customer_area');

        return Inertia::render('Field/Public/CustomerLogin', []);
    }

    public function login(Request $request): Response
    {
        $this->requireFieldModule('customer_area');

        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string', 'size:48'],
        ]);

        $link = FieldPublicLink::query()
            ->where('token', $data['token'])
            ->where('purpose', 'customer_area')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->first();

        if ($link === null) {
            abort(403, 'Acesso inválido.');
        }

        $partner = $link->linkable_type === Partner::class
            ? Partner::query()->whereKey($link->linkable_id)->where('is_client', true)->first()
            : null;

        if ($partner === null || strcasecmp((string) $partner->email, $data['email']) !== 0) {
            abort(403, 'Cliente não encontrado.');
        }

        session(['field_customer_partner_id' => $partner->id]);

        return $this->dashboard();
    }

    public function dashboard(): Response
    {
        $this->requireFieldModule('customer_area');

        $partnerId = session('field_customer_partner_id');
        abort_if($partnerId === null, 403);

        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereHas('parties', fn ($q) => $q->where('partner_id', $partnerId))
            ->with(['fieldVisits' => fn ($q) => $q->orderBy('sequence')])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'number', 'status']);

        return Inertia::render('Field/Public/CustomerDashboard', [
            'orders' => $orders,
        ]);
    }
}
