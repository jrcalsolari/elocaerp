<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        return $this->canOnParent($user, $attachment, 'view');
    }

    public function update(User $user, Attachment $attachment): bool
    {
        return $this->canOnParent($user, $attachment, 'update');
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return $this->canOnParent($user, $attachment, 'update');
    }

    private function canOnParent(User $user, Attachment $attachment, string $ability): bool
    {
        $parent = $attachment->attachable;

        return $parent instanceof Model && $user->can($ability, $parent);
    }
}
