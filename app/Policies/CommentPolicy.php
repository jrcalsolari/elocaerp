<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CommentPolicy
{
    public function delete(User $user, Comment $comment): bool
    {
        if ((string) $comment->user_id === (string) $user->id) {
            return true;
        }

        $parent = $comment->commentable;

        return $parent instanceof Model && $user->can('update', $parent);
    }
}
