<?php

$base = '/home/junior/locerp';

function ensureDir(string $path): void
{
    if (! is_dir($path)) {
        mkdir($path, 0755, true);
    }
}

function writeFile(string $path, string $content): void
{
    ensureDir(dirname($path));
    file_put_contents($path, $content);
}

function serviceStub(string $namespace, string $class, string $body = ''): string
{
    return "<?php\n\nnamespace App\\Services\\$namespace;\n\nclass $class\n{\n$body}\n";
}

function controllerStub(string $namespace, string $class, string $page, ?string $model = null, string $extra = ''): string
{
    $ns = $namespace ? "App\\Http\\Controllers\\$namespace\\" : 'App\\Http\\Controllers\\';
    $useModel = $model ? "use App\\Models\\$model;\n" : '';
    $indexBody = $model
        ? "        \$items = {$model}::query()->latest()->paginate(15);\n\n        return Inertia::render('$page', ['items' => \$items]);"
        : "        return Inertia::render('$page');";

    return "<?php\n\nnamespace {$ns};\n\nuse App\\Http\\Controllers\\Controller;\n$useModel".($extra ? rtrim($extra)."\n" : '')."use Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass $class extends Controller\n{\n    public function index(): Response\n    {\n$indexBody\n    }\n}\n";
}

// Services
$services = [
    'Commercial/AvailabilityService' => "
    public function check(int \$productId, string \$startDate, string \$endDate): array
    {
        \$commitments = \\App\\Models\\OperationalCommitment::query()
            ->where('product_id', \$productId)
            ->where('status', 'active')
            ->where(function (\$q) use (\$startDate, \$endDate) {
                \$q->whereBetween('start_date', [\$startDate, \$endDate])
                    ->orWhereBetween('end_date', [\$startDate, \$endDate]);
            })
            ->count();

        return ['available' => \$commitments === 0, 'conflicts' => \$commitments];
    }
",
    'Commercial/AvailabilityCalendarService' => "
    public function calendar(int \$productId, string \$month): array
    {
        return \\App\\Models\\OperationalCommitment::query()
            ->where('product_id', \$productId)
            ->whereMonth('start_date', substr(\$month, 5, 2))
            ->whereYear('start_date', substr(\$month, 0, 4))
            ->get()
            ->toArray();
    }
",
    'Commercial/RentalService' => "
    public function create(array \$data): \\App\\Models\\CommercialDocument
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$data) {
            \$doc = \\App\\Models\\CommercialDocument::query()->create(array_merge(\$data, [
                'type' => \\App\\Enums\\CommercialDocumentType::Rental,
                'status' => \\App\\Enums\\CommercialDocumentStatus::Draft,
            ]));

            foreach (\$data['items'] ?? [] as \$item) {
                \$doc->items()->create(\$item);
            }

            return \$doc->fresh(['items', 'parties']);
        });
    }
",
    'Commercial/PricingService' => "
    public function resolvePrice(int \$productId, ?int \$variantId = null, ?int \$priceTableId = null): float
    {
        if (\$priceTableId) {
            \$item = \\App\\Models\\PriceTableItem::query()
                ->where('price_table_id', \$priceTableId)
                ->where('product_id', \$productId)
                ->when(\$variantId, fn (\$q) => \$q->where('product_variant_id', \$variantId))
                ->first();

            if (\$item) {
                return (float) \$item->unit_price;
            }
        }

        \$product = \\App\\Models\\Product::query()->findOrFail(\$productId);

        return (float) (\$product->sale_price ?? 0);
    }
",
    'Commercial/QuotationService' => "
    public function create(array \$data): \\App\\Models\\CommercialDocument
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$data) {
            \$doc = \\App\\Models\\CommercialDocument::query()->create(array_merge(\$data, [
                'type' => \\App\\Enums\\CommercialDocumentType::Quotation,
                'status' => \\App\\Enums\\CommercialDocumentStatus::Draft,
            ]));

            foreach (\$data['items'] ?? [] as \$item) {
                \$doc->items()->create(\$item);
            }

            return \$doc->fresh(['items']);
        });
    }
",
    'Operation/ShipmentService' => "
    public function create(array \$data): \\App\\Models\\Shipment
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$data) {
            \$shipment = \\App\\Models\\Shipment::query()->create(\$data);
            foreach (\$data['items'] ?? [] as \$item) {
                \$shipment->items()->create(\$item);
            }

            return \$shipment->fresh('items');
        });
    }
",
    'Operation/ReturnService' => "
    public function create(array \$data): \\App\\Models\\ReturnEntry
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$data) {
            \$return = \\App\\Models\\ReturnEntry::query()->create(\$data);
            foreach (\$data['items'] ?? [] as \$item) {
                \$return->items()->create(\$item);
            }

            return \$return->fresh('items');
        });
    }
",
    'Operation/InspectionService' => '
    public function create(array $data): \\App\\Models\\Inspection
    {
        return \\App\\Models\\Inspection::query()->create($data);
    }
',
    'Operation/MaintenanceService' => "
    public function open(int \$assetId, array \$data): \\App\\Models\\Maintenance
    {
        return \\App\\Models\\Maintenance::query()->create(array_merge(\$data, [
            'asset_id' => \$assetId,
            'status' => 'open',
            'started_at' => now(),
        ]));
    }
",
    'Operation/PurchaseService' => "
    public function create(array \$data): \\App\\Models\\CommercialDocument
    {
        return \\App\\Models\\CommercialDocument::query()->create(array_merge(\$data, [
            'type' => \\App\\Enums\\CommercialDocumentType::PurchaseOrder,
            'status' => \\App\\Enums\\CommercialDocumentStatus::Draft,
        ]));
    }
",
    'Operation/SaleService' => "
    public function create(array \$data): \\App\\Models\\CommercialDocument
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$data) {
            \$sale = \\App\\Models\\CommercialDocument::query()->create(array_merge(\$data, [
                'type' => \\App\\Enums\\CommercialDocumentType::Sale,
                'status' => \\App\\Enums\\CommercialDocumentStatus::Approved,
            ]));

            foreach (\$data['items'] ?? [] as \$item) {
                \$sale->items()->create(\$item);
            }

            return \$sale->fresh('items');
        });
    }
",
    'Fiscal/FiscalDocumentService' => "
    public function emitStub(\\App\\Models\\FiscalDocument \$document): \\App\\Models\\FiscalDocument
    {
        \$document->update([
            'status' => 'authorized',
            'number' => 'STUB-' . str_pad((string) \$document->id, 6, '0', STR_PAD_LEFT),
            'access_key' => str_repeat('0', 44),
        ]);

        return \$document->fresh();
    }
",
    'Fiscal/ContractService' => "
    public function generateStub(\\App\\Models\\ContractTemplate \$template, \\App\\Models\\CommercialDocument \$document): string
    {
        return '[PDF STUB] ' . \$template->name . ' - Doc #' . \$document->number;
    }
",
    'Fiscal/BillingService' => "
    public function generateFromCycle(\\App\\Models\\BillingCycle \$cycle): \\App\\Models\\FinancialTitle
    {
        return \\App\\Models\\FinancialTitle::query()->create([
            'type' => \\App\\Enums\\FinancialTitleType::Receivable,
            'status' => 'open',
            'commercial_document_id' => \$cycle->commercial_document_id,
            'billing_cycle_id' => \$cycle->id,
            'amount' => \$cycle->amount,
            'due_date' => \$cycle->due_date ?? now()->addDays(30),
            'description' => 'Faturamento ciclo ' . \$cycle->cycle_number,
        ]);
    }
",
    'Fiscal/ESignatureService' => "
    public function sendStub(\\App\\Models\\CommercialDocument \$document, array \$signers): \\App\\Models\\EsignatureBatch
    {
        return \\App\\Models\\EsignatureBatch::query()->create([
            'commercial_document_id' => \$document->id,
            'provider' => 'clicksign',
            'status' => 'sent',
            'signers' => \$signers,
            'external_id' => 'stub-' . \\Illuminate\\Support\\Str::uuid(),
            'sent_at' => now(),
        ]);
    }
",
    'Financial/FinancialTitleService' => '
    public function create(array $data): \\App\\Models\\FinancialTitle
    {
        return \\App\\Models\\FinancialTitle::query()->create($data);
    }
',
    'Financial/SettlementService' => "
    public function settle(\\App\\Models\\FinancialTitle \$title, array \$data): \\App\\Models\\FinancialSettlement
    {
        return \\Illuminate\\Support\\Facades\\DB::transaction(function () use (\$title, \$data) {
            \$settlement = \$title->settlements()->create(\$data);
            \$title->increment('paid_amount', \$data['amount']);
            if (\$title->fresh()->paid_amount >= \$title->amount) {
                \$title->update(['status' => 'paid']);
            }

            return \$settlement;
        });
    }
",
    'Financial/CashFlowService' => '
    public function record(array $data): \\App\\Models\\CashFlowEntry
    {
        return \\App\\Models\\CashFlowEntry::query()->create($data);
    }
',
    'Financial/DreService' => "
    public function summary(string \$startDate, string \$endDate): array
    {
        \$revenue = \\App\\Models\\CashFlowEntry::query()
            ->where('type', 'in')
            ->whereBetween('entry_date', [\$startDate, \$endDate])
            ->sum('amount');

        \$expense = \\App\\Models\\CashFlowEntry::query()
            ->where('type', 'out')
            ->whereBetween('entry_date', [\$startDate, \$endDate])
            ->sum('amount');

        return ['revenue' => (float) \$revenue, 'expense' => (float) \$expense, 'result' => (float) \$revenue - \$expense];
    }
",
];

foreach ($services as $path => $body) {
    [$ns, $class] = explode('/', $path);
    writeFile("$base/app/Services/$path.php", serviceStub($ns, $class, $body));
}

// AI Actions
$aiActions = [
    'CreatePartnerAction' => "return ['action' => 'create_partner', 'status' => 'stub'];",
    'CheckAvailabilityAction' => "return app(\\App\\Services\\Commercial\\AvailabilityService::class)->check(\$params['product_id'] ?? 0, \$params['start_date'] ?? now()->toDateString(), \$params['end_date'] ?? now()->addDay()->toDateString());",
    'CreateQuotationAction' => 'return app(\\App\\Services\\Commercial\\QuotationService::class)->create($params);',
    'ListProductsAction' => "return \\App\\Models\\Product::query()->limit(10)->get(['id','name','sku'])->toArray();",
];

foreach ($aiActions as $class => $body) {
    writeFile("$base/app/Services/Ai/Actions/$class.php", "<?php\n\nnamespace App\\Services\\Ai\\Actions;\n\nclass $class\n{\n    public function execute(array \$params = []): mixed\n    {\n        $body\n    }\n}\n");
}

writeFile("$base/app/Services/Ai/AiChatService.php", <<<'PHP'
<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\Ai\Actions\CheckAvailabilityAction;
use App\Services\Ai\Actions\CreatePartnerAction;
use App\Services\Ai\Actions\CreateQuotationAction;
use App\Services\Ai\Actions\ListProductsAction;

class AiChatService
{
    /** @var array<string, class-string> */
    protected array $actions = [
        'create_partner' => CreatePartnerAction::class,
        'check_availability' => CheckAvailabilityAction::class,
        'create_quotation' => CreateQuotationAction::class,
        'list_products' => ListProductsAction::class,
    ];

    public function registry(): array
    {
        return array_keys($this->actions);
    }

    public function executeAction(string $action, array $params = []): mixed
    {
        if (! isset($this->actions[$action])) {
            throw new \InvalidArgumentException("Ação desconhecida: {$action}");
        }

        return app($this->actions[$action])->execute($params);
    }

    public function startConversation(int $userId, string $message): AiConversation
    {
        $conversation = AiConversation::query()->create([
            'user_id' => $userId,
            'title' => substr($message, 0, 80),
        ]);

        $this->addMessage($conversation, 'user', $message);
        $this->addMessage($conversation, 'assistant', '[STUB] Resposta simulada do assistente.');

        return $conversation->fresh('messages');
    }

    public function addMessage(AiConversation $conversation, string $role, string $content, ?array $actions = null): AiMessage
    {
        return $conversation->messages()->create([
            'role' => $role,
            'content' => $content,
            'actions' => $actions,
        ]);
    }
}
PHP);

// Controllers
$controllers = [
    ['Commercial', 'CommercialDocumentController', 'Commercial/Documents/Index', 'CommercialDocument'],
    ['Commercial', 'AvailabilityController', 'Commercial/Availability/Index', null],
    ['Commercial', 'PriceTableController', 'Commercial/PriceTables/Index', 'PriceTable'],
    ['Operation', 'ShipmentController', 'Operation/Shipments/Index', 'Shipment'],
    ['Operation', 'ReturnController', 'Operation/Returns/Index', 'ReturnEntry'],
    ['Operation', 'InspectionController', 'Operation/Inspections/Index', 'Inspection'],
    ['Operation', 'ServiceOrderController', 'Operation/ServiceOrders/Index', 'Maintenance'],
    ['Operation', 'PurchaseController', 'Operation/Purchases/Index', 'CommercialDocument'],
    ['Operation', 'SaleController', 'Operation/Sales/Index', 'CommercialDocument'],
    ['Fiscal', 'FiscalDocumentController', 'Fiscal/Documents/Index', 'FiscalDocument'],
    ['Fiscal', 'ContractController', 'Fiscal/Contracts/Index', 'CommercialDocument'],
    ['Fiscal', 'BillingController', 'Fiscal/Billing/Index', 'BillingCycle'],
    ['Fiscal', 'ContractTemplateController', 'Fiscal/ContractTemplates/Index', 'ContractTemplate'],
    ['Financial', 'FinancialTitleController', 'Financial/Titles/Index', 'FinancialTitle'],
    ['Financial', 'SettlementController', 'Financial/Settlements/Index', 'FinancialSettlement'],
    ['Financial', 'CashFlowController', 'Financial/CashFlow/Index', 'CashFlowEntry'],
    ['Financial', 'ReportController', 'Financial/Reports/Index', null],
    ['Platform', 'WebhookController', 'Platform/Webhooks/Index', 'Webhook'],
    ['Platform', 'ImportExportController', 'Platform/ImportExport/Index', null],
    ['Platform', 'PdvController', 'Platform/Pdv/Index', 'PdvCashSession'],
    ['Platform', 'BankReconciliationController', 'Platform/BankReconciliation/Index', null],
    ['Platform', 'ReportHubController', 'Platform/ReportHub/Index', null],
    ['Api', 'PartnerApiController', null, 'Partner'],
    ['Api', 'ProductApiController', null, 'Product'],
    ['Api', 'CommercialDocumentApiController', null, 'CommercialDocument'],
    ['Api', 'FinancialTitleApiController', null, 'FinancialTitle'],
    ['Ai', 'AiChatController', 'Ai/Chat/Index', 'AiConversation'],
];

foreach ($controllers as [$ns, $class, $page, $model]) {
    if ($ns === 'Api') {
        writeFile("$base/app/Http/Controllers/Api/$class.php", "<?php\n\nnamespace App\\Http\\Controllers\\Api;\n\nuse App\\Http\\Controllers\\Controller;\nuse App\\Models\\$model;\nuse Illuminate\\Http\\JsonResponse;\n\nclass $class extends Controller\n{\n    public function index(): JsonResponse\n    {\n        return response()->json($model::query()->latest()->paginate(15));\n    }\n\n    public function show($model \$item): JsonResponse\n    {\n        return response()->json(\$item);\n    }\n\n    public function store(): JsonResponse\n    {\n        return response()->json(['message' => 'stub'], 501);\n    }\n\n    public function update($model \$item): JsonResponse\n    {\n        return response()->json(['message' => 'stub'], 501);\n    }\n\n    public function destroy($model \$item): JsonResponse\n    {\n        return response()->json(['message' => 'stub'], 501);\n    }\n}\n");
    } elseif ($class === 'AiChatController') {
        writeFile("$base/app/Http/Controllers/Ai/AiChatController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Ai;\n\nuse App\\Http\\Controllers\\Controller;\nuse App\\Models\\AiConversation;\nuse App\\Services\\Ai\\AiChatService;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Auth;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\nuse Symfony\\Component\\HttpFoundation\\StreamedResponse;\n\nclass AiChatController extends Controller\n{\n    public function index(): Response\n    {\n        \$conversations = AiConversation::query()->where('user_id', Auth::id())->latest()->paginate(15);\n\n        return Inertia::render('Ai/Chat/Index', ['conversations' => \$conversations, 'actions' => app(AiChatService::class)->registry()]);\n    }\n\n    public function store(Request \$request, AiChatService \$service)\n    {\n        \$conversation = \$service->startConversation(Auth::id(), \$request->input('message', ''));\n\n        return redirect()->route('ai.chat.index')->with('success', 'Conversa iniciada.');\n    }\n\n    public function stream(Request \$request): StreamedResponse\n    {\n        return response()->stream(function () {\n            echo \"data: [STUB] streaming response\\n\\n\";\n        }, 200, ['Content-Type' => 'text/event-stream']);\n    }\n}\n");
    } elseif ($class === 'AvailabilityController') {
        writeFile("$base/app/Http/Controllers/Commercial/AvailabilityController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Commercial;\n\nuse App\\Http\\Controllers\\Controller;\nuse App\\Services\\Commercial\\AvailabilityCalendarService;\nuse App\\Services\\Commercial\\AvailabilityService;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass AvailabilityController extends Controller\n{\n    public function index(): Response\n    {\n        return Inertia::render('Commercial/Availability/Index');\n    }\n\n    public function check(Request \$request, AvailabilityService \$service)\n    {\n        return response()->json(\$service->check(\n            (int) \$request->input('product_id'),\n            \$request->input('start_date'),\n            \$request->input('end_date')\n        ));\n    }\n\n    public function calendar(Request \$request, AvailabilityCalendarService \$service)\n    {\n        return response()->json(\$service->calendar((int) \$request->input('product_id'), \$request->input('month', now()->format('Y-m'))));\n    }\n}\n");
    } elseif ($class === 'CommercialDocumentController') {
        writeFile("$base/app/Http/Controllers/Commercial/CommercialDocumentController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Commercial;\n\nuse App\\Enums\\CommercialDocumentType;\nuse App\\Http\\Controllers\\Controller;\nuse App\\Models\\CommercialDocument;\nuse App\\Services\\Commercial\\QuotationService;\nuse App\\Services\\Commercial\\RentalService;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass CommercialDocumentController extends Controller\n{\n    public function index(Request \$request): Response\n    {\n        \$type = \$request->input('type');\n        \$items = CommercialDocument::query()->when(\$type, fn (\$q) => \$q->where('type', \$type))->latest()->paginate(15);\n\n        return Inertia::render('Commercial/Documents/Index', ['items' => \$items, 'type' => \$type]);\n    }\n\n    public function storeRental(Request \$request, RentalService \$service)\n    {\n        \$doc = \$service->create(\$request->all());\n\n        return redirect()->route('commercial.documents.index', ['type' => CommercialDocumentType::Rental->value]);\n    }\n\n    public function storeQuotation(Request \$request, QuotationService \$service)\n    {\n        \$doc = \$service->create(\$request->all());\n\n        return redirect()->route('commercial.documents.index', ['type' => CommercialDocumentType::Quotation->value]);\n    }\n}\n");
    } elseif ($class === 'ImportExportController') {
        writeFile("$base/app/Http/Controllers/Platform/ImportExportController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Platform;\n\nuse App\\Http\\Controllers\\Controller;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass ImportExportController extends Controller\n{\n    public function index(): Response { return Inertia::render('Platform/ImportExport/Index'); }\n    public function import(Request \$request) { return response()->json(['message' => 'CSV import stub', 'rows' => 0]); }\n    public function export(Request \$request) { return response()->json(['message' => 'CSV export stub']); }\n}\n");
    } elseif ($class === 'PdvController') {
        writeFile("$base/app/Http/Controllers/Platform/PdvController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Platform;\n\nuse App\\Http\\Controllers\\Controller;\nuse App\\Models\\PdvCashSession;\nuse App\\Services\\Operation\\SaleService;\nuse Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Auth;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass PdvController extends Controller\n{\n    public function index(): Response\n    {\n        return Inertia::render('Platform/Pdv/Index', ['sessions' => PdvCashSession::query()->latest()->paginate(10)]);\n    }\n\n    public function openCash(Request \$request)\n    {\n        PdvCashSession::query()->create(array_merge(\$request->all(), ['status' => 'open', 'opened_by' => Auth::id(), 'opened_at' => now()]));\n        return redirect()->route('platform.pdv.index');\n    }\n\n    public function quickSale(Request \$request, SaleService \$service)\n    {\n        \$service->create(\$request->all());\n        return redirect()->route('platform.pdv.index');\n    }\n\n    public function closeCash(PdvCashSession \$session, Request \$request)\n    {\n        \$session->update(array_merge(\$request->all(), ['status' => 'closed', 'closed_by' => Auth::id(), 'closed_at' => now()]));\n        return redirect()->route('platform.pdv.index');\n    }\n}\n");
    } elseif ($class === 'BankReconciliationController') {
        writeFile("$base/app/Http/Controllers/Platform/BankReconciliationController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Platform;\n\nuse App\\Http\\Controllers\\Controller;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass BankReconciliationController extends Controller\n{\n    public function index(): Response { return Inertia::render('Platform/BankReconciliation/Index'); }\n    public function importOfx(Request \$request) { return response()->json(['message' => 'OFX import stub', 'transactions' => []]); }\n}\n");
    } elseif ($class === 'ReportHubController') {
        writeFile("$base/app/Http/Controllers/Platform/ReportHubController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Platform;\n\nuse App\\Http\\Controllers\\Controller;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass ReportHubController extends Controller\n{\n    private array \$hubs = ['cadastros','financeiro','contratos','vendas','os','estoque','fiscal','logs'];\n\n    public function index(): Response { return Inertia::render('Platform/ReportHub/Index', ['hubs' => \$this->hubs]); }\n    public function show(string \$hub) { return response()->json(['hub' => \$hub, 'data' => [], 'message' => 'report stub']); }\n}\n");
    } elseif ($class === 'ReportController') {
        writeFile("$base/app/Http/Controllers/Financial/ReportController.php", "<?php\n\nnamespace App\\Http\\Controllers\\Financial;\n\nuse App\\Http\\Controllers\\Controller;\nuse App\\Services\\Financial\\DreService;\nuse Illuminate\\Http\\Request;\nuse Inertia\\Inertia;\nuse Inertia\\Response;\n\nclass ReportController extends Controller\n{\n    public function index(): Response { return Inertia::render('Financial/Reports/Index'); }\n    public function dre(Request \$request, DreService \$service) { return response()->json(\$service->summary(\$request->input('start'), \$request->input('end'))); }\n}\n");
    } else {
        writeFile("$base/app/Http/Controllers/$ns/$class.php", controllerStub($ns, $class, $page, $model));
    }
}

// Inertia stub pages
$pages = [
    'Commercial/Documents/Index', 'Commercial/Availability/Index', 'Commercial/PriceTables/Index',
    'Operation/Shipments/Index', 'Operation/Returns/Index', 'Operation/Inspections/Index',
    'Operation/ServiceOrders/Index', 'Operation/Purchases/Index', 'Operation/Sales/Index',
    'Fiscal/Documents/Index', 'Fiscal/Contracts/Index', 'Fiscal/Billing/Index', 'Fiscal/ContractTemplates/Index',
    'Financial/Titles/Index', 'Financial/Settlements/Index', 'Financial/CashFlow/Index', 'Financial/Reports/Index',
    'Platform/Webhooks/Index', 'Platform/ImportExport/Index', 'Platform/Pdv/Index',
    'Platform/BankReconciliation/Index', 'Platform/ReportHub/Index', 'Ai/Chat/Index',
];

foreach ($pages as $page) {
    $title = basename(str_replace('/', ' ', $page));
    $content = <<<JSX
import AppShell from '@/Layouts/AppShell';
import { Head } from '@inertiajs/react';

export default function Index({ items, conversations, hubs, sessions, actions, type }) {
    const data = items?.data || conversations?.data || sessions?.data || hubs || actions || [];
    return (
        <>
            <Head title="$title" />
            <AppShell header={<h1 className="text-xl font-semibold">$title</h1>}>
                <p className="text-sm text-gray-600 dark:text-gray-400">Módulo em construção — Ondas 2-7.</p>
                {type && <p className="mt-2 text-xs">Tipo: {type}</p>}
                {Array.isArray(data) && data.length > 0 && (
                    <pre className="mt-4 overflow-auto rounded bg-gray-100 p-3 text-xs dark:bg-gray-800">{JSON.stringify(data, null, 2)}</pre>
                )}
            </AppShell>
        </>
    );
}
JSX;
    writeFile("$base/resources/js/Pages/$page.jsx", $content);
}

echo "Generated services, controllers, pages\n";
