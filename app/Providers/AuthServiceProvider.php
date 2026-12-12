<?php

namespace App\Providers;

use App\Authorization\PermissionCatalog;
use App\Models\Attachment;
use App\Models\BankSlip;
use App\Models\CnabFile;
use App\Models\Comment;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\Webhook;
use App\Policies\AttachmentPolicy;
use App\Policies\BankSlipPolicy;
use App\Policies\CommentPolicy;
use App\Policies\CommercialDocumentPolicy;
use App\Policies\FinancialTitlePolicy;
use App\Policies\PartnerPolicy;
use App\Policies\ProductPolicy;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use App\Policies\WebhookPolicy;
use App\Support\Authorization\PermissionChecker;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Partner::class => PartnerPolicy::class,
        Product::class => ProductPolicy::class,
        FinancialTitle::class => FinancialTitlePolicy::class,
        BankSlip::class => BankSlipPolicy::class,
        CnabFile::class => BankSlipPolicy::class,
        CommercialDocument::class => CommercialDocumentPolicy::class,
        Attachment::class => AttachmentPolicy::class,
        Comment::class => CommentPolicy::class,
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
        Webhook::class => WebhookPolicy::class,
    ];

    public function boot(): void
    {
        $this->registerPolicies();

        Gate::define('importExport.manage', fn (User $user) => PermissionChecker::userCan($user, 'import_export.manage'));

        foreach (PermissionCatalog::allPermissionNames() as $permission) {
            Gate::define($permission, fn (User $user) => PermissionChecker::userCan($user, $permission));
        }
    }
}
