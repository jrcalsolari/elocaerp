<?php

namespace App\Policies;

use App\Authorization\PermissionCatalog;
use App\Models\CommercialDocument;
use App\Models\User;
use App\Support\Authorization\PermissionChecker;

class CommercialDocumentPolicy
{
    public function viewAny(User $user): bool
    {
        return PermissionChecker::userCan($user, 'commercial.documents.view');
    }

    public function view(User $user, CommercialDocument $commercialDocument): bool
    {
        return PermissionChecker::userCan($user, $this->prefix($commercialDocument).'.view');
    }

    public function create(User $user): bool
    {
        return PermissionChecker::userCan($user, 'commercial.documents.create');
    }

    public function update(User $user, CommercialDocument $commercialDocument): bool
    {
        return PermissionChecker::userCan($user, $this->prefix($commercialDocument).'.update');
    }

    public function delete(User $user, CommercialDocument $commercialDocument): bool
    {
        return PermissionChecker::userCan($user, $this->prefix($commercialDocument).'.delete');
    }

    private function prefix(CommercialDocument $commercialDocument): string
    {
        return PermissionCatalog::commercialDocumentPermissionPrefix($commercialDocument->type->value);
    }
}
