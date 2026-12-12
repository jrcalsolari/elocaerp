<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function storePartner(Request $request, Partner $partner): RedirectResponse
    {
        $this->authorize('update', $partner);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $partner->comments()->create([
            'body' => $validated['body'],
            'user_id' => $request->user()?->id,
            'user_name' => $request->user()?->name,
        ]);

        return back()->with('success', 'Comentário adicionado.');
    }

    public function destroy(Comment $comment): RedirectResponse
    {
        $this->authorize('delete', $comment);

        $commentable = $comment->commentable;

        $comment->delete();

        if ($commentable instanceof Partner) {
            return redirect()
                ->route('partners.show', $commentable)
                ->with('success', 'Comentário removido.');
        }

        return back()->with('success', 'Comentário removido.');
    }
}
