<?php

namespace App\Http\Controllers\Platform;

use App\Enums\CommercialDocumentType;
use App\Enums\PrintDocumentType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use App\Models\PdvCashSession;
use App\Models\PdvRegister;
use App\Models\Product;
use App\Models\User;
use App\Services\Platform\PdvService;
use App\Services\Platform\PdvSettingService;
use App\Services\PrintLayouts\Assemblers\PdvReceiptAssembler;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Services\PrintLayouts\PrintLayoutOutput;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Services\PrintLayouts\PrintLayoutService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Http\ListMoneySummary;
use App\Support\Http\ListQuery;
use App\Support\Http\TqlListProps;
use App\Support\Organization\LocationAccess;
use App\Support\Tql\PdvCashSessionTqlFields;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class PdvController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const CASH_MOVEMENT_ATTRIBUTES = [
        'amount' => 'valor',
        'post_to_financial' => 'lançar no financeiro',
        'partner_id' => 'parceiro',
        'notes' => 'observações',
    ];

    public function __construct(
        private readonly PdvService $pdvService,
        private readonly PdvSettingService $pdvSettings,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $this->authorizePdv('pdv.open');

        return $this->renderRegisterPicker($request, $tql);
    }

    public function terminal(Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        if (! $this->resolveCurrentSession()) {
            return redirect()->route('platform.pdv.index')
                ->with('error', 'Abra um caixa antes de acessar o terminal.');
        }

        return redirect()->route('platform.pdv.index');
    }

    public function sessions(): RedirectResponse
    {
        $this->authorizePdv('pdv.open');

        return redirect()->route('platform.pdv.index')
            ->with('open_pdv_sessions_history', true);
    }

    public function cashSessions(): RedirectResponse
    {
        $this->authorizePdv('pdv.open');

        return redirect()->route('platform.pdv.index')
            ->with('open_pdv_sessions_history', true);
    }

    public function showSession(PdvCashSession $session): RedirectResponse
    {
        $this->authorizePdv('pdv.open');

        return redirect()->route('platform.pdv.index')
            ->with('open_pdv_sessions_history', true);
    }

    public function openCash(Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.open');

        $validated = $request->validate([
            'pdv_register_id' => ['required', 'exists:pdv_registers,id'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'post_to_financial' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $register = PdvRegister::query()->findOrFail($validated['pdv_register_id']);
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($register->branch_id);
        $this->pdvService->openSession($register, $validated);

        $request->session()->put('pdv_register_id', $register->id);

        return redirect()->route('platform.pdv.index')->with('success', 'Caixa aberto.');
    }

    public function quickSale(Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        $openSession = $this->resolveCurrentSessionOrFail();

        $validated = $request->validate([
            'partner_id' => ['nullable', 'exists:partners,id'],
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'payment_method' => ['nullable', 'string', 'max:100'],
        ]);

        $product = Product::query()->findOrFail($validated['product_id']);
        $quantity = (float) $validated['quantity'];
        $unitPrice = (float) $validated['unit_price'];

        try {
            $this->pdvService->finalizeSale($openSession, [[
                'product_id' => $product->id,
                'description' => $product->name,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => round($quantity * $unitPrice, 2),
            ]], [
                'partner_id' => $validated['partner_id'] ?? null,
                'payment_method' => $validated['payment_method'] ?? 'Dinheiro',
                'payment_terms' => 'cash',
            ]);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['sale' => $exception->getMessage()]);
        }

        return redirect()->route('platform.pdv.index')->with('success', 'Venda registrada.');
    }

    public function finalizeSale(Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        $openSession = $this->resolveCurrentSessionOrFail();

        $validated = $request->validate([
            'partner_id' => ['nullable', 'exists:partners,id'],
            'salesperson_id' => ['nullable', 'uuid'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method' => ['required_with:payments', 'string'],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0.01'],
            'payment_method' => ['nullable', 'string'],
            'payment_terms' => ['nullable', 'string'],
            'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
            'sale_id' => ['nullable', 'uuid', 'exists:commercial_documents,id'],
            'transmit' => ['nullable', 'boolean'],
        ]);

        $items = collect($validated['items'])->map(function (array $item) {
            $product = Product::query()->findOrFail($item['product_id']);
            $qty = (float) $item['quantity'];
            $unit = (float) $item['unit_price'];
            $lineDiscount = (float) ($item['discount'] ?? 0);

            return [
                'product_id' => $product->id,
                'description' => $product->name,
                'quantity' => $qty,
                'unit_price' => $unit,
                'total' => round(($qty * $unit) - $lineDiscount, 2),
            ];
        })->all();

        $validated['transmit'] = $request->boolean('transmit', true);

        try {
            $sale = $this->pdvService->finalizeSale($openSession, $items, $validated, $validated['payments'] ?? null);
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['sale' => $exception->getMessage()]);
        } catch (ValidationException $exception) {
            return $this->redirectWithNfceRejection(
                $openSession,
                collect($exception->errors())->flatten()->first() ?: 'NFC-e não autorizada. A venda permanece em aberto.',
            );
        }

        if ($this->pdvService->nfceConfirmationRequired($openSession)) {
            if (! $validated['transmit']) {
                return redirect()->route('platform.pdv.index')
                    ->with('success', 'Pagamento salvo. Transmita a NFC-e para confirmar a venda.');
            }

            if ($this->pdvService->authorizedNfceForSale($sale) === null) {
                return $this->redirectWithNfceRejection(
                    $openSession,
                    $this->pdvService->nfceRejectionMessage($sale) ?? 'NFC-e não autorizada. A venda permanece em aberto.',
                    $sale,
                );
            }

            return redirect()->route('platform.pdv.index')
                ->with('success', 'NFC-e autorizada. Venda confirmada.')
                ->with('pdv_completed_sale', $this->buildCompletedSaleFlash($sale));
        }

        return redirect()->route('platform.pdv.index')
            ->with('success', 'Venda finalizada com sucesso!')
            ->with('pdv_completed_sale', $this->buildCompletedSaleFlash($sale));
    }

    public function holdSale(Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        $openSession = $this->resolveCurrentSessionOrFail();

        $validated = $request->validate([
            'partner_id' => ['nullable', 'exists:partners,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        $items = collect($validated['items'])->map(fn (array $item) => [
            'product_id' => $item['product_id'],
            'description' => Product::query()->find($item['product_id'])?->name,
            'quantity' => (float) $item['quantity'],
            'unit_price' => (float) $item['unit_price'],
            'total' => round((float) $item['quantity'] * (float) $item['unit_price'], 2),
        ])->all();

        $this->pdvService->holdSale($openSession, $items, $validated);

        return redirect()->route('platform.pdv.index')->with('success', 'Venda aguardando.');
    }

    public function cancelSale(CommercialDocument $sale): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        try {
            $this->pdvService->cancelSale($sale);
        } catch (InvalidArgumentException $exception) {
            // QA2-COM-060: venda finalizada (financeiro lançado) ou já cancelada volta 422 com a mensagem, não 500.
            throw ValidationException::withMessages(['sale' => $exception->getMessage()]);
        }

        return back()->with('success', 'Venda cancelada.');
    }

    public function lookupProducts(Request $request): JsonResponse
    {
        $this->authorizePdv('pdv.sell');

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json([
            'products' => $this->pdvService->lookupProducts($validated['q'] ?? null),
        ]);
    }

    public function supply(PdvCashSession $session, Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.withdrawal');
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($session->branch_id);

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'post_to_financial' => ['boolean'],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['amount.required' => 'Informe o valor do reforço.'], self::CASH_MOVEMENT_ATTRIBUTES);

        $this->pdvService->supply($session, $validated);

        return redirect()->route('platform.pdv.index')->with('success', 'Reforço registrado.');
    }

    public function withdrawal(PdvCashSession $session, Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.withdrawal');
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($session->branch_id);

        // QA2-X-025: mensagens com o nome do campo em português.
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'post_to_financial' => ['boolean'],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['amount.required' => 'Informe o valor da sangria.'], self::CASH_MOVEMENT_ATTRIBUTES);

        $this->pdvService->withdrawal($session, $validated);

        return redirect()->route('platform.pdv.index')->with('success', 'Sangria registrada.');
    }

    public function closeCash(PdvCashSession $session, Request $request): RedirectResponse
    {
        $this->authorizePdv('pdv.close');
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($session->branch_id);

        if ($session->status === 'closed') {
            return redirect()->route('platform.pdv.index')->with('error', 'Este caixa já está fechado.');
        }

        $validated = $request->validate([
            'counted_balance' => ['nullable', 'numeric', 'min:0'],
            'post_to_financial' => ['boolean'],
            'post_variance_to_financial' => ['boolean'],
        ]);

        $this->pdvService->closeSession($session, $validated);

        $request->session()->forget('pdv_register_id');

        return redirect()->route('platform.pdv.index')->with('success', 'Caixa fechado.');
    }

    public function emitNfce(CommercialDocument $sale): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        try {
            $fiscalDocument = $this->pdvService->emitNfceStub($sale);
        } catch (ValidationException $exception) {
            return $this->redirectWithNfceRejection(
                null,
                collect($exception->errors())->flatten()->first() ?: 'NFC-e não autorizada. A venda permanece em aberto.',
                $sale,
                back: true,
            );
        }

        $sale = $sale->fresh();

        if ($fiscalDocument->status !== 'authorized') {
            return $this->redirectWithNfceRejection(
                null,
                $this->pdvService->nfceRejectionMessage($sale) ?? 'NFC-e não autorizada. A venda permanece em aberto.',
                $sale,
                back: true,
            );
        }

        $sale = $this->pdvService->confirmAuthorizedSale($sale);

        return back()
            ->with('success', 'NFC-e autorizada. Venda confirmada.')
            ->with('pdv_nfce_emitted', [
                'fiscal_document_id' => $fiscalDocument->id,
                'sale_id' => $sale->id,
            ])
            ->with('pdv_completed_sale', $this->buildCompletedSaleFlash($sale));
    }

    public function printReceipt(
        CommercialDocument $sale,
        PrintLayoutService $printLayouts,
        PrintLayoutHtmlRenderer $renderer,
        PrintLayoutPdfRenderer $pdfRenderer,
        PdvReceiptAssembler $assembler,
    ): HttpResponse|View {
        $this->authorizePdv('pdv.sell');

        if ($sale->type !== CommercialDocumentType::Sale) {
            abort(404, 'Somente vendas PDV possuem recibo.');
        }

        $layout = $printLayouts->defaultFor(
            PrintDocumentType::PdvReceipt,
            request()->query('layout'),
        );

        $filename = 'recibo-pdv-'.str($sale->number ?? $sale->id)->slug('_').'.pdf';

        return PrintLayoutOutput::respond(
            $layout,
            $assembler->fromSale($sale),
            $renderer,
            $pdfRenderer,
            $filename,
        );
    }

    public function returnSale(CommercialDocument $sale): RedirectResponse
    {
        $this->authorizePdv('pdv.sell');

        // QA2-FIN-012: a devolução aberta pelo PDV leva o caixa aberto do operador (o reembolso sai da gaveta).
        return redirect()
            ->route('operation.returns.index')
            ->with('workspace_modal', [
                'type' => 'create',
                'recordId' => null,
                'data' => array_filter([
                    'source_sale_id' => $sale->id,
                    'pdv_session_id' => $this->resolveCurrentSession()?->id,
                ]),
                'reloadOnly' => ['modalProps', 'createFormProps'],
            ]);
    }

    public function scalesIndex(): RedirectResponse
    {
        $this->authorizePdv('pdv.open');

        return redirect()->route('settings.pdv-scales.index');
    }

    public function storeScale(Request $request): RedirectResponse
    {
        return redirect()->route('settings.pdv-scales.index');
    }

    public function storeScaleChannel(Request $request): RedirectResponse
    {
        return redirect()->route('settings.pdv-scales.index');
    }

    protected function renderRegisterPicker(Request $request, SimpleFieldQlService $tql): Response
    {
        $registers = PdvRegister::query()
            ->with(['branch', 'financialAccount', 'openSession'])
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (PdvRegister $register) => [
                'id' => $register->id,
                'name' => $register->name,
                'code' => $register->code,
                'branch' => $register->branch,
                'financial_account' => $register->financialAccount,
                'open_session' => $register->openSession,
                'is_open' => $register->openSession !== null,
                'opened_by_me' => $register->openSession?->opened_by === Auth::id(),
            ]);

        $session = $this->resolveCurrentSession();
        $sessionSummary = $session ? $this->pdvService->sessionSummary($session) : null;

        $settings = $this->pdvSettings->all();

        return Inertia::render('Platform/Pdv/RegisterPicker', [
            'registers' => $registers,
            'terminal' => $session ? $this->buildTerminalPayload($session, $sessionSummary, $request) : null,
            'modalProps' => $this->resolvePdvModalProps($request, $session, $sessionSummary),
            'sessionsHistory' => $request->input('_modal') === 'sessions'
                ? $this->buildSessionsHistoryPayload($request, $tql)
                : null,
            'openSessionsHistory' => (bool) $request->session()->pull('open_pdv_sessions_history'),
            'autoPostOpeningToFinancial' => (bool) ($settings['auto_post_opening_to_financial'] ?? false),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildSessionsHistoryPayload(Request $request, SimpleFieldQlService $tql): array
    {
        $fields = PdvCashSessionTqlFields::definitions();
        $fields['status']['values'] = [
            ['id' => 'open', 'name' => 'Aberto'],
            ['id' => 'closed', 'name' => 'Fechado'],
        ];

        $query = PdvCashSession::query()->with(['branch', 'financialAccount', 'register']);

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PdvCashSessionTqlFields::labels(),
            [],
        );

        return [
            'sessions' => ListQuery::paginate(
                $query,
                $request,
                ['status', 'opening_balance', 'closing_balance', 'opened_at', 'closed_at', 'created_at'],
                'opened_at',
                'desc',
                15,
            ),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'valueSummary' => ListMoneySummary::make(clone $query, [
                'opening_balance' => 'Saldo abertura',
                'closing_balance' => 'Saldo fechamento',
            ], 'turnos'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildTerminalPayload(PdvCashSession $session, array $sessionSummary, ?Request $request = null): array
    {
        $session->load(['branch', 'financialAccount', 'register']);
        $defaultConsumerPartner = $this->pdvService->defaultConsumerPartner();

        $partners = Partner::query()
            ->where('is_client', true)
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);

        if ($defaultConsumerPartner && ! $partners->contains('id', $defaultConsumerPartner->id)) {
            $partners->prepend($defaultConsumerPartner->only(['id', 'name']));
        }

        return [
            'openSession' => $session,
            'sessionSummary' => $sessionSummary,
            'defaultConsumerPartner' => $defaultConsumerPartner?->only(['id', 'name']),
            'currentOperator' => Auth::user()?->only(['id', 'name']),
            'paymentMethods' => PaymentMethod::query()->where('available_pdv', true)->where('active', true)->orderBy('name')->get(['id', 'name', 'type', 'max_installments']),
            'partners' => $partners,
            'salespeople' => User::query()->orderBy('name')->limit(50)->get(['id', 'name']),
            'emitNfceMode' => $this->pdvService->nfceConfirmationRequired($session) ? '1' : '0',
            'openSale' => $this->pdvService->openCheckoutPresentation($session),
            'requireSalesperson' => (bool) ($this->pdvSettings->all()['require_salesperson'] ?? false),
            'requirePartner' => (bool) ($this->pdvSettings->all()['require_partner'] ?? false),
            'completedSale' => $request?->session()->pull('pdv_completed_sale'),
            'nfceEmitted' => $request?->session()->pull('pdv_nfce_emitted'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCompletedSaleFlash(CommercialDocument $sale): array
    {
        $emitMode = Branch::query()->whereKey($sale->branch_id)->value('nfce_emission_enabled') ? '1' : '0';
        $fiscalDocument = $this->pdvService->authorizedNfceForSale($sale);
        $nfceEmitted = $fiscalDocument !== null;

        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => (float) $sale->total,
            'fiscal_document_id' => $fiscalDocument?->id,
            'nfce_emitted' => $nfceEmitted,
            'emit_nfce_mode' => $emitMode,
        ];
    }

    private function redirectWithNfceRejection(
        ?PdvCashSession $session,
        string $message,
        ?CommercialDocument $sale = null,
        bool $back = false,
    ): RedirectResponse {
        $redirect = $back
            ? back()->with('error', $message)
            : redirect()->route('platform.pdv.index')->with('error', $message);

        $feedback = $sale instanceof CommercialDocument
            ? $this->pdvService->nfceRejectionFeedback($sale)
            : ($session instanceof PdvCashSession
                ? $this->pdvService->nfceRejectionFeedbackForSession($session)
                : null);

        if (is_array($feedback)) {
            $redirect->with('sale_bill_result', $feedback);
        }

        return $redirect;
    }

    protected function resolveCurrentSession(): ?PdvCashSession
    {
        $userId = Auth::id();

        $session = PdvCashSession::query()
            ->where('status', 'open')
            ->where('opened_by', $userId)
            ->latest('opened_at')
            ->first();

        if ($session) {
            return $session;
        }

        $registerId = session('pdv_register_id');

        if (! $registerId) {
            return null;
        }

        return PdvCashSession::query()
            ->where('status', 'open')
            ->where('pdv_register_id', $registerId)
            ->where('opened_by', $userId)
            ->first();
    }

    protected function resolveCurrentSessionOrFail(): PdvCashSession
    {
        return $this->resolveCurrentSession()
            ?? throw new ModelNotFoundException('Nenhum caixa aberto.');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolvePdvModalProps(Request $request, ?PdvCashSession $session, ?array $sessionSummary): ?array
    {
        return match ($request->input('_modal')) {
            'show-session' => $this->resolveShowSessionModalProps($request),
            'cash-ops' => $session && $sessionSummary
                ? [
                    'openSession' => $session->load(['branch', 'financialAccount', 'register']),
                    'sessionSummary' => $sessionSummary,
                ]
                : null,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveOpenCashModalProps(Request $request): ?array
    {
        if ($request->input('_modal') !== 'open-cash') {
            return null;
        }

        $registerId = $request->input('_register') ?? $request->input('_record');

        if (! $registerId) {
            return null;
        }

        $register = PdvRegister::query()->with(['branch', 'financialAccount'])->find($registerId);

        if (! $register) {
            return null;
        }

        return ['register' => $register];
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function resolveShowSessionModalProps(Request $request): ?array
    {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        $session = PdvCashSession::query()->with(['branch', 'financialAccount', 'register'])->find($recordId);

        if (! $session) {
            return null;
        }

        return [
            'session' => $session,
            'summary' => $this->pdvService->sessionSummary($session),
        ];
    }

    private function authorizePdv(string $permission): void
    {
        $user = Auth::user();

        if ($user && $user->can($permission)) {
            return;
        }

        if ($user && $user->hasRole('admin')) {
            return;
        }

        abort(403, 'Sem permissão para esta operação de PDV.');
    }
}
