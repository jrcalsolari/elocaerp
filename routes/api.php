<?php

use App\Http\Controllers\Api\CommercialDocumentApiController;
use App\Http\Controllers\Api\FinancialTitleApiController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\V1\Auth\TokenController;
use App\Http\Controllers\Api\V1\BranchApiController;
use App\Http\Controllers\Api\V1\BrazilianLookupApiController;
use App\Http\Controllers\Api\V1\Cockpit\CockpitApiController;
use App\Http\Controllers\Api\V1\Commercial\AvailabilityApiController;
use App\Http\Controllers\Api\V1\Commercial\PriceTableApiController;
use App\Http\Controllers\Api\V1\Construtor\ConstrutorConnectionProxyController;
use App\Http\Controllers\Api\V1\Construtor\ExtTableApiController;
use App\Http\Controllers\Api\V1\Field\FieldDeviceApiController;
use App\Http\Controllers\Api\V1\Field\FieldGpsApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileAgendaApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileAgendaRouteApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileBackpackApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileBasePointApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileBootstrapController;
use App\Http\Controllers\Api\V1\Field\FieldMobileCustomerApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileDispatchApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileEquipmentApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileExecutionApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileLookupApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileManagerSummaryApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileNotificationApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileOrderLineApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobilePartUnitApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobilePauseReasonApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobilePendingTasksApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileQuotationApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileReimbursementApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileStorageApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileStorageRequestApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileTechnicianApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileTicketApiController;
use App\Http\Controllers\Api\V1\Field\FieldMobileVehicleApiController;
use App\Http\Controllers\Api\V1\Field\FieldRoutingUsageApiController;
use App\Http\Controllers\Api\V1\Field\FieldSyncApiController;
use App\Http\Controllers\Api\V1\Field\FieldSyncUploadApiController;
use App\Http\Controllers\Api\V1\Field\FieldVisitApiController;
use App\Http\Controllers\Api\V1\Field\FieldVisitSignatureApiController;
use App\Http\Controllers\Api\V1\Financial\CashFlowApiController;
use App\Http\Controllers\Api\V1\Financial\FinancialSettlementApiController;
use App\Http\Controllers\Api\V1\Fiscal\BillingCycleApiController;
use App\Http\Controllers\Api\V1\Fiscal\ContractApiController;
use App\Http\Controllers\Api\V1\Fiscal\FiscalDocumentApiController;
use App\Http\Controllers\Api\V1\Integrations\InboundWebhookReceiverController;
use App\Http\Controllers\Api\V1\LookupApiController;
use App\Http\Controllers\Api\V1\Operation\InspectionApiController;
use App\Http\Controllers\Api\V1\Operation\OperationalCommitmentApiController;
use App\Http\Controllers\Api\V1\Operation\RentalReturnApiController;
use App\Http\Controllers\Api\V1\Operation\ShipmentApiController;
use App\Http\Controllers\Api\V1\Partner\CarrierPartnerController;
use App\Http\Controllers\Api\V1\Partner\ClientPartnerController;
use App\Http\Controllers\Api\V1\Partner\EmployeePartnerController;
use App\Http\Controllers\Api\V1\Partner\LeadPartnerController;
use App\Http\Controllers\Api\V1\Partner\PartnerController;
use App\Http\Controllers\Api\V1\Partner\RepresentativePartnerController;
use App\Http\Controllers\Api\V1\Partner\SupplierPartnerController;
use App\Http\Controllers\Api\V1\Pdv\PdvSessionApiController;
use App\Http\Controllers\Api\V1\ProductAssetApiController;
use App\Http\Controllers\Api\V1\ServiceApiController;
use App\Http\Controllers\Api\V1\Settings\ChartOfAccountApiController;
use App\Http\Controllers\Api\V1\Settings\CostCenterApiController;
use App\Http\Controllers\Api\V1\Settings\CustomFieldDefinitionApiController;
use App\Http\Controllers\Api\V1\Settings\FinancialAccountApiController;
use App\Http\Controllers\Api\V1\Settings\PartnerClassificationApiController;
use App\Http\Controllers\Api\V1\Settings\PartnerOriginApiController;
use App\Http\Controllers\Api\V1\Settings\PaymentMethodApiController;
use App\Http\Controllers\Api\V1\Settings\ProductCategoryApiController;
use App\Http\Controllers\Api\V1\Settings\ProductUnitApiController;
use App\Http\Controllers\Api\V1\Settings\SalesChannelApiController;
use App\Http\Controllers\Api\V1\Settings\SlaPolicyApiController;
use App\Http\Controllers\Api\V1\Settings\StatusDefinitionApiController;
use App\Http\Controllers\Api\V1\Settings\UserApiController;
use App\Http\Controllers\Api\V1\Stock\StockBalanceApiController;
use App\Http\Controllers\Api\V1\Stock\StockMovementApiController;
use App\Http\Controllers\Api\V1\WarehouseApiController;
use App\Http\Middleware\EnsureTenantMfaSatisfied;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->group(function () {
    Route::post('auth/token', [TokenController::class, 'store'])
        ->middleware('throttle:api')
        ->name('auth.token.store');

    Route::post('hooks/in/{token}', InboundWebhookReceiverController::class)
        ->middleware(['tenant.initialized', 'throttle:inbound-webhook'])
        ->where('token', '[A-Za-z0-9]{20,64}')
        ->name('inbound-webhooks.receive');

    Route::middleware(['tenant.initialized', 'auth:sanctum', 'tenant.member', EnsureTenantMfaSatisfied::class, 'field.token.scope', 'route.permission'])->group(function () {
        Route::delete('auth/token', [TokenController::class, 'destroy'])->name('auth.token.destroy');
        Route::get('auth/me', [TokenController::class, 'me'])->name('auth.me');

        Route::apiResource('partner-origins', PartnerOriginApiController::class)->except(['create', 'edit']);
        Route::apiResource('partner-classifications', PartnerClassificationApiController::class)->except(['create', 'edit']);

        $partnerRoles = [
            'leads' => LeadPartnerController::class,
            'clients' => ClientPartnerController::class,
            'suppliers' => SupplierPartnerController::class,
            'carriers' => CarrierPartnerController::class,
            'employees' => EmployeePartnerController::class,
            'representatives' => RepresentativePartnerController::class,
        ];

        foreach ($partnerRoles as $segment => $controller) {
            Route::get("partners/{$segment}", [$controller, 'index'])->name("partners.{$segment}.index");
            Route::post("partners/{$segment}", [$controller, 'store'])->name("partners.{$segment}.store");
            Route::get("partners/{$segment}/{partner}", [$controller, 'show'])->name("partners.{$segment}.show");
            Route::match(['put', 'patch'], "partners/{$segment}/{partner}", [$controller, 'update'])->name("partners.{$segment}.update");
            Route::delete("partners/{$segment}/{partner}", [$controller, 'destroy'])->name("partners.{$segment}.destroy");
        }

        Route::apiResource('partners', PartnerController::class);
        Route::apiResource('products', ProductApiController::class);
        Route::apiResource('services', ServiceApiController::class);
        Route::get('commercial-documents/{commercialDocument}/nfe/danfe', [CommercialDocumentApiController::class, 'nfeDanfe'])
            ->name('commercial-documents.nfe.danfe');
        Route::get('commercial-documents/{commercialDocument}/nfe/download', [CommercialDocumentApiController::class, 'nfeDownload'])
            ->name('commercial-documents.nfe.download');
        Route::apiResource('commercial-documents', CommercialDocumentApiController::class);
        Route::apiResource('financial-titles', FinancialTitleApiController::class);

        Route::apiResource('branches', BranchApiController::class);
        Route::apiResource('warehouses', WarehouseApiController::class);
        Route::apiResource('product-categories', ProductCategoryApiController::class);
        Route::apiResource('product-units', ProductUnitApiController::class);
        Route::apiResource('payment-methods', PaymentMethodApiController::class);
        Route::apiResource('chart-of-accounts', ChartOfAccountApiController::class);
        Route::apiResource('financial-accounts', FinancialAccountApiController::class);
        Route::apiResource('cost-centers', CostCenterApiController::class);
        Route::apiResource('status-definitions', StatusDefinitionApiController::class);
        Route::apiResource('sales-channels', SalesChannelApiController::class);
        Route::apiResource('sla-policies', SlaPolicyApiController::class);
        Route::apiResource('custom-field-definitions', CustomFieldDefinitionApiController::class)->only(['index', 'show']);
        Route::apiResource('users', UserApiController::class)->only(['index', 'show', 'update']);

        Route::get('lookups/{entity}', [LookupApiController::class, 'search'])->name('lookups.search');
        Route::get('lookups/partners/document/{document}', [LookupApiController::class, 'partnerByDocument'])->name('lookups.partner-document');
        Route::get('lookups/partners/{partner}/addresses', [LookupApiController::class, 'partnerAddresses'])->name('lookups.partner-addresses');
        Route::get('lookups/products/{product}/assets', [LookupApiController::class, 'productAssets'])->name('lookups.product-assets');

        Route::prefix('brazilian')->name('brazilian.')->group(function () {
            Route::get('cep/{cep}', [BrazilianLookupApiController::class, 'cep'])->name('cep');
            Route::get('cnpj/{cnpj}', [BrazilianLookupApiController::class, 'cnpj'])->name('cnpj');
            Route::get('ncm/{code}', [BrazilianLookupApiController::class, 'ncm'])->name('ncm');
        });

        Route::apiResource('financial-settlements', FinancialSettlementApiController::class)->only(['index', 'show', 'store']);
        Route::post('financial-settlements/{financialSettlement}/reverse', [FinancialSettlementApiController::class, 'reverse'])
            ->name('financial-settlements.reverse');

        Route::get('stock-balances', [StockBalanceApiController::class, 'index'])->name('stock-balances.index');
        Route::get('stock-movements', [StockMovementApiController::class, 'index'])->name('stock-movements.index');
        Route::post('stock-movements/adjust', [StockMovementApiController::class, 'adjust'])->name('stock-movements.adjust');
        Route::post('stock-movements/transfer', [StockMovementApiController::class, 'transfer'])->name('stock-movements.transfer');

        Route::apiResource('operational-commitments', OperationalCommitmentApiController::class)->only(['index', 'show']);
        Route::get('availability/check', [AvailabilityApiController::class, 'check'])->name('availability.check');
        Route::get('availability/calendar', [AvailabilityApiController::class, 'calendar'])->name('availability.calendar');

        Route::apiResource('shipments', ShipmentApiController::class)->only(['index', 'show']);
        Route::apiResource('rental-returns', RentalReturnApiController::class)
            ->only(['index', 'show'])
            ->parameters(['rental-returns' => 'returnEntry']);
        Route::apiResource('inspections', InspectionApiController::class)->only(['index', 'show']);

        Route::get('products/{product}/assets', [ProductAssetApiController::class, 'index'])->name('products.assets.index');
        Route::get('products/{product}/assets/{asset}', [ProductAssetApiController::class, 'show'])->name('products.assets.show');

        Route::apiResource('price-tables', PriceTableApiController::class)->only(['index', 'show']);

        Route::apiResource('fiscal-documents', FiscalDocumentApiController::class)->only(['index', 'show']);
        Route::apiResource('billing-cycles', BillingCycleApiController::class)->only(['index', 'show']);
        Route::apiResource('contracts', ContractApiController::class)
            ->only(['index', 'show'])
            ->parameters(['contracts' => 'commercialDocument']);

        Route::get('cash-flow', [CashFlowApiController::class, 'index'])->name('cash-flow.index');

        Route::prefix('field')->name('field.')->group(function () {
            Route::get('mobile/bootstrap', FieldMobileBootstrapController::class)->name('mobile.bootstrap');
            Route::get('mobile/technicians', [FieldMobileTechnicianApiController::class, 'index'])->name('mobile.technicians.index');
            Route::get('mobile/technicians/locations', [FieldMobileTechnicianApiController::class, 'locations'])->name('mobile.technicians.locations');
            Route::get('mobile/dispatch/calendar', [FieldMobileDispatchApiController::class, 'calendar'])->name('mobile.dispatch.calendar');
            Route::post('mobile/dispatch/visits', [FieldMobileDispatchApiController::class, 'store'])->name('mobile.dispatch.visits.store');
            Route::post('mobile/dispatch/optimize', [FieldMobileDispatchApiController::class, 'optimize'])->name('mobile.dispatch.optimize');
            Route::get('mobile/lookups/customers', [FieldMobileLookupApiController::class, 'customers'])->name('mobile.lookups.customers');
            Route::get('mobile/lookups/catalog-products', [FieldMobileLookupApiController::class, 'catalogProducts'])->name('mobile.lookups.catalog-products');
            Route::get('mobile/lookups/cep/{cep}', [FieldMobileLookupApiController::class, 'cep'])->name('mobile.lookups.cep');
            Route::get('mobile/lookups/cnpj/{cnpj}', [FieldMobileLookupApiController::class, 'cnpj'])->name('mobile.lookups.cnpj');
            Route::get('mobile/lookups/partner-addresses', [FieldMobileLookupApiController::class, 'partnerAddresses'])->name('mobile.lookups.partner-addresses');
            Route::get('mobile/lookups/activity-types', [FieldMobileLookupApiController::class, 'activityTypes'])->name('mobile.lookups.activity-types');
            Route::get('mobile/lookups/branches', [FieldMobileLookupApiController::class, 'branches'])->name('mobile.lookups.branches');
            Route::get('mobile/pendings', [FieldMobileExecutionApiController::class, 'pendingsIndex'])->name('mobile.pendings.index');
            Route::post('mobile/pendings', [FieldMobileExecutionApiController::class, 'pendingsStore'])->name('mobile.pendings.store');
            Route::get('mobile/expenses', [FieldMobileExecutionApiController::class, 'expensesIndex'])->name('mobile.expenses.index');
            Route::post('mobile/expenses', [FieldMobileExecutionApiController::class, 'expensesStore'])->name('mobile.expenses.store');
            Route::get('mobile/productivity', [FieldMobileExecutionApiController::class, 'productivity'])->name('mobile.productivity');
            Route::get('mobile/backpack/balances', [FieldMobileBackpackApiController::class, 'index'])->name('mobile.backpack.balances');
            Route::post('mobile/agenda/reorder', [FieldMobileAgendaApiController::class, 'reorder'])->name('mobile.agenda.reorder');
            Route::post('mobile/agenda/suggest-optimize', [FieldMobileAgendaRouteApiController::class, 'suggestOptimize'])->name('mobile.agenda.suggest-optimize');
            Route::post('mobile/agenda/apply-optimize', [FieldMobileAgendaRouteApiController::class, 'applyOptimize'])->name('mobile.agenda.apply-optimize');
            Route::get('mobile/route/day', [FieldMobileAgendaRouteApiController::class, 'dayRoute'])->name('mobile.route.day');
            Route::get('mobile/notifications', [FieldMobileNotificationApiController::class, 'index'])->name('mobile.notifications.index');
            Route::post('mobile/notifications/mark-read', [FieldMobileNotificationApiController::class, 'markRead'])->name('mobile.notifications.mark-read');
            Route::post('mobile/notifications/{userNotification}/read', [FieldMobileNotificationApiController::class, 'markOneRead'])->name('mobile.notifications.read-one');
            Route::get('me', [FieldMobileApiController::class, 'me'])->name('me');
            Route::get('visits', [FieldVisitApiController::class, 'index'])->name('visits.index');
            Route::get('visits/{fieldVisit}', [FieldVisitApiController::class, 'show'])->name('visits.show');
            Route::get('visits/{fieldVisit}/tracking-link', [FieldVisitApiController::class, 'trackingLink'])->name('visits.tracking-link');
            Route::post('visits/{fieldVisit}/en-route-share', [FieldVisitApiController::class, 'enRouteShare'])->name('visits.en-route-share');
            Route::patch('visits/{fieldVisit}/dispatch', [FieldVisitApiController::class, 'updateDispatch'])->name('visits.dispatch.update');
            Route::post('visits/{fieldVisit}/transition', [FieldVisitApiController::class, 'transition'])->name('visits.transition');
            Route::post('visits/{fieldVisit}/forms', [FieldVisitApiController::class, 'submitForm'])->name('visits.forms.store');
            Route::post('gps/batch', [FieldGpsApiController::class, 'store'])->name('gps.batch');
            Route::get('sync/pull', [FieldSyncApiController::class, 'pull'])->name('sync.pull');
            Route::post('sync/push', [FieldSyncApiController::class, 'push'])->name('sync.push');
            Route::post('sync/uploads', [FieldSyncUploadApiController::class, 'store'])->name('sync.uploads');
            Route::get('mobile/routing/usage', FieldRoutingUsageApiController::class)->name('mobile.routing.usage');
            Route::get('mobile/reimbursements', [FieldMobileReimbursementApiController::class, 'index'])->name('mobile.reimbursements.index');
            Route::get('visits/{fieldVisit}/order-lines', [FieldMobileOrderLineApiController::class, 'index'])->name('visits.order-lines.index');
            Route::post('visits/{fieldVisit}/order-lines', [FieldMobileOrderLineApiController::class, 'store'])->name('visits.order-lines.store');
            Route::delete('visits/{fieldVisit}/order-lines/{orderLine}', [FieldMobileOrderLineApiController::class, 'destroy'])->name('visits.order-lines.destroy');
            Route::get('visits/{fieldVisit}/equipments', [FieldMobileEquipmentApiController::class, 'indexForVisit'])->name('visits.equipments.index');
            Route::post('mobile/storage/consume', [FieldMobileStorageApiController::class, 'consume'])->name('mobile.storage.consume');
            Route::get('mobile/storage/movements', [FieldMobileStorageApiController::class, 'movements'])->name('mobile.storage.movements');
            Route::get('mobile/quotations', [FieldMobileQuotationApiController::class, 'index'])->name('mobile.quotations.index');
            Route::post('mobile/quotations', [FieldMobileQuotationApiController::class, 'store'])->name('mobile.quotations.store');
            Route::post('mobile/quotations/{quotation}/send', [FieldMobileQuotationApiController::class, 'send'])
                ->name('mobile.quotations.send');
            Route::get('mobile/pause-reasons', [FieldMobilePauseReasonApiController::class, 'index'])->name('mobile.pause-reasons.index');
            Route::patch('mobile/me/base-point', [FieldMobileBasePointApiController::class, 'update'])->name('mobile.me.base-point');
            Route::get('mobile/manager/summary', [FieldMobileManagerSummaryApiController::class, 'index'])->name('mobile.manager.summary');
            Route::get('mobile/equipments/lookup', [FieldMobileEquipmentApiController::class, 'lookup'])->name('mobile.equipments.lookup');
            Route::post('mobile/equipments/install', [FieldMobileEquipmentApiController::class, 'install'])->name('mobile.equipments.install');
            Route::get('mobile/vehicles', [FieldMobileVehicleApiController::class, 'index'])->name('mobile.vehicles.index');
            Route::post('mobile/customers', [FieldMobileCustomerApiController::class, 'store'])->name('mobile.customers.store');
            Route::get('mobile/tickets', [FieldMobileTicketApiController::class, 'index'])->name('mobile.tickets.index');
            Route::get('mobile/pending-tasks', [FieldMobilePendingTasksApiController::class, 'index'])->name('mobile.pending-tasks.index');
            Route::get('mobile/storage-requests', [FieldMobileStorageRequestApiController::class, 'index'])->name('mobile.storage-requests.index');
            Route::post('mobile/storage-requests', [FieldMobileStorageRequestApiController::class, 'store'])->name('mobile.storage-requests.store');
            Route::post('mobile/storage-requests/{fieldStorageRequest}/deliver', [FieldMobileStorageRequestApiController::class, 'deliver'])->name('mobile.storage-requests.deliver');
            Route::post('visits/{fieldVisit}/part-units', [FieldMobilePartUnitApiController::class, 'store'])->name('visits.part-units.store');
            Route::get('visits/{fieldVisit}/signatures', [FieldVisitSignatureApiController::class, 'index'])->name('visits.signatures.index');
            Route::post('visits/{fieldVisit}/signatures', [FieldVisitSignatureApiController::class, 'store'])->name('visits.signatures.store');
            Route::post('visits/{fieldVisit}/sign', [FieldVisitApiController::class, 'sign'])->name('visits.sign');
            Route::get('visits/{fieldVisit}/expenses', [FieldVisitApiController::class, 'expensesIndex'])->name('visits.expenses.index');
            Route::get('visits/{fieldVisit}/attachments', [FieldVisitApiController::class, 'attachmentsIndex'])->name('visits.attachments.index');
            Route::post('visits/{fieldVisit}/attachments', [FieldVisitApiController::class, 'attachmentsStore'])->name('visits.attachments.store');
            Route::get('visits/{fieldVisit}/comments', [FieldVisitApiController::class, 'commentsIndex'])->name('visits.comments.index');
            Route::post('visits/{fieldVisit}/comments', [FieldVisitApiController::class, 'commentsStore'])->name('visits.comments.store');
            Route::post('devices/register', [FieldDeviceApiController::class, 'register'])->name('devices.register');
        });

        Route::get('cockpit/metrics', [CockpitApiController::class, 'metrics'])->name('cockpit.metrics');
        Route::get('cockpit/drilldown/{scope}', [CockpitApiController::class, 'drilldown'])->name('cockpit.drilldown');

        Route::apiResource('pdv/sessions', PdvSessionApiController::class)->only(['index', 'show'])->parameters(['sessions' => 'pdvSession']);

        Route::get('construtor/connections/{connection}/proxy', ConstrutorConnectionProxyController::class)
            ->name('construtor.connections.proxy');

        Route::prefix('ext')->name('ext.')->group(function () {
            Route::get('{table}', [ExtTableApiController::class, 'index'])->name('index');
            Route::post('{table}', [ExtTableApiController::class, 'store'])->name('store');
            Route::get('{table}/{id}', [ExtTableApiController::class, 'show'])->name('show');
            Route::match(['put', 'patch'], '{table}/{id}', [ExtTableApiController::class, 'update'])->name('update');
            Route::delete('{table}/{id}', [ExtTableApiController::class, 'destroy'])->name('destroy');
        });
    });
});
