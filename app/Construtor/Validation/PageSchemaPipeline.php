<?php

namespace App\Construtor\Validation;

use App\Models\User;

class PageSchemaPipeline
{
    public function __construct(
        private readonly SchemaValidator $schemaValidator,
        private readonly ApiSecurityValidator $securityValidator,
        private readonly PermissionValidator $permissionValidator,
        private readonly SchemaCoherenceValidator $coherenceValidator,
    ) {}

    /**
     * @param  list<string>|null  $pagePermissions
     * @return array{valid: bool, errors: list<string>}
     */
    public function validate(array $schema, ?User $user = null, ?array $pagePermissions = null): array
    {
        $errors = array_merge(
            $this->schemaValidator->validate($schema),
            $this->securityValidator->validate($schema),
            $this->coherenceValidator->validate($schema),
        );

        if ($user !== null) {
            $errors = array_merge($errors, $this->permissionValidator->validate($user, $schema, $pagePermissions));
        }

        return [
            'valid' => $errors === [],
            'errors' => array_values(array_unique($errors)),
        ];
    }
}
