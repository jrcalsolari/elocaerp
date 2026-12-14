<?php

use App\Http\Controllers\Ai\AiAgentActivationController;
use App\Http\Controllers\Ai\AiChatController;
use App\Http\Controllers\Ai\AiInteractiveToolController;
use App\Http\Controllers\Ai\CockpitVoiceController;
use App\Http\Controllers\Ai\FiscalRejectionAiController;
use App\Http\Controllers\Api\BrazilianLookupController;
use App\Http\Controllers\Api\LookupController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Automation\AutomationAgentController;
use App\Http\Controllers\Automation\AutomationConnectionController;
use App\Http\Controllers\Automation\AutomationFilterShortcutController;
use App\Http\Controllers\Automation\AutomationFlowController;
use App\Http\Controllers\BranchCertificateController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CockpitController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\Commercial\AvailabilityController;
use App\Http\Controllers\Commercial\CommercialDocumentController;
use App\Http\Controllers\Commercial\CommercialDocumentPrintController;
use App\Http\Controllers\Commercial\PriceTableController;
use App\Http\Controllers\Construtor\ConstrutorConnectionController;
use App\Http\Controllers\Construtor\ConstrutorPageController;
use App\Http\Controllers\Construtor\ConstrutorStudioController;
use App\Http\Controllers\EquipmentCatalogController;
use App\Http\Controllers\Field\FieldAbsenceController;
use App\Http\Controllers\Field\FieldActivityTypeController;
use App\Http\Controllers\Field\FieldAssetLookupController;
use App\Http\Controllers\Field\FieldControlPanelController;
use App\Http\Controllers\Field\FieldCustomerAreaController;
use App\Http\Controllers\Field\FieldDispatchController;
use App\Http\Controllers\Field\FieldExpenseController;
use App\Http\Controllers\Field\FieldFormTemplateController;
use App\Http\Controllers\Field\FieldMobileCellphoneSettingsController;
use App\Http\Controllers\Field\FieldModuleSettingsController;
use App\Http\Controllers\Field\FieldPartnerLocationController;
use App\Http\Controllers\Field\FieldPendingController;
use App\Http\Controllers\Field\FieldPmocImportController;
use App\Http\Controllers\Field\FieldPublicController;
use App\Http\Controllers\Field\FieldPublicLinkAdminController;
use App\Http\Controllers\Field\FieldPublicRatingController;
use App\Http\Controllers\Field\FieldRecurrenceController;
use App\Http\Controllers\Field\FieldRouteHistoryController;
use App\Http\Controllers\Field\FieldRoutingController;
use App\Http\Controllers\Field\FieldSatisfactionSettingsController;
use App\Http\Controllers\Field\FieldSkillController;
use App\Http\Controllers\Field\FieldTeamController;
use App\Http\Controllers\Field\FieldTerritoryController;
use App\Http\Controllers\Field\FieldVisitController;
use App\Http\Controllers\Financial\BoletoController;
use App\Http\Controllers\Financial\CashFlowController;
use App\Http\Controllers\Financial\FinancialTitleBulkController;
use App\Http\Controllers\Financial\FinancialTitleController;
use App\Http\Controllers\Financial\FinancialTransferController;
use App\Http\Controllers\Financial\ReportController as FinancialReportController;
use App\Http\Controllers\Financial\SettlementController;
use App\Http\Controllers\Fiscal\BillingController;
use App\Http\Controllers\Fiscal\ContractController;
use App\Http\Controllers\Fiscal\ContractTemplateController;
use App\Http\Controllers\Fiscal\FiscalDocumentController;
use App\Http\Controllers\Fiscal\FiscalInterstateRateController;
use App\Http\Controllers\Fiscal\FiscalSimulatorController;
use App\Http\Controllers\Fiscal\NcmController;
use App\Http\Controllers\Fiscal\OperationNatureController;
use App\Http\Controllers\Fiscal\ServiceActivityController;
use App\Http\Controllers\Fiscal\TaxGroupController;
use App\Http\Controllers\Import\ImportRunController;
use App\Http\Controllers\InertiaWorkspaceController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Onboarding\CompanyOnboardingController;
use App\Http\Controllers\Operation\InspectionController;
use App\Http\Controllers\Operation\OperationalCommitmentController;
use App\Http\Controllers\Operation\PurchaseController;
use App\Http\Controllers\Operation\PurchaseQuoteController;
use App\Http\Controllers\Operation\PurchaseXmlImportController;
use App\Http\Controllers\Operation\RentalReturnController;
use App\Http\Controllers\Operation\SaleController;
use App\Http\Controllers\Operation\SaleReturnController;
use App\Http\Controllers\Operation\ServiceOrderController;
use App\Http\Controllers\Operation\ShipmentController;
use App\Http\Controllers\Operation\TicketController;
use App\Http\Controllers\Partner\CarrierPartnerController;
use App\Http\Controllers\Partner\ClientPartnerController;
use App\Http\Controllers\Partner\EmployeePartnerController;
use App\Http\Controllers\Partner\LeadPartnerController;
use App\Http\Controllers\Partner\RepresentativePartnerController;
use App\Http\Controllers\Partner\SupplierPartnerController;
use App\Http\Controllers\PartnerController;
use App\Http\Controllers\Platform\ActivationController;
use App\Http\Controllers\Platform\AiUsageController;
use App\Http\Controllers\Platform\BankReconciliationController;
use App\Http\Controllers\Platform\FieldLicenseBillingController;
use App\Http\Controllers\Platform\InboundWebhookController;
use App\Http\Controllers\Platform\PdvController;
use App\Http\Controllers\Platform\ReportHubController;
use App\Http\Controllers\Platform\TenantController;
use App\Http\Controllers\Platform\WebhookController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductLabelPrintController;
use App\Http\Controllers\Profile\ApiTokenController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RelationModalController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\Settings\AddressTypeController;
use App\Http\Controllers\Settings\ChartOfAccountController;
use App\Http\Controllers\Settings\CompanyFaviconController;
use App\Http\Controllers\Settings\CompanyLogoController;
use App\Http\Controllers\Settings\CompanyModulesController;
use App\Http\Controllers\Settings\ContactTypeController;
use App\Http\Controllers\Settings\CostCenterController;
use App\Http\Controllers\Settings\CustomFieldDefinitionController;
use App\Http\Controllers\Settings\DocumentSequenceController;
use App\Http\Controllers\Settings\FinancialAccountController;
use App\Http\Controllers\Settings\FiscalNumberSequenceController;
use App\Http\Controllers\Settings\FormFieldDefaultController;
use App\Http\Controllers\Settings\FormRequiredFieldController;
use App\Http\Controllers\Settings\GeneralSettingsController;
use App\Http\Controllers\Settings\PartnerClassificationController;
use App\Http\Controllers\Settings\PartnerOriginController;
use App\Http\Controllers\Settings\PaymentMethodController;
use App\Http\Controllers\Settings\PdvRegisterController;
use App\Http\Controllers\Settings\PdvScaleController;
use App\Http\Controllers\Settings\PdvSettingsController;
use App\Http\Controllers\Settings\PrintLayoutController;
use App\Http\Controllers\Settings\ProductCategoryController;
use App\Http\Controllers\Settings\ProductLabelController;
use App\Http\Controllers\Settings\ProductLabelPrintConfigController;
use App\Http\Controllers\Settings\ProductUnitController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SalesChannelController;
use App\Http\Controllers\Settings\SlaPolicyController;
use App\Http\Controllers\Settings\StatusDefinitionController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\WarehouseController;
use App\Http\Controllers\Site\SiteController;
use App\Http\Controllers\Status\StatusTransitionController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TemporaryUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/privacidade', [SiteController::class, 'privacy'])->name('site.privacy');
Route::post('/contato', [SiteController::class, 'contact'])
    ->middleware('throttle:5,1')
    ->name('site.contact');

Route::middleware(['tenant.initialized'])->group(function () {
    Route::get('/public/field/{token}', [FieldPublicController::class, 'show'])->name('field.public.show');
    Route::get('/public/field/{token}/status', [FieldPublicController::class, 'trackingStatus'])->name('field.public.tracking-status');
    Route::post('/public/field/{token}', [FieldPublicController::class, 'submitServiceRequest'])->name('field.public.submit');
    Route::get('/public/field/customer/login', [FieldCustomerAreaController::class, 'loginForm'])->name('field.public.customer.login');
    Route::post('/public/field/customer/login', [FieldCustomerAreaController::class, 'login'])->name('field.public.customer.authenticate');
    Route::get('/public/field/customer', [FieldCustomerAreaController::class, 'dashboard'])->name('field.public.customer.dashboard');
    Route::get('/public/field/rating/{token}', [FieldPublicRatingController::class, 'show'])->name('field.public.rating.show');
    Route::post('/public/field/rating/{token}', [FieldPublicRatingController::class, 'store'])->name('field.public.rating.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware('master')->prefix('platform')->name('platform.')->group(function () {
        Route::get('/tenants/export', [TenantController::class, 'export'])->name('tenants.export');
        Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
        Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
        Route::put('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
        Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');
        Route::get('/ai-usage', [AiUsageController::class, 'index'])->name('ai-usage.index');
        Route::post('/ai-usage/detail', [AiUsageController::class, 'detail'])->name('ai-usage.detail');
        Route::post('/ai-usage/pricings', [AiUsageController::class, 'storePricing'])->name('ai-usage.pricings.store');
        Route::get('/field-billing', [FieldLicenseBillingController::class, 'index'])->name('field-billing.index');
        Route::post('/field-billing/{fieldLicenseBillingEntry}/issue-financial-title', [FieldLicenseBillingController::class, 'issueFinancialTitle'])
            ->name('field-billing.issue-financial-title');
        Route::post('/field-billing/{fieldLicenseBillingEntry}/issue-nfse', [FieldLicenseBillingController::class, 'issueNfse'])
            ->name('field-billing.issue-nfse');
        Route::post('/field-billing/{fieldLicenseBillingEntry}/process-full', [FieldLicenseBillingController::class, 'processFull'])
            ->name('field-billing.process-full');
        Route::post('/field-billing/{fieldLicenseBillingEntry}/emit-nfse', [FieldLicenseBillingController::class, 'emitNfse'])
            ->name('field-billing.emit-nfse');
    });

    Route::middleware(['tenant.initialized', 'tenant.member', 'location.access', 'route.permission', 'company.module'])->group(function () {
        Route::post('/inertia/workspace', InertiaWorkspaceController::class)->name('inertia.workspace');
        Route::post('/storage/temporary-uploads', [TemporaryUploadController::class, 'store'])->name('storage.temporary-uploads.store');

        Route::prefix('imports')->name('imports.')->group(function () {
            Route::get('/{entity}/template', [ImportRunController::class, 'template'])->name('template');
            Route::post('/{entity}', [ImportRunController::class, 'store'])->name('store');
            Route::post('/runs/{importRun}/refresh', [ImportRunController::class, 'refresh'])->name('refresh');
            Route::put('/runs/{importRun}', [ImportRunController::class, 'update'])->name('update');
            Route::post('/runs/{importRun}/commit', [ImportRunController::class, 'commit'])->name('commit');
            Route::get('/runs/{importRun}/errors', [ImportRunController::class, 'errors'])->name('errors');
            Route::delete('/runs/{importRun}', [ImportRunController::class, 'destroy'])->name('destroy');
        });

        Route::redirect('/pdv', '/platform/pdv');

        Route::prefix('api/lookup')->name('api.lookup.')->group(function () {
            Route::get('/cep/{cep}', [BrazilianLookupController::class, 'cep'])->name('cep');
            Route::get('/cnpj/{cnpj}', [BrazilianLookupController::class, 'cnpj'])->name('cnpj');
            Route::get('/ncm/{code}', [BrazilianLookupController::class, 'ncm'])->name('ncm');
            Route::get('/partners/by-document/{document}', [LookupController::class, 'partnerByDocument'])->name('partners.by-document');
            Route::get('/partners/{partner}/addresses', [LookupController::class, 'partnerAddresses'])->name('partners.addresses');
            Route::get('/partners/{partner}/active-rentals', [LookupController::class, 'partnerActiveRentals'])->name('partners.active-rentals');
            Route::get('/commercial-documents/{commercialDocument}/involved-equipment', [LookupController::class, 'rentalInvolvedEquipment'])->name('commercial-documents.involved-equipment');
            Route::get('/products/{product}/assets', [LookupController::class, 'productAssets'])->name('products.assets');
            Route::post('/products/resolve-skus', [LookupController::class, 'resolveProductsBySku'])->name('products.resolve-skus');
            Route::get('/{entity}', [LookupController::class, 'search'])->name('search');
        });

        Route::get('/relation-modal/{entity}', [RelationModalController::class, 'show'])->name('relation-modal.show');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/feed', [NotificationController::class, 'feed'])->name('notifications.feed');
        Route::post('/notifications/mark-read', [NotificationController::class, 'markRead'])->name('notifications.mark-read');
        Route::post('/notifications/{userNotification}/read', [NotificationController::class, 'markOneRead'])->name('notifications.read');
        Route::post('/notifications/{userNotification}/unread', [NotificationController::class, 'markOneUnread'])->name('notifications.mark-unread');

        Route::get('/cockpit', [CockpitController::class, 'index'])->name('cockpit.index');
        Route::get('/cockpit/tabs/{tab}', [CockpitController::class, 'showTab'])->name('cockpit.tabs.show');
        Route::get('/cockpit/drilldown/{scope}', [CockpitController::class, 'drilldown'])->name('cockpit.drilldown');

        Route::prefix('onboarding')->name('onboarding.')->group(function () {
            Route::post('/branch', [CompanyOnboardingController::class, 'storeBranch'])->name('branch.store');
            Route::post('/modules', [CompanyOnboardingController::class, 'syncModules'])->name('modules.sync');
            Route::post('/warehouse', [CompanyOnboardingController::class, 'storeWarehouse'])->name('warehouse.store');
            Route::post('/fiscal', [CompanyOnboardingController::class, 'storeFiscal'])->name('fiscal.store');
            Route::post('/fiscal/skip', [CompanyOnboardingController::class, 'skipFiscal'])->name('fiscal.skip');
            Route::post('/defer', [CompanyOnboardingController::class, 'defer'])->name('defer');
            Route::post('/promo/explore', [CompanyOnboardingController::class, 'explorePromo'])->name('promo.explore');
            Route::post('/promo/complete', [CompanyOnboardingController::class, 'completePromoTour'])->name('promo.complete');
            Route::post('/promo/skip', [CompanyOnboardingController::class, 'skipPromo'])->name('promo.skip');
            Route::post('/complete', [CompanyOnboardingController::class, 'complete'])->name('complete');
        });

        Route::prefix('automation')->name('automation.')->group(function () {
            Route::get('/agents', [AutomationAgentController::class, 'index'])->name('agents.index');
            Route::post('/agents', [AutomationAgentController::class, 'store'])->name('agents.store');
            Route::put('/agents/{agent}', [AutomationAgentController::class, 'update'])->name('agents.update');
            Route::put('/agents/{agent}/flow', [AutomationAgentController::class, 'updateFlow'])->name('agents.flow.update');
            Route::post('/agents/{agent}/flow/reset', [AutomationAgentController::class, 'resetFlow'])->name('agents.flow.reset');
            Route::post('/flows', [AutomationFlowController::class, 'store'])->name('flows.store');
            Route::put('/flows/{flow}', [AutomationFlowController::class, 'update'])->name('flows.update');
            Route::post('/flows/{flow}/run', [AutomationFlowController::class, 'run'])->name('flows.run');
            Route::post('/flows/{flow}/reset', [AutomationFlowController::class, 'reset'])->name('flows.reset');
            Route::delete('/flows/{flow}', [AutomationFlowController::class, 'destroy'])->name('flows.destroy');
            Route::delete('/agents/{agent}', [AutomationAgentController::class, 'destroy'])->name('agents.destroy');
            Route::get('/agents/{agent}/diary', [AutomationAgentController::class, 'diary'])->name('agents.diary');

            Route::post('/connections', [AutomationConnectionController::class, 'store'])->name('connections.store');
            Route::post('/connections/{connection}/toggle', [AutomationConnectionController::class, 'toggle'])->name('connections.toggle');

            Route::post('/filter-shortcuts', [AutomationFilterShortcutController::class, 'store'])->name('filter-shortcuts.store');
            Route::put('/filter-shortcuts/{shortcut}', [AutomationFilterShortcutController::class, 'update'])->name('filter-shortcuts.update');
            Route::delete('/filter-shortcuts/{shortcut}', [AutomationFilterShortcutController::class, 'destroy'])->name('filter-shortcuts.destroy');
        });

        Route::get('/partners/export', [PartnerController::class, 'export'])->name('partners.export');

        $partnerRoleControllers = [
            'leads' => LeadPartnerController::class,
            'clients' => ClientPartnerController::class,
            'suppliers' => SupplierPartnerController::class,
            'carriers' => CarrierPartnerController::class,
            'employees' => EmployeePartnerController::class,
            'representatives' => RepresentativePartnerController::class,
        ];

        foreach ($partnerRoleControllers as $segment => $controller) {
            Route::prefix("partners/{$segment}")
                ->name("partners.{$segment}.")
                ->controller($controller)
                ->group(function () {
                    Route::get('/export', 'export')->name('export');
                    Route::get('/', 'index')->name('index');
                    Route::post('/workspace', 'index')->name('workspace');
                    Route::post('/', 'store')->name('store');
                    Route::post('/bulk-destroy', 'bulkDestroy')->name('bulk-destroy');
                    Route::put('/{partner}', 'update')->name('update');
                    Route::delete('/{partner}', 'destroy')->name('destroy');
                });
        }

        Route::post('/partners/leads/{partner}/convert-to-client', [LeadPartnerController::class, 'convertToClient'])
            ->name('partners.leads.convert-to-client');

        Route::post('/partners/workspace', [PartnerController::class, 'index'])->name('partners.workspace');
        Route::resource('partners', PartnerController::class);
        Route::post('/partners/bulk-destroy', [PartnerController::class, 'bulkDestroy'])->name('partners.bulk-destroy');
        Route::get('/partners/{partner}/duplicates', [PartnerController::class, 'duplicates'])->name('partners.duplicates');
        Route::post('/partners/{partner}/merge/{duplicate}', [PartnerController::class, 'merge'])->name('partners.merge');
        Route::post('/partners/{partner}/comments', [CommentController::class, 'storePartner'])->name('partners.comments.store');
        Route::post('/partners/{partner}/attachments', [AttachmentController::class, 'storePartner'])->name('partners.attachments.store');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

        Route::get('/equipments', [EquipmentCatalogController::class, 'index'])->name('products.equipments.index');
        Route::post('/equipments', [EquipmentCatalogController::class, 'store'])->name('products.equipments.store');
        Route::post('/equipments/bulk-destroy', [EquipmentCatalogController::class, 'bulkDestroy'])->name('products.equipments.bulk-destroy');
        Route::put('/equipments/{asset}', [EquipmentCatalogController::class, 'update'])->name('products.equipments.update');
        Route::delete('/equipments/{asset}', [EquipmentCatalogController::class, 'destroy'])->name('products.equipments.destroy');

        Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::post('/products/bulk-destroy', [ProductController::class, 'bulkDestroy'])->name('products.bulk-destroy');
        Route::redirect('/labels', '/settings/product-labels');
        Route::redirect('/etiquetas', '/settings/product-labels');
        Route::get('/products/labels/print', [ProductLabelPrintController::class, 'printFromQuery'])->name('products.labels.print');
        Route::post('/products/labels/print', [ProductLabelPrintController::class, 'print'])->name('products.labels.print.post');
        Route::post('/products/{product}/attachments', [AttachmentController::class, 'storeProduct'])->name('products.attachments.store');

        Route::get('/services/export', [ServiceController::class, 'export'])->name('services.export');
        Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
        Route::get('/services/create', [ServiceController::class, 'create'])->name('services.create');
        Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
        Route::get('/services/{product}/edit', [ServiceController::class, 'edit'])->name('services.edit');
        Route::put('/services/{product}', [ServiceController::class, 'update'])->name('services.update');
        Route::delete('/services/{product}', [ServiceController::class, 'destroy'])->name('services.destroy');
        Route::post('/services/bulk-destroy', [ServiceController::class, 'bulkDestroy'])->name('services.bulk-destroy');
        Route::patch('/attachments/{attachment}', [AttachmentController::class, 'update'])->name('attachments.update');
        Route::get('/attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
        Route::delete('/attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

        Route::get('/products/{product}/assets', [AssetController::class, 'index'])->name('products.assets.index');
        Route::post('/products/{product}/assets', [AssetController::class, 'store'])->name('products.assets.store');
        Route::post('/products/{product}/assets/bulk-destroy', [AssetController::class, 'bulkDestroy'])->name('products.assets.bulk-destroy');
        Route::put('/products/{product}/assets/{asset}', [AssetController::class, 'update'])->name('products.assets.update');
        Route::delete('/products/{product}/assets/{asset}', [AssetController::class, 'destroy'])->name('products.assets.destroy');
        Route::post('/products/{product}/assets/{asset}/transition', [AssetController::class, 'transition'])->name('products.assets.transition');
        Route::post('/products/{product}/assets/{asset}/reverse-sale', [AssetController::class, 'reverseSale'])->name('products.assets.reverse-sale');
        Route::post('/products/{product}/assets/{asset}/transfer', [AssetController::class, 'transfer'])->name('products.assets.transfer');
        Route::post('/products/{product}/assets/{asset}/meters', [AssetController::class, 'storeMeter'])->name('products.assets.meters.store');
        Route::get('/products/{product}/assets/{asset}', [AssetController::class, 'show'])->name('products.assets.show');

        Route::get('/branches/export', [BranchController::class, 'export'])->name('branches.export');
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::post('/branches/bulk-destroy', [BranchController::class, 'bulkDestroy'])->name('branches.bulk-destroy');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');
        Route::post('/branches/{branch}/certificate', [BranchCertificateController::class, 'store'])->name('branches.certificate.store');
        Route::delete('/branches/{branch}/certificate', [BranchCertificateController::class, 'destroy'])->name('branches.certificate.destroy');

        Route::prefix('fiscal')->name('fiscal.')->group(function () {
            Route::get('/tax-groups/export', [TaxGroupController::class, 'export'])->name('tax-groups.export');
            Route::get('/tax-groups', [TaxGroupController::class, 'index'])->name('tax-groups.index');
            Route::post('/tax-groups', [TaxGroupController::class, 'store'])->name('tax-groups.store');
            Route::post('/tax-groups/bulk-destroy', [TaxGroupController::class, 'bulkDestroy'])->name('tax-groups.bulk-destroy');
            Route::get('/tax-groups/{taxGroup}/edit', [TaxGroupController::class, 'edit'])->name('tax-groups.edit');
            Route::put('/tax-groups/{taxGroup}', [TaxGroupController::class, 'update'])->name('tax-groups.update');
            Route::delete('/tax-groups/{taxGroup}', [TaxGroupController::class, 'destroy'])->name('tax-groups.destroy');
            Route::put('/tax-groups/{taxGroup}/rules', [TaxGroupController::class, 'updateRules'])->name('tax-groups.update-rules');

            Route::get('/simulator', [FiscalSimulatorController::class, 'index'])->name('simulator.index');
            Route::post('/simulator/run', [FiscalSimulatorController::class, 'simulate'])->name('simulator.run');

            Route::get('/operation-natures/export', [OperationNatureController::class, 'export'])->name('operation-natures.export');
            Route::get('/operation-natures', [OperationNatureController::class, 'index'])->name('operation-natures.index');
            Route::post('/operation-natures', [OperationNatureController::class, 'store'])->name('operation-natures.store');
            Route::post('/operation-natures/bulk-destroy', [OperationNatureController::class, 'bulkDestroy'])->name('operation-natures.bulk-destroy');
            Route::put('/operation-natures/{operationNature}', [OperationNatureController::class, 'update'])->name('operation-natures.update');
            Route::delete('/operation-natures/{operationNature}', [OperationNatureController::class, 'destroy'])->name('operation-natures.destroy');

            Route::get('/ncms/export', [NcmController::class, 'export'])->name('ncms.export');
            Route::get('/ncms', [NcmController::class, 'index'])->name('ncms.index');
            Route::post('/ncms', [NcmController::class, 'store'])->name('ncms.store');
            Route::post('/ncms/sync', [NcmController::class, 'sync'])->name('ncms.sync');
            Route::post('/ncms/bulk-destroy', [NcmController::class, 'bulkDestroy'])->name('ncms.bulk-destroy');
            Route::put('/ncms/{ncm}', [NcmController::class, 'update'])->name('ncms.update');
            Route::delete('/ncms/{ncm}', [NcmController::class, 'destroy'])->name('ncms.destroy');

            Route::get('/service-activities/export', [ServiceActivityController::class, 'export'])->name('service-activities.export');
            Route::get('/service-activities', [ServiceActivityController::class, 'index'])->name('service-activities.index');
            Route::post('/service-activities', [ServiceActivityController::class, 'store'])->name('service-activities.store');
            Route::post('/service-activities/bulk-destroy', [ServiceActivityController::class, 'bulkDestroy'])->name('service-activities.bulk-destroy');
            Route::put('/service-activities/{serviceActivity}', [ServiceActivityController::class, 'update'])->name('service-activities.update');
            Route::delete('/service-activities/{serviceActivity}', [ServiceActivityController::class, 'destroy'])->name('service-activities.destroy');

            Route::get('/interstate-rates/export', [FiscalInterstateRateController::class, 'export'])->name('interstate-rates.export');
            Route::get('/interstate-rates', [FiscalInterstateRateController::class, 'index'])->name('interstate-rates.index');
            Route::post('/interstate-rates', [FiscalInterstateRateController::class, 'store'])->name('interstate-rates.store');
            Route::post('/interstate-rates/sync', [FiscalInterstateRateController::class, 'sync'])->name('interstate-rates.sync');
            Route::post('/interstate-rates/bulk-destroy', [FiscalInterstateRateController::class, 'bulkDestroy'])->name('interstate-rates.bulk-destroy');
            Route::put('/interstate-rates/{fiscalInterstateRate}', [FiscalInterstateRateController::class, 'update'])->name('interstate-rates.update');
            Route::delete('/interstate-rates/{fiscalInterstateRate}', [FiscalInterstateRateController::class, 'destroy'])->name('interstate-rates.destroy');

            Route::get('/documents/export', [FiscalDocumentController::class, 'export'])->name('documents.export');
            Route::get('/documents', [FiscalDocumentController::class, 'index'])->name('documents.index');
            Route::get('/documents/create', [FiscalDocumentController::class, 'create'])->name('documents.create');
            Route::get('/documents/{fiscalDocument}/print', [FiscalDocumentController::class, 'print'])->name('documents.print');
            Route::get('/documents/{fiscalDocument}/danfe', [FiscalDocumentController::class, 'danfe'])->name('documents.danfe');
            Route::get('/documents/{fiscalDocument}/xml', [FiscalDocumentController::class, 'xml'])->name('documents.xml');
            Route::post('/documents', [FiscalDocumentController::class, 'store'])->name('documents.store');
            Route::post('/documents/{fiscalDocument}/emit', [FiscalDocumentController::class, 'emit'])->name('documents.emit');
            Route::post('/documents/{fiscalDocument}/consult', [FiscalDocumentController::class, 'consult'])->name('documents.consult');
            Route::post('/documents/{fiscalDocument}/correction', [FiscalDocumentController::class, 'correction'])->name('documents.correction');
            Route::post('/documents/{fiscalDocument}/events/{event}/retry-correction', [FiscalDocumentController::class, 'retryCorrection'])->name('documents.events.retry-correction');
            Route::get('/documents/{fiscalDocument}/events/{event}/print', [FiscalDocumentController::class, 'printEvent'])->name('documents.events.print');
            Route::post('/documents/{fiscalDocument}/cancel', [FiscalDocumentController::class, 'cancel'])->name('documents.cancel');
            Route::post('/documents/{fiscalDocument}/inutilize', [FiscalDocumentController::class, 'inutilize'])->name('documents.inutilize');
            Route::post('/documents/import-xml', [FiscalDocumentController::class, 'importXml'])->name('documents.import-xml');
            Route::get('/reports/withholdings', [FiscalDocumentController::class, 'withholdingReport'])->name('reports.withholdings');

            Route::get('/contracts/export', [ContractController::class, 'export'])->name('contracts.export');
            Route::get('/contracts', [ContractController::class, 'index'])->name('contracts.index');
            Route::get('/contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
            Route::get('/contracts/{contract}/print', [ContractController::class, 'print'])->name('contracts.print');

            Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
            Route::get('/billing/export', [BillingController::class, 'export'])->name('billing.export');
            Route::get('/billing/calendar', [BillingController::class, 'calendar'])->name('billing.calendar');
            Route::post('/billing/bulk-generate', [BillingController::class, 'bulkGenerate'])->name('billing.bulk-generate');
            Route::post('/billing/process-recurring', [BillingController::class, 'processRecurring'])->name('billing.process-recurring');
            Route::post('/billing/{billingCycle}/generate', [BillingController::class, 'generate'])->name('billing.generate');
            Route::post('/billing/{billingCycle}/reverse', [BillingController::class, 'reverse'])->name('billing.reverse');
            Route::post('/billing/{billingCycle}/emit-nfse', [BillingController::class, 'emitNfse'])->name('billing.emit-nfse');

            Route::get('/contract-templates/export', [ContractTemplateController::class, 'export'])->name('contract-templates.export');
            Route::get('/contract-templates', [ContractTemplateController::class, 'index'])->name('contract-templates.index');
            Route::post('/contract-templates', [ContractTemplateController::class, 'store'])->name('contract-templates.store');
            Route::post('/contract-templates/bulk-destroy', [ContractTemplateController::class, 'bulkDestroy'])->name('contract-templates.bulk-destroy');
            Route::put('/contract-templates/{contractTemplate}', [ContractTemplateController::class, 'update'])->name('contract-templates.update');
            Route::delete('/contract-templates/{contractTemplate}', [ContractTemplateController::class, 'destroy'])->name('contract-templates.destroy');
        });

        // Motor de situações: mudança de situação de qualquer módulo (autoriza pela permissão de alterar o registro).
        Route::post('/status-transitions', [StatusTransitionController::class, 'store'])->name('status-transitions.store');

        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/sla-policies/export', [SlaPolicyController::class, 'export'])->name('sla-policies.export');
            Route::get('/sla-policies', [SlaPolicyController::class, 'index'])->name('sla-policies.index');
            Route::post('/sla-policies', [SlaPolicyController::class, 'store'])->name('sla-policies.store');
            Route::post('/sla-policies/bulk-destroy', [SlaPolicyController::class, 'bulkDestroy'])->name('sla-policies.bulk-destroy');
            Route::put('/sla-policies/{slaPolicy}', [SlaPolicyController::class, 'update'])->name('sla-policies.update');
            Route::delete('/sla-policies/{slaPolicy}', [SlaPolicyController::class, 'destroy'])->name('sla-policies.destroy');

            Route::get('/statuses/export', [StatusDefinitionController::class, 'export'])->name('statuses.export');
            Route::get('/statuses', [StatusDefinitionController::class, 'index'])->name('statuses.index');
            Route::post('/statuses', [StatusDefinitionController::class, 'store'])->name('statuses.store');
            Route::post('/statuses/bulk-destroy', [StatusDefinitionController::class, 'bulkDestroy'])->name('statuses.bulk-destroy');
            Route::put('/statuses/workflow', [StatusDefinitionController::class, 'updateWorkflow'])->name('statuses.workflow.update');
            Route::post('/statuses/reorder', [StatusDefinitionController::class, 'reorder'])->name('statuses.reorder');
            Route::post('/statuses/{statusDefinition}/initial', [StatusDefinitionController::class, 'makeInitial'])->name('statuses.initial');
            Route::post('/statuses/{statusDefinition}/base-default', [StatusDefinitionController::class, 'makeBaseDefault'])->name('statuses.base-default');
            Route::put('/statuses/{statusDefinition}', [StatusDefinitionController::class, 'update'])->name('statuses.update');
            Route::delete('/statuses/{statusDefinition}', [StatusDefinitionController::class, 'destroy'])->name('statuses.destroy');

            Route::get('/custom-fields/export', [CustomFieldDefinitionController::class, 'export'])->name('custom-fields.export');
            Route::get('/custom-fields', [CustomFieldDefinitionController::class, 'index'])->name('custom-fields.index');
            Route::post('/custom-fields', [CustomFieldDefinitionController::class, 'store'])->name('custom-fields.store');
            Route::post('/custom-fields/bulk-destroy', [CustomFieldDefinitionController::class, 'bulkDestroy'])->name('custom-fields.bulk-destroy');
            Route::put('/custom-fields/{customFieldDefinition}', [CustomFieldDefinitionController::class, 'update'])->name('custom-fields.update');
            Route::delete('/custom-fields/{customFieldDefinition}', [CustomFieldDefinitionController::class, 'destroy'])->name('custom-fields.destroy');

            Route::get('/form-required-fields', [FormRequiredFieldController::class, 'index'])->name('form-required-fields.index');
            Route::put('/form-required-fields', [FormRequiredFieldController::class, 'update'])->name('form-required-fields.update');
            Route::get('/form-field-defaults', [FormFieldDefaultController::class, 'index'])->name('form-field-defaults.index');
            Route::put('/form-field-defaults', [FormFieldDefaultController::class, 'update'])->name('form-field-defaults.update');

            Route::get('/warehouses/export', [WarehouseController::class, 'export'])->name('warehouses.export');
            Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
            Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
            Route::post('/warehouses/bulk-destroy', [WarehouseController::class, 'bulkDestroy'])->name('warehouses.bulk-destroy');
            Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
            Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');

            Route::get('/chart-of-accounts/export', [ChartOfAccountController::class, 'export'])->name('chart-of-accounts.export');
            Route::get('/chart-of-accounts', [ChartOfAccountController::class, 'index'])->name('chart-of-accounts.index');
            Route::post('/chart-of-accounts', [ChartOfAccountController::class, 'store'])->name('chart-of-accounts.store');
            Route::post('/chart-of-accounts/bulk-destroy', [ChartOfAccountController::class, 'bulkDestroy'])->name('chart-of-accounts.bulk-destroy');
            Route::put('/chart-of-accounts/{chartOfAccount}', [ChartOfAccountController::class, 'update'])->name('chart-of-accounts.update');
            Route::delete('/chart-of-accounts/{chartOfAccount}', [ChartOfAccountController::class, 'destroy'])->name('chart-of-accounts.destroy');

            Route::get('/payment-methods/export', [PaymentMethodController::class, 'export'])->name('payment-methods.export');
            Route::get('/payment-methods', [PaymentMethodController::class, 'index'])->name('payment-methods.index');
            Route::post('/payment-methods', [PaymentMethodController::class, 'store'])->name('payment-methods.store');
            Route::post('/payment-methods/bulk-destroy', [PaymentMethodController::class, 'bulkDestroy'])->name('payment-methods.bulk-destroy');
            Route::put('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('payment-methods.update');
            Route::delete('/payment-methods/{paymentMethod}', [PaymentMethodController::class, 'destroy'])->name('payment-methods.destroy');

            Route::get('/pdv-registers/export', [PdvRegisterController::class, 'export'])->name('pdv-registers.export');
            Route::get('/pdv-registers', [PdvRegisterController::class, 'index'])->name('pdv-registers.index');
            Route::post('/pdv-registers', [PdvRegisterController::class, 'store'])->name('pdv-registers.store');
            Route::post('/pdv-registers/bulk-destroy', [PdvRegisterController::class, 'bulkDestroy'])->name('pdv-registers.bulk-destroy');
            Route::put('/pdv-registers/{pdvRegister}', [PdvRegisterController::class, 'update'])->name('pdv-registers.update');
            Route::delete('/pdv-registers/{pdvRegister}', [PdvRegisterController::class, 'destroy'])->name('pdv-registers.destroy');

            Route::get('/pdv-scales/export', [PdvScaleController::class, 'export'])->name('pdv-scales.export');
            Route::get('/pdv-scales', [PdvScaleController::class, 'index'])->name('pdv-scales.index');
            Route::post('/pdv-scales', [PdvScaleController::class, 'store'])->name('pdv-scales.store');
            Route::post('/pdv-scales/bulk-destroy', [PdvScaleController::class, 'bulkDestroy'])->name('pdv-scales.bulk-destroy');
            Route::put('/pdv-scales/{pdvScale}', [PdvScaleController::class, 'update'])->name('pdv-scales.update');
            Route::delete('/pdv-scales/{pdvScale}', [PdvScaleController::class, 'destroy'])->name('pdv-scales.destroy');
            Route::post('/pdv-scales/{pdvScale}/channels', [PdvScaleController::class, 'storeChannel'])->name('pdv-scales.channels.store');
            Route::delete('/pdv-scales/channels/{channel}', [PdvScaleController::class, 'destroyChannel'])->name('pdv-scales.channels.destroy');

            Route::get('/pdv-settings', [PdvSettingsController::class, 'index'])->name('pdv-settings.index');
            Route::put('/pdv-settings', [PdvSettingsController::class, 'update'])->name('pdv-settings.update');

            Route::get('/financial-accounts/export', [FinancialAccountController::class, 'export'])->name('financial-accounts.export');
            Route::get('/financial-accounts', [FinancialAccountController::class, 'index'])->name('financial-accounts.index');
            Route::post('/financial-accounts', [FinancialAccountController::class, 'store'])->name('financial-accounts.store');
            Route::post('/financial-accounts/bulk-destroy', [FinancialAccountController::class, 'bulkDestroy'])->name('financial-accounts.bulk-destroy');
            Route::put('/financial-accounts/{financialAccount}', [FinancialAccountController::class, 'update'])->name('financial-accounts.update');
            Route::delete('/financial-accounts/{financialAccount}', [FinancialAccountController::class, 'destroy'])->name('financial-accounts.destroy');

            Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

            Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::post('/users/bulk-destroy', [UserController::class, 'bulkDestroy'])->name('users.bulk-destroy');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/users/{user}/resend-password', [UserController::class, 'resendTemporaryPassword'])->name('users.resend-password');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            Route::get('/company-modules', [CompanyModulesController::class, 'index'])->name('company-modules.index');
            Route::put('/company-modules', [CompanyModulesController::class, 'update'])->name('company-modules.update');

            Route::get('/general', [GeneralSettingsController::class, 'index'])->name('general.index');
            Route::put('/general', [GeneralSettingsController::class, 'update'])->name('general.update');
            Route::post('/general/logo', [CompanyLogoController::class, 'store'])->name('general.logo.store');
            Route::delete('/general/logo', [CompanyLogoController::class, 'destroy'])->name('general.logo.destroy');
            Route::post('/general/favicon', [CompanyFaviconController::class, 'store'])->name('general.favicon.store');
            Route::delete('/general/favicon', [CompanyFaviconController::class, 'destroy'])->name('general.favicon.destroy');
            Route::put('/document-sequences', [DocumentSequenceController::class, 'sync'])->name('document-sequences.sync');
            Route::put('/fiscal-number-sequences', [FiscalNumberSequenceController::class, 'sync'])->name('fiscal-number-sequences.sync');
            Route::get('/contact-types/export', [ContactTypeController::class, 'export'])->name('contact-types.export');
            Route::get('/contact-types', [ContactTypeController::class, 'index'])->name('contact-types.index');
            Route::post('/contact-types', [ContactTypeController::class, 'store'])->name('contact-types.store');
            Route::post('/contact-types/bulk-destroy', [ContactTypeController::class, 'bulkDestroy'])->name('contact-types.bulk-destroy');
            Route::put('/contact-types/{contactType}', [ContactTypeController::class, 'update'])->name('contact-types.update');
            Route::delete('/contact-types/{contactType}', [ContactTypeController::class, 'destroy'])->name('contact-types.destroy');
            Route::get('/address-types/export', [AddressTypeController::class, 'export'])->name('address-types.export');
            Route::get('/address-types', [AddressTypeController::class, 'index'])->name('address-types.index');
            Route::post('/address-types', [AddressTypeController::class, 'store'])->name('address-types.store');
            Route::post('/address-types/bulk-destroy', [AddressTypeController::class, 'bulkDestroy'])->name('address-types.bulk-destroy');
            Route::put('/address-types/{addressType}', [AddressTypeController::class, 'update'])->name('address-types.update');
            Route::delete('/address-types/{addressType}', [AddressTypeController::class, 'destroy'])->name('address-types.destroy');
            Route::get('/partner-origins/export', [PartnerOriginController::class, 'export'])->name('partner-origins.export');
            Route::get('/partner-origins', [PartnerOriginController::class, 'index'])->name('partner-origins.index');
            Route::post('/partner-origins', [PartnerOriginController::class, 'store'])->name('partner-origins.store');
            Route::post('/partner-origins/bulk-destroy', [PartnerOriginController::class, 'bulkDestroy'])->name('partner-origins.bulk-destroy');
            Route::put('/partner-origins/{partnerOrigin}', [PartnerOriginController::class, 'update'])->name('partner-origins.update');
            Route::delete('/partner-origins/{partnerOrigin}', [PartnerOriginController::class, 'destroy'])->name('partner-origins.destroy');
            Route::get('/sales-channels/export', [SalesChannelController::class, 'export'])->name('sales-channels.export');
            Route::get('/sales-channels', [SalesChannelController::class, 'index'])->name('sales-channels.index');
            Route::post('/sales-channels', [SalesChannelController::class, 'store'])->name('sales-channels.store');
            Route::post('/sales-channels/bulk-destroy', [SalesChannelController::class, 'bulkDestroy'])->name('sales-channels.bulk-destroy');
            Route::put('/sales-channels/{salesChannel}', [SalesChannelController::class, 'update'])->name('sales-channels.update');
            Route::delete('/sales-channels/{salesChannel}', [SalesChannelController::class, 'destroy'])->name('sales-channels.destroy');
            Route::get('/partner-classifications/export', [PartnerClassificationController::class, 'export'])->name('partner-classifications.export');
            Route::get('/partner-classifications', [PartnerClassificationController::class, 'index'])->name('partner-classifications.index');
            Route::post('/partner-classifications', [PartnerClassificationController::class, 'store'])->name('partner-classifications.store');
            Route::post('/partner-classifications/bulk-destroy', [PartnerClassificationController::class, 'bulkDestroy'])->name('partner-classifications.bulk-destroy');
            Route::put('/partner-classifications/{partnerClassification}', [PartnerClassificationController::class, 'update'])->name('partner-classifications.update');
            Route::delete('/partner-classifications/{partnerClassification}', [PartnerClassificationController::class, 'destroy'])->name('partner-classifications.destroy');
            Route::get('/product-units/export', [ProductUnitController::class, 'export'])->name('product-units.export');
            Route::get('/product-units', [ProductUnitController::class, 'index'])->name('product-units.index');
            Route::post('/product-units', [ProductUnitController::class, 'store'])->name('product-units.store');
            Route::post('/product-units/bulk-destroy', [ProductUnitController::class, 'bulkDestroy'])->name('product-units.bulk-destroy');
            Route::put('/product-units/{productUnit}', [ProductUnitController::class, 'update'])->name('product-units.update');
            Route::delete('/product-units/{productUnit}', [ProductUnitController::class, 'destroy'])->name('product-units.destroy');
            Route::get('/product-labels/export', [ProductLabelController::class, 'export'])->name('product-labels.export');
            Route::get('/product-labels', [ProductLabelController::class, 'index'])->name('product-labels.index');
            Route::post('/product-labels', [ProductLabelController::class, 'store'])->name('product-labels.store');
            Route::post('/product-labels/bulk-destroy', [ProductLabelController::class, 'bulkDestroy'])->name('product-labels.bulk-destroy');
            Route::get('/product-labels/{productLabel}/studio', [ProductLabelController::class, 'studio'])->name('product-labels.studio');
            Route::put('/product-labels/{productLabel}/design', [ProductLabelController::class, 'updateDesign'])->name('product-labels.design.update');
            Route::get('/product-labels/{productLabel}/preview', [ProductLabelController::class, 'preview'])->name('product-labels.preview');
            Route::post('/product-label-print-configs', [ProductLabelPrintConfigController::class, 'store'])->name('product-label-print-configs.store');
            Route::put('/product-label-print-configs/{printConfig}', [ProductLabelPrintConfigController::class, 'update'])->name('product-label-print-configs.update');
            Route::delete('/product-label-print-configs/{printConfig}', [ProductLabelPrintConfigController::class, 'destroy'])->name('product-label-print-configs.destroy');
            Route::put('/product-labels/{productLabel}', [ProductLabelController::class, 'update'])->name('product-labels.update');
            Route::delete('/product-labels/{productLabel}', [ProductLabelController::class, 'destroy'])->name('product-labels.destroy');
            Route::get('/print-layouts/export', [PrintLayoutController::class, 'export'])->name('print-layouts.export');
            Route::get('/print-layouts', [PrintLayoutController::class, 'index'])->name('print-layouts.index');
            Route::post('/print-layouts', [PrintLayoutController::class, 'store'])->name('print-layouts.store');
            Route::post('/print-layouts/bulk-destroy', [PrintLayoutController::class, 'bulkDestroy'])->name('print-layouts.bulk-destroy');
            Route::get('/print-layouts/{printLayout}/studio', [PrintLayoutController::class, 'studio'])->name('print-layouts.studio');
            Route::post('/print-layouts/{printLayout}/studio/chat', [PrintLayoutController::class, 'studioChat'])->name('print-layouts.studio.chat');
            Route::get('/print-layouts/{printLayout}/studio/chat/conversations', [PrintLayoutController::class, 'studioChatConversations'])->name('print-layouts.studio.chat.conversations');
            Route::post('/print-layouts/{printLayout}/studio/chat/conversations', [PrintLayoutController::class, 'studioChatCreateConversation'])->name('print-layouts.studio.chat.conversations.store');
            Route::get('/print-layouts/{printLayout}/studio/chat/conversations/{conversation}', [PrintLayoutController::class, 'studioChatShowConversation'])->name('print-layouts.studio.chat.conversations.show');
            Route::put('/print-layouts/{printLayout}/design', [PrintLayoutController::class, 'updateDesign'])->name('print-layouts.design.update');
            Route::get('/print-layouts/{printLayout}/preview', [PrintLayoutController::class, 'preview'])->name('print-layouts.preview');
            Route::post('/print-layouts/{printLayout}/restore-preset', [PrintLayoutController::class, 'restorePreset'])->name('print-layouts.restore-preset');
            Route::post('/print-layouts/{printLayout}/set-default', [PrintLayoutController::class, 'setDefault'])->name('print-layouts.set-default');
            Route::post('/print-layouts/{printLayout}/duplicate', [PrintLayoutController::class, 'duplicate'])->name('print-layouts.duplicate');
            Route::put('/print-layouts/{printLayout}', [PrintLayoutController::class, 'update'])->name('print-layouts.update');
            Route::delete('/print-layouts/{printLayout}', [PrintLayoutController::class, 'destroy'])->name('print-layouts.destroy');
            Route::post('/product-categories', [ProductCategoryController::class, 'store'])->name('product-categories.store');
            Route::put('/product-categories/{productCategory}', [ProductCategoryController::class, 'update'])->name('product-categories.update');
            Route::post('/cost-centers', [CostCenterController::class, 'store'])->name('cost-centers.store');
            Route::get('/cost-centers/export', [CostCenterController::class, 'export'])->name('cost-centers.export');
            Route::get('/cost-centers', [CostCenterController::class, 'index'])->name('cost-centers.index');
            Route::put('/cost-centers/{costCenter}', [CostCenterController::class, 'update'])->name('cost-centers.update');
        });

        Route::get('/stock/export', [StockController::class, 'export'])->name('stock.export');
        Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
        Route::get('/stock/movements/export', [StockController::class, 'exportMovements'])->name('stock.movements.export');
        Route::get('/stock/movements', [StockController::class, 'movements'])->name('stock.movements.index');
        Route::post('/stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
        Route::post('/stock/transfer', [StockController::class, 'transfer'])->name('stock.transfer');

        Route::get('/stock/transfers/export', [StockController::class, 'exportTransfers'])->name('stock.transfers.export');
        Route::get('/stock/transfers', [StockController::class, 'transfers'])->name('stock.transfers.index');

        Route::prefix('commercial')->name('commercial.')->group(function () {
            Route::get('/documents', [CommercialDocumentController::class, 'index'])->name('documents.index');
            Route::get('/quotations/export', [CommercialDocumentController::class, 'exportQuotations'])->name('quotations.export');
            Route::get('/quotations', [CommercialDocumentController::class, 'indexQuotations'])->name('quotations.index');
            Route::get('/proposals/export', [CommercialDocumentController::class, 'exportProposals'])->name('proposals.export');
            Route::get('/proposals', [CommercialDocumentController::class, 'indexProposals'])->name('proposals.index');
            Route::get('/negotiations/export', [CommercialDocumentController::class, 'exportNegotiations'])->name('negotiations.export');
            Route::get('/negotiations', [CommercialDocumentController::class, 'indexNegotiations'])->name('negotiations.index');
            Route::get('/rentals/export', [CommercialDocumentController::class, 'exportRentals'])->name('rentals.export');
            Route::get('/rentals', [CommercialDocumentController::class, 'indexRentals'])->name('rentals.index');
            Route::get('/rentals/create', [CommercialDocumentController::class, 'createRental'])->name('rentals.create');
            Route::post('/rentals', [CommercialDocumentController::class, 'storeRental'])->name('rentals.store');
            Route::put('/rentals/{commercialDocument}', [CommercialDocumentController::class, 'updateRental'])->name('rentals.update');
            Route::post('/rentals/{commercialDocument}/assign-assets', [CommercialDocumentController::class, 'assignRentalAssets'])->name('rentals.assign-assets');
            Route::put('/rentals/{commercialDocument}/billing-schedule', [CommercialDocumentController::class, 'defineRentalBillingSchedule'])->name('rentals.billing-schedule');
            Route::post('/rentals/{commercialDocument}/transition', [CommercialDocumentController::class, 'transitionRental'])->name('rentals.transition');
            Route::post('/rentals/{commercialDocument}/renew', [CommercialDocumentController::class, 'renewRental'])->name('rentals.renew');
            Route::get('/quotations/create', [CommercialDocumentController::class, 'createQuotation'])->name('quotations.create');
            Route::post('/quotations', [CommercialDocumentController::class, 'storeQuotation'])->name('quotations.store');
            Route::put('/quotations/{commercialDocument}', [CommercialDocumentController::class, 'updateQuotation'])->name('quotations.update');
            Route::post('/negotiations', [CommercialDocumentController::class, 'storeNegotiation'])->name('negotiations.store');
            Route::post('/proposals', [CommercialDocumentController::class, 'storeProposal'])->name('proposals.store');
            Route::get('/documents/{commercialDocument}/show-panel', [CommercialDocumentController::class, 'showPanel'])->name('documents.show-panel');
            Route::get('/documents/{commercialDocument}/print', [CommercialDocumentPrintController::class, 'print'])->name('documents.print');
            Route::post('/documents/{commercialDocument}/convert', [CommercialDocumentController::class, 'convert'])->name('documents.convert');
            Route::post('/documents/{commercialDocument}/attachments', [AttachmentController::class, 'storeCommercialDocument'])->name('documents.attachments.store');
            Route::post('/documents/{commercialDocument}/cancel', [CommercialDocumentController::class, 'cancel'])->name('documents.cancel');
            Route::post('/documents/bulk-cancel', [CommercialDocumentController::class, 'bulkCancel'])->name('documents.bulk-cancel');
            Route::get('/price-tables/export', [PriceTableController::class, 'export'])->name('price-tables.export');
            Route::get('/price-tables', [PriceTableController::class, 'index'])->name('price-tables.index');
            Route::get('/price-tables/create', [PriceTableController::class, 'create'])->name('price-tables.create');
            Route::post('/price-tables', [PriceTableController::class, 'store'])->name('price-tables.store');
            Route::post('/price-tables/bulk-destroy', [PriceTableController::class, 'bulkDestroy'])->name('price-tables.bulk-destroy');
            Route::put('/price-tables/{priceTable}', [PriceTableController::class, 'update'])->name('price-tables.update');
            Route::delete('/price-tables/{priceTable}', [PriceTableController::class, 'destroy'])->name('price-tables.destroy');
        });

        Route::prefix('availability')->name('availability.')->group(function () {
            Route::get('/', [AvailabilityController::class, 'index'])->name('index');
            Route::post('/check', [AvailabilityController::class, 'check'])->name('check');
            Route::get('/calendar', [AvailabilityController::class, 'calendar'])->name('calendar');
        });

        Route::prefix('pricing')->name('pricing.')->group(function () {
            Route::redirect('/', '/commercial/price-tables');
        });

        Route::prefix('operation')->name('operation.')->group(function () {
            Route::get('/shipments/export', [ShipmentController::class, 'export'])->name('shipments.export');
            Route::get('/shipments', [ShipmentController::class, 'index'])->name('shipments.index');
            Route::get('/shipments/search-rentals', [ShipmentController::class, 'searchRentals'])->name('shipments.search-rentals');
            Route::get('/shipments/lookup-rental', [ShipmentController::class, 'lookupRental'])->name('shipments.lookup-rental');
            Route::get('/shipments/create', [ShipmentController::class, 'create'])->name('shipments.create');
            Route::post('/shipments', [ShipmentController::class, 'store'])->name('shipments.store');
            Route::post('/shipments/{shipment}/generate-service-order', [ShipmentController::class, 'generateServiceOrder'])->name('shipments.generate-service-order');
            Route::post('/shipments/bulk-destroy', [ShipmentController::class, 'bulkDestroy'])->name('shipments.bulk-destroy');
            Route::get('/shipments/{shipment}/print', [ShipmentController::class, 'print'])->name('shipments.print');
            Route::delete('/shipments/{shipment}', [ShipmentController::class, 'destroy'])->name('shipments.destroy');
            Route::get('/rental-returns/export', [RentalReturnController::class, 'export'])->name('rental-returns.export');
            Route::get('/rental-returns', [RentalReturnController::class, 'index'])->name('rental-returns.index');
            Route::get('/rental-returns/create', [RentalReturnController::class, 'create'])->name('rental-returns.create');
            Route::get('/rental-returns/lookup-rental', [RentalReturnController::class, 'lookupRental'])->name('rental-returns.lookup-rental');
            Route::get('/rental-returns/search-rentals', [RentalReturnController::class, 'searchRentals'])->name('rental-returns.search-rentals');
            Route::post('/rental-returns', [RentalReturnController::class, 'store'])->name('rental-returns.store');
            Route::post('/rental-returns/{returnEntry}/generate-service-order', [RentalReturnController::class, 'generateServiceOrder'])->name('rental-returns.generate-service-order');
            Route::post('/rental-returns/bulk-destroy', [RentalReturnController::class, 'bulkDestroy'])->name('rental-returns.bulk-destroy');
            Route::delete('/rental-returns/{returnEntry}', [RentalReturnController::class, 'destroy'])->name('rental-returns.destroy');
            Route::get('/returns/export', [SaleReturnController::class, 'export'])->name('returns.export');
            Route::get('/returns', [SaleReturnController::class, 'index'])->name('returns.index');
            Route::get('/returns/create', [SaleReturnController::class, 'create'])->name('returns.create');
            Route::get('/returns/lookup-sale', [SaleReturnController::class, 'lookupSale'])->name('returns.lookup-sale');
            Route::get('/returns/search-sales', [SaleReturnController::class, 'searchSales'])->name('returns.search-sales');
            Route::post('/returns', [SaleReturnController::class, 'store'])->name('returns.store');
            Route::post('/returns/bulk-destroy', [SaleReturnController::class, 'bulkDestroy'])->name('returns.bulk-destroy');
            Route::delete('/returns/{commercialDocument}', [SaleReturnController::class, 'destroy'])->name('returns.destroy');
            Route::get('/commitments/export', [OperationalCommitmentController::class, 'export'])->name('commitments.export');
            Route::get('/commitments', [OperationalCommitmentController::class, 'index'])->name('commitments.index');
            Route::get('/inspections/export', [InspectionController::class, 'export'])->name('inspections.export');
            Route::get('/inspections', [InspectionController::class, 'index'])->name('inspections.index');
            Route::get('/inspections/create', [InspectionController::class, 'create'])->name('inspections.create');
            Route::post('/inspections', [InspectionController::class, 'store'])->name('inspections.store');
            Route::post('/inspections/bulk-destroy', [InspectionController::class, 'bulkDestroy'])->name('inspections.bulk-destroy');
            Route::put('/inspections/{inspection}', [InspectionController::class, 'update'])->name('inspections.update');
            Route::delete('/inspections/{inspection}', [InspectionController::class, 'destroy'])->name('inspections.destroy');
            Route::redirect('/service-orders/panel', '/operation/service-orders')->name('service-orders.panel');
            Route::get('/service-orders/export', [ServiceOrderController::class, 'export'])->name('service-orders.export');
            Route::get('/service-orders', [ServiceOrderController::class, 'index'])->name('service-orders.index');
            Route::get('/service-orders/create', [ServiceOrderController::class, 'create'])->name('service-orders.create');
            Route::post('/service-orders', [ServiceOrderController::class, 'store'])->name('service-orders.store');
            Route::put('/service-orders/{commercialDocument}', [ServiceOrderController::class, 'update'])->name('service-orders.update');
            Route::post('/service-orders/{commercialDocument}/transition', [ServiceOrderController::class, 'transition'])->name('service-orders.transition');
            Route::post('/service-orders/{commercialDocument}/emit-nfse', [ServiceOrderController::class, 'emitNfse'])->name('service-orders.emit-nfse');
            Route::post('/service-orders/{commercialDocument}/cancel', [ServiceOrderController::class, 'cancel'])->name('service-orders.cancel');
            Route::post('/service-orders/bulk-cancel', [ServiceOrderController::class, 'bulkCancel'])->name('service-orders.bulk-cancel');
            Route::post('/service-orders/bulk-destroy', [ServiceOrderController::class, 'bulkDestroy'])->name('service-orders.bulk-destroy');
            Route::delete('/service-orders/{commercialDocument}', [ServiceOrderController::class, 'destroy'])->name('service-orders.destroy');
            Route::get('/purchase-quotes/export', [PurchaseQuoteController::class, 'export'])->name('purchase-quotes.export');
            Route::get('/purchase-quotes', [PurchaseQuoteController::class, 'index'])->name('purchase-quotes.index');
            Route::post('/purchase-quotes', [PurchaseQuoteController::class, 'store'])->name('purchase-quotes.store');
            Route::post('/purchase-quotes/{commercialDocument}/supplier-quotes', [PurchaseQuoteController::class, 'updateSupplierQuotes'])->name('purchase-quotes.supplier-quotes');
            Route::delete('/purchase-quotes/{commercialDocument}', [PurchaseQuoteController::class, 'destroy'])->name('purchase-quotes.destroy');
            Route::post('/purchase-quotes/bulk-destroy', [PurchaseQuoteController::class, 'bulkDestroy'])->name('purchase-quotes.bulk-destroy');
            Route::get('/tickets/export', [TicketController::class, 'export'])->name('tickets.export');
            Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
            Route::post('/tickets', [TicketController::class, 'store'])->name('tickets.store');
            Route::get('/tickets/{commercialDocument}', [TicketController::class, 'show'])->name('tickets.show');
            Route::post('/tickets/{commercialDocument}/transition', [TicketController::class, 'transition'])->name('tickets.transition');
            Route::post('/tickets/{commercialDocument}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
            Route::post('/tickets/{commercialDocument}/occurrences', [TicketController::class, 'storeOccurrence'])->name('tickets.occurrences.store');
            Route::post('/tickets/{commercialDocument}/convert-service-order', [TicketController::class, 'convertToServiceOrder'])->name('tickets.convert-service-order');
            Route::post('/tickets/{commercialDocument}/cancel', [TicketController::class, 'cancel'])->name('tickets.cancel');
            Route::post('/tickets/bulk-cancel', [TicketController::class, 'bulkCancel'])->name('tickets.bulk-cancel');
            Route::post('/tickets/bulk-destroy', [TicketController::class, 'bulkDestroy'])->name('tickets.bulk-destroy');
            Route::delete('/tickets/{commercialDocument}', [TicketController::class, 'destroy'])->name('tickets.destroy');
            Route::post('/purchases/import-xml', [PurchaseXmlImportController::class, 'store'])->name('purchases.import-xml');
            Route::get('/purchases/export', [PurchaseController::class, 'export'])->name('purchases.export');
            Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases.index');
            Route::get('/purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
            Route::put('/purchases/{commercialDocument}', [PurchaseController::class, 'update'])->name('purchases.update');
            Route::post('/purchases/{commercialDocument}/transition', [PurchaseController::class, 'transition'])->name('purchases.transition');
            Route::delete('/purchases/{commercialDocument}', [PurchaseController::class, 'destroy'])->name('purchases.destroy');
            Route::post('/purchases/bulk-destroy', [PurchaseController::class, 'bulkDestroy'])->name('purchases.bulk-destroy');
            Route::get('/sales/export', [SaleController::class, 'export'])->name('sales.export');
            Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('/sales/create', [SaleController::class, 'create'])->name('sales.create');
            Route::post('/sales', [SaleController::class, 'store'])->name('sales.store');
            Route::put('/sales/{commercialDocument}', [SaleController::class, 'update'])->name('sales.update');
            Route::post('/sales/{commercialDocument}/transition', [SaleController::class, 'transition'])->name('sales.transition');
            Route::post('/sales/{commercialDocument}/bill', [SaleController::class, 'bill'])->name('sales.bill');
            Route::post('/sales/{commercialDocument}/reopen', [SaleController::class, 'reopen'])->name('sales.reopen');
            Route::get('/sales/{commercialDocument}/nfe/danfe', [SaleController::class, 'nfeDanfe'])->name('sales.nfe.danfe');
            Route::get('/sales/{commercialDocument}/nfe/download', [SaleController::class, 'nfeDownload'])->name('sales.nfe.download');
            Route::post('/sales/{commercialDocument}/emit-nfe', [SaleController::class, 'emitNfe'])->name('sales.emit-nfe');
        });

        Route::prefix('field')->name('field.')->group(function () {
            Route::get('/visits/export', [FieldVisitController::class, 'export'])->name('visits.export');
            Route::get('/visits', [FieldVisitController::class, 'index'])->name('visits.index');
            Route::post('/visits', [FieldVisitController::class, 'store'])->name('visits.store');
            Route::post('/visits/{fieldVisit}/transition', [FieldVisitController::class, 'transition'])->name('visits.transition');
            Route::get('/activity-types', [FieldActivityTypeController::class, 'index'])->name('activity-types.index');
            Route::post('/activity-types', [FieldActivityTypeController::class, 'store'])->name('activity-types.store');
            Route::put('/activity-types/{fieldActivityType}', [FieldActivityTypeController::class, 'update'])->name('activity-types.update');
            Route::post('/activity-types/{fieldActivityType}/archive', [FieldActivityTypeController::class, 'archive'])->name('activity-types.archive');
            Route::redirect('/technicians', '/partners/employees')->name('technicians.index');
            Route::get('/pendings', [FieldPendingController::class, 'index'])->name('pendings.index');
            Route::post('/pendings', [FieldPendingController::class, 'store'])->name('pendings.store');
            Route::put('/pendings/{fieldPending}', [FieldPendingController::class, 'update'])->name('pendings.update');
            Route::post('/pendings/{fieldPending}/resolve', [FieldPendingController::class, 'resolve'])->name('pendings.resolve');
            Route::get('/dispatch/calendar', [FieldDispatchController::class, 'calendar'])->name('dispatch.calendar');
            Route::get('/dispatch/timeline', [FieldDispatchController::class, 'timeline'])->name('dispatch.timeline');
            Route::get('/dispatch/map', [FieldDispatchController::class, 'map'])->name('dispatch.map');
            Route::get('/dispatch/technician-locations', [FieldDispatchController::class, 'technicianLocations'])->name('dispatch.technician-locations');
            Route::get('/settings/modules', [FieldModuleSettingsController::class, 'index'])->name('settings.modules');
            Route::put('/settings/modules', [FieldModuleSettingsController::class, 'update'])->name('settings.modules.update');
            Route::get('/settings/cellphone', [FieldMobileCellphoneSettingsController::class, 'index'])->name('settings.cellphone');
            Route::put('/settings/cellphone/tenant', [FieldMobileCellphoneSettingsController::class, 'updateTenant'])->name('settings.cellphone.tenant');
            Route::put('/settings/cellphone/technicians/{fieldTechnician}', [FieldMobileCellphoneSettingsController::class, 'updateTechnician'])->name('settings.cellphone.technician');
            Route::get('/settings/satisfaction', [FieldSatisfactionSettingsController::class, 'index'])->name('settings.satisfaction');
            Route::put('/settings/satisfaction', [FieldSatisfactionSettingsController::class, 'update'])->name('settings.satisfaction.update');
            Route::get('/control-panel', [FieldControlPanelController::class, 'index'])->name('control-panel.index');
            Route::get('/routes/history', [FieldRouteHistoryController::class, 'index'])->name('routes.history');
            Route::get('/form-templates', [FieldFormTemplateController::class, 'index'])->name('form-templates.index');
            Route::post('/form-templates', [FieldFormTemplateController::class, 'store'])->name('form-templates.store');
            Route::put('/form-templates/{fieldFormTemplate}', [FieldFormTemplateController::class, 'update'])->name('form-templates.update');
            Route::post('/form-templates/{fieldFormTemplate}/archive', [FieldFormTemplateController::class, 'archive'])->name('form-templates.archive');
            Route::get('/recurrences', [FieldRecurrenceController::class, 'index'])->name('recurrences.index');
            Route::post('/recurrences', [FieldRecurrenceController::class, 'store'])->name('recurrences.store');
            Route::put('/recurrences/{fieldRecurrence}', [FieldRecurrenceController::class, 'update'])->name('recurrences.update');
            Route::post('/recurrences/{fieldRecurrence}/archive', [FieldRecurrenceController::class, 'archive'])->name('recurrences.archive');
            Route::redirect('/vehicles', '/equipments?tql=is_company_owned%3Dtrue')->name('vehicles.index');
            Route::get('/expenses', [FieldExpenseController::class, 'index'])->name('expenses.index');
            Route::post('/expenses', [FieldExpenseController::class, 'store'])->name('expenses.store');
            Route::put('/expenses/{fieldExpense}', [FieldExpenseController::class, 'update'])->name('expenses.update');
            Route::get('/teams', [FieldTeamController::class, 'index'])->name('teams.index');
            Route::post('/teams', [FieldTeamController::class, 'store'])->name('teams.store');
            Route::put('/teams/{fieldTeam}', [FieldTeamController::class, 'update'])->name('teams.update');
            Route::post('/teams/{fieldTeam}/archive', [FieldTeamController::class, 'archive'])->name('teams.archive');
            Route::get('/skills', [FieldSkillController::class, 'index'])->name('skills.index');
            Route::post('/skills', [FieldSkillController::class, 'store'])->name('skills.store');
            Route::post('/skills/{fieldSkill}/archive', [FieldSkillController::class, 'archive'])->name('skills.archive');
            Route::redirect('/catalog', '/products?tql=field_catalog%3Dtrue')->name('catalog.index');
            Route::get('/assets/qr/{tag}', [FieldAssetLookupController::class, 'byTag'])->name('assets.qr');
            Route::post('/partner-addresses/{partnerAddress}/geocode', [FieldPartnerLocationController::class, 'geocode'])->name('partner-addresses.geocode');
            Route::post('/partner-addresses/{partnerAddress}/sectors', [FieldPartnerLocationController::class, 'storeSector'])->name('partner-addresses.sectors.store');
            Route::post('/location-sectors/{partnerLocationSector}/environments', [FieldPartnerLocationController::class, 'storeEnvironment'])->name('location-sectors.environments.store');
            Route::get('/partner-addresses/{partnerAddress}/sectors', [FieldPartnerLocationController::class, 'sectors'])->name('partner-addresses.sectors.index');
            Route::patch('/visits/{fieldVisit}/schedule', [FieldDispatchController::class, 'reschedule'])->name('visits.schedule');
            Route::post('/dispatch/optimize', [FieldDispatchController::class, 'optimize'])->name('dispatch.optimize');
            Route::post('/routing/preview', [FieldRoutingController::class, 'preview'])->name('routing.preview');
            Route::post('/routing/apply', [FieldRoutingController::class, 'apply'])->name('routing.apply');
            Route::get('/routing/usage', [FieldRoutingController::class, 'usage'])->name('routing.usage');
            Route::post('/routing/suggest-assign', [FieldRoutingController::class, 'suggestAssign'])->name('routing.suggest-assign');
            Route::get('/absences', [FieldAbsenceController::class, 'index'])->name('absences.index');
            Route::post('/absences', [FieldAbsenceController::class, 'store'])->name('absences.store');
            Route::delete('/absences/{fieldAbsence}', [FieldAbsenceController::class, 'destroy'])->name('absences.destroy');
            Route::get('/settings/public-links', [FieldPublicLinkAdminController::class, 'index'])->name('settings.public-links');
            Route::post('/settings/public-links', [FieldPublicLinkAdminController::class, 'store'])->name('settings.public-links.store');
            Route::get('/pmoc/import', [FieldPmocImportController::class, 'index'])->name('pmoc.import');
            Route::post('/pmoc/import', [FieldPmocImportController::class, 'import'])->name('pmoc.import.store');
            Route::get('/territories', [FieldTerritoryController::class, 'index'])->name('territories.index');
            Route::post('/territories', [FieldTerritoryController::class, 'store'])->name('territories.store');
            Route::post('/territories/{fieldTerritory}/archive', [FieldTerritoryController::class, 'archive'])->name('territories.archive');
        });

        Route::prefix('financial')->name('financial.')->group(function () {
            Route::get('/titles', [FinancialTitleController::class, 'index'])->name('titles.index');
            Route::get('/titles/receivable', [FinancialTitleController::class, 'receivable'])->name('titles.receivable');
            Route::get('/titles/payable', [FinancialTitleController::class, 'payable'])->name('titles.payable');
            Route::get('/titles/create', [FinancialTitleController::class, 'create'])->name('titles.create');
            Route::post('/titles', [FinancialTitleController::class, 'store'])->name('titles.store');
            Route::put('/titles/{financialTitle}', [FinancialTitleController::class, 'update'])->name('titles.update');
            Route::post('/titles/{financialTitle}/cancel', [FinancialTitleController::class, 'cancel'])->name('titles.cancel');
            Route::post('/titles/bulk-cancel', [FinancialTitleController::class, 'bulkCancel'])->name('titles.bulk-cancel');
            Route::get('/titles/export', [FinancialTitleController::class, 'export'])->name('titles.export');
            Route::get('/titles/{financialTitle}/invoice', [FinancialTitleController::class, 'invoice'])->name('titles.invoice');
            Route::get('/titles/{financialTitle}/receipt/print', [FinancialTitleController::class, 'receiptPrint'])->name('titles.receipt.print');
            Route::post('/titles/bulk-group', [FinancialTitleBulkController::class, 'group'])->name('titles.bulk-group');
            Route::post('/titles/{financialTitle}/attachments', [AttachmentController::class, 'storeFinancialTitle'])->name('titles.attachments.store');
            Route::post('/transfers', [FinancialTransferController::class, 'store'])->name('transfers.store');

            Route::get('/settlements/export', [SettlementController::class, 'export'])->name('settlements.export');
            Route::get('/settlements', [SettlementController::class, 'index'])->name('settlements.index');
            Route::post('/settlements', [SettlementController::class, 'store'])->name('settlements.store');
            Route::post('/settlements/bulk', [SettlementController::class, 'bulkStore'])->name('settlements.bulk-store');
            Route::post('/settlements/bulk-reverse', [SettlementController::class, 'bulkReverse'])->name('settlements.bulk-reverse');
            Route::post('/settlements/{financialSettlement}/reverse', [SettlementController::class, 'reverse'])->name('settlements.reverse');

            Route::get('/cash-flow', [CashFlowController::class, 'index'])->name('cash-flow.index');
            Route::get('/cash-flow/export', [CashFlowController::class, 'export'])->name('cash-flow.export');
            Route::redirect('/billing', '/fiscal/billing')->name('billing.index');
            Route::redirect('/billing/calendar', '/fiscal/billing');
            Route::get('/reports', [FinancialReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/dre', [FinancialReportController::class, 'dre'])->name('reports.dre');
            Route::get('/boletos/export', [BoletoController::class, 'export'])->name('boletos.export');
            Route::get('/boletos', [BoletoController::class, 'index'])->name('boletos.index');
            Route::post('/boletos/remittances', [BoletoController::class, 'storeRemittance'])->name('boletos.remittances.store');
            Route::get('/boletos/remittances/{cnabFile}/download', [BoletoController::class, 'downloadRemittance'])->name('boletos.remittances.download');
            Route::post('/boletos/returns', [BoletoController::class, 'processReturn'])->name('boletos.returns.store');
            Route::get('/boletos/carnes', [BoletoController::class, 'carnes'])->name('boletos.carnes');
        });

        Route::prefix('platform')->name('platform.')->group(function () {
            Route::prefix('inbound-webhooks')->name('inbound-webhooks.')->group(function () {
                Route::get('/', [InboundWebhookController::class, 'index'])->name('index');
                Route::post('/', [InboundWebhookController::class, 'store'])->name('store');
                Route::post('/bulk-destroy', [InboundWebhookController::class, 'bulkDestroy'])->name('bulk-destroy');
                Route::post('/deliveries/{delivery}/reprocess', [InboundWebhookController::class, 'reprocess'])->name('deliveries.reprocess');
                Route::put('/{inboundWebhook}', [InboundWebhookController::class, 'update'])->name('update');
                Route::delete('/{inboundWebhook}', [InboundWebhookController::class, 'destroy'])->name('destroy');
                Route::post('/{inboundWebhook}/toggle', [InboundWebhookController::class, 'toggle'])->name('toggle');
                Route::post('/{inboundWebhook}/rotate-secret', [InboundWebhookController::class, 'rotateSecret'])->name('rotate-secret');
                Route::post('/{inboundWebhook}/rotate-token', [InboundWebhookController::class, 'rotateToken'])->name('rotate-token');
                Route::post('/{inboundWebhook}/listen', [InboundWebhookController::class, 'listen'])->name('listen');
                Route::post('/{inboundWebhook}/test', [InboundWebhookController::class, 'test'])->name('test');
            });

            Route::get('/webhooks/export', [WebhookController::class, 'export'])->name('webhooks.export');
            Route::get('/webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
            Route::post('/webhooks', [WebhookController::class, 'store'])->name('webhooks.store');
            Route::post('/webhooks/bulk-destroy', [WebhookController::class, 'bulkDestroy'])->name('webhooks.bulk-destroy');
            Route::put('/webhooks/{webhook}', [WebhookController::class, 'update'])->name('webhooks.update');
            Route::delete('/webhooks/{webhook}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
            Route::get('/activation', [ActivationController::class, 'index'])->name('activation.index');
            Route::post('/activation/projects', [ActivationController::class, 'storeProject'])->name('activation.projects.store');
            Route::delete('/activation/projects/{project}', [ActivationController::class, 'destroyProject'])->name('activation.projects.destroy');
            Route::post('/activation/projects/{project}/files', [ActivationController::class, 'storeFile'])->name('activation.files.store');
            Route::post('/activation/files/{file}/reprocess', [ActivationController::class, 'reprocessFile'])->name('activation.files.reprocess');
            Route::post('/activation/files/{file}/dismiss', [ActivationController::class, 'dismissFile'])->name('activation.files.dismiss');
            Route::post('/activation/projects/{project}/files/dismiss-errors', [ActivationController::class, 'dismissAllErrors'])->name('activation.files.dismiss-errors');
            Route::post('/activation/projects/{project}/files/reprocess-errors', [ActivationController::class, 'reprocessFailedFiles'])->name('activation.files.reprocess-errors');
            Route::patch('/activation/proposals/{proposal}', [ActivationController::class, 'updateProposal'])->name('activation.proposals.update');
            Route::post('/activation/projects/{project}/proposals/bulk-approve', [ActivationController::class, 'bulkApprove'])->name('activation.proposals.bulk-approve');
            Route::post('/activation/proposals/{proposal}/approve', [ActivationController::class, 'approveProposal'])->name('activation.proposals.approve');
            Route::post('/activation/proposals/{proposal}/reject', [ActivationController::class, 'rejectProposal'])->name('activation.proposals.reject');
            Route::post('/activation/projects/{project}/rental-confirm', [ActivationController::class, 'confirmRental'])->name('activation.projects.rental-confirm');
            Route::post('/activation/projects/{project}/fiscal-analysis', [ActivationController::class, 'runFiscalAnalysis'])->name('activation.projects.fiscal-analysis');
            Route::post('/activation/projects/{project}/fiscal-review/waive', [ActivationController::class, 'waiveFiscalReview'])->name('activation.projects.fiscal-review.waive');
            Route::post('/activation/projects/{project}/import-commit', [ActivationController::class, 'commitImport'])->name('activation.projects.import-commit');
            Route::post('/activation/projects/{project}/dismiss-long-running-task', [ActivationController::class, 'dismissLongRunningTask'])->name('activation.projects.dismiss-long-running-task');
            Route::get('/pdv', [PdvController::class, 'index'])->name('pdv.index');
            Route::get('/pdv/terminal', [PdvController::class, 'terminal'])->name('pdv.terminal');
            Route::get('/pdv/sessions', [PdvController::class, 'sessions'])->name('pdv.sessions');
            Route::get('/pdv/caixas', [PdvController::class, 'cashSessions'])->name('pdv.cash-sessions');
            Route::get('/pdv/caixas/{session}', [PdvController::class, 'showSession'])->name('pdv.sessions.show');
            Route::post('/pdv/open-cash', [PdvController::class, 'openCash'])->name('pdv.open-cash');
            Route::post('/pdv/quick-sale', [PdvController::class, 'quickSale'])->name('pdv.quick-sale');
            Route::post('/pdv/finalize-sale', [PdvController::class, 'finalizeSale'])->name('pdv.finalize-sale');
            Route::post('/pdv/hold-sale', [PdvController::class, 'holdSale'])->name('pdv.hold-sale');
            Route::post('/pdv/sales/{sale}/cancel', [PdvController::class, 'cancelSale'])->name('pdv.sales.cancel');
            Route::get('/pdv/products/lookup', [PdvController::class, 'lookupProducts'])->name('pdv.products.lookup');
            Route::post('/pdv/{session}/supply', [PdvController::class, 'supply'])->name('pdv.supply');
            Route::post('/pdv/{session}/withdrawal', [PdvController::class, 'withdrawal'])->name('pdv.withdrawal');
            Route::post('/pdv/{session}/close-cash', [PdvController::class, 'closeCash'])->name('pdv.close-cash');
            Route::post('/pdv/sales/{sale}/emit-nfce', [PdvController::class, 'emitNfce'])->name('pdv.sales.emit-nfce');
            Route::get('/pdv/sales/{sale}/receipt', [PdvController::class, 'printReceipt'])->name('pdv.sales.receipt');
            Route::get('/pdv/sales/{sale}/return', [PdvController::class, 'returnSale'])->name('pdv.sales.return');
            Route::get('/pdv/scales', [PdvController::class, 'scalesIndex'])->name('pdv.scales.index');
            Route::post('/pdv/scales', [PdvController::class, 'storeScale'])->name('pdv.scales.store');
            Route::post('/pdv/scale-channels', [PdvController::class, 'storeScaleChannel'])->name('pdv.scale-channels.store');
            Route::get('/bank-reconciliation', [BankReconciliationController::class, 'index'])->name('bank-reconciliation.index');
            Route::post('/bank-reconciliation/ofx', [BankReconciliationController::class, 'importOfx'])->name('bank-reconciliation.ofx');
            Route::get('/report-hub', [ReportHubController::class, 'index'])->name('report-hub.index');
            Route::get('/report-hub/run/{reportId}', [ReportHubController::class, 'run'])->name('report-hub.run');
            Route::get('/report-hub/export/{reportId}', [ReportHubController::class, 'export'])->name('report-hub.export');
            Route::get('/report-hub/print/{reportId}', [ReportHubController::class, 'print'])->name('report-hub.print');
            Route::get('/report-hub/{hub}', [ReportHubController::class, 'show'])->name('report-hub.show');
        });

        Route::prefix('ai')->name('ai.')->group(function () {
            Route::get('/fiscal-rejection/bootstrap', [FiscalRejectionAiController::class, 'bootstrap'])
                ->name('fiscal-rejection.bootstrap');
            Route::get('/chat/conversations', [AiChatController::class, 'conversations'])->name('chat.conversations.index');
            Route::post('/chat/conversations', [AiChatController::class, 'createConversation'])->name('chat.conversations.store');
            Route::get('/chat/conversations/{conversation}', [AiChatController::class, 'showConversation'])->name('chat.conversations.show');
            Route::post('/chat', [AiChatController::class, 'store'])->name('chat.store')->middleware('throttle:ai');
            Route::post('/chat/transcribe', [AiChatController::class, 'transcribe'])->name('chat.transcribe')->middleware('throttle:ai');
            Route::post('/chat/{conversation}/confirm', [AiChatController::class, 'confirm'])->name('chat.confirm')->middleware('throttle:ai');
            Route::post('/chat/{conversation}/reject', [AiChatController::class, 'reject'])->name('chat.reject');
            Route::get('/chat/stream', [AiChatController::class, 'stream'])->name('chat.stream');
            Route::get('/chat/capabilities/{capability}/options', [AiChatController::class, 'capabilityOptions'])
                ->where('capability', '[a-z_]+')
                ->name('chat.capabilities.options');
            Route::post('/chat/capabilities/{capability}', [AiChatController::class, 'runCapability'])
                ->where('capability', '[a-z_]+')
                ->name('chat.capabilities.run')
                ->middleware('throttle:ai');
            Route::post('/automation/flows/{flow}/activation', AiAgentActivationController::class)->name('automation.flows.activation');
            Route::get('/tools', [AiInteractiveToolController::class, 'index'])->name('tools.index');
            Route::post('/tools', [AiInteractiveToolController::class, 'store'])->name('tools.store');
            Route::get('/tools/{tool}', [AiInteractiveToolController::class, 'show'])->name('tools.show')->middleware('throttle:ai');
            Route::post('/tools/{tool}/share', [AiInteractiveToolController::class, 'share'])->name('tools.share');
            Route::delete('/tools/{tool}', [AiInteractiveToolController::class, 'destroy'])->name('tools.destroy');

            Route::post('/cockpit/session', [CockpitVoiceController::class, 'startSession'])->name('cockpit.session.store');
            Route::get('/cockpit/session/{conversation}', [CockpitVoiceController::class, 'showSession'])->name('cockpit.session.show');
            Route::post('/cockpit/session/{conversation}/close', [CockpitVoiceController::class, 'closeSession'])->name('cockpit.session.close');
            Route::post('/cockpit/turn', [CockpitVoiceController::class, 'turn'])->name('cockpit.turn')->middleware('throttle:ai');
            Route::post('/cockpit/session/{conversation}/confirm', [CockpitVoiceController::class, 'confirm'])->name('cockpit.session.confirm');
            Route::post('/cockpit/session/{conversation}/reject', [CockpitVoiceController::class, 'reject'])->name('cockpit.session.reject');
            Route::post('/cockpit/tts', [CockpitVoiceController::class, 'tts'])->name('cockpit.tts');
        });

        Route::prefix('construtor')->name('construtor.')->group(function () {
            Route::get('/export', [ConstrutorStudioController::class, 'export'])->name('export');
            Route::get('/', [ConstrutorStudioController::class, 'index'])->name('index');
            Route::post('/pages', [ConstrutorStudioController::class, 'create'])->name('pages.create');
            Route::delete('/pages/{page}', [ConstrutorStudioController::class, 'destroy'])->name('pages.destroy');
            Route::get('/studio/{page}', [ConstrutorStudioController::class, 'show'])->name('studio.show');
            Route::post('/studio/{page}/chat', [ConstrutorStudioController::class, 'chat'])->name('studio.chat');
            Route::get('/studio/{page}/preview-status', [ConstrutorStudioController::class, 'previewStatus'])->name('studio.preview-status');
            Route::get('/studio/{page}/preview-module', [ConstrutorStudioController::class, 'previewModule'])->name('studio.preview-module');
            Route::post('/studio/{page}/save', [ConstrutorStudioController::class, 'save'])->name('studio.save');
            Route::post('/studio/{page}/publish', [ConstrutorStudioController::class, 'publish'])->name('studio.publish');
            Route::post('/studio/{page}/restore', [ConstrutorStudioController::class, 'restore'])->name('studio.restore');
            Route::post('/studio/{page}/cancel', [ConstrutorStudioController::class, 'cancel'])->name('studio.cancel');
            Route::post('/studio/{page}/preview-errors', [ConstrutorStudioController::class, 'previewErrors'])->name('studio.preview-errors');
            Route::get('/studio/{page}/versions', [ConstrutorStudioController::class, 'versions'])->name('studio.versions');
            Route::get('/studio/{page}/runs/{run}', [ConstrutorStudioController::class, 'runStatus'])->name('studio.run-status');
            Route::get('/studio/{page}/versions/{version}', [ConstrutorStudioController::class, 'versionFiles'])->name('studio.version-files');
            Route::get('/p/{slug}', [ConstrutorPageController::class, 'show'])->name('pages.show');
            Route::get('/connections', [ConstrutorConnectionController::class, 'index'])->name('connections.index');
            Route::post('/connections', [ConstrutorConnectionController::class, 'store'])->name('connections.store');
            Route::delete('/connections/{connection}', [ConstrutorConnectionController::class, 'destroy'])->name('connections.destroy');
        });

        Route::get('/dashboard', fn () => redirect()->route('cockpit.index'))->name('dashboard');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/notification-preferences', [ProfileController::class, 'updateNotificationPreferences'])
        ->name('profile.notification-preferences.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::middleware('password.confirm')->group(function () {
        Route::get('/profile/api-tokens', [ApiTokenController::class, 'index'])->name('profile.api-tokens.index');
        Route::post('/profile/api-tokens', [ApiTokenController::class, 'store'])->name('profile.api-tokens.store');
        Route::delete('/profile/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('profile.api-tokens.destroy');
    });
});

require __DIR__.'/auth.php';
