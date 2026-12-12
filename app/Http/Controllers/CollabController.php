<?php

namespace App\Http\Controllers;

use App\Actions\Collabs\AnswerCollabRequest;
use App\Actions\Collabs\SendCollabRequest;
use App\Models\Collab;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class CollabController extends Controller
{
    public function store(User $user, SendCollabRequest $send): RedirectResponse
    {
        $sender = Auth::user();

        if ($sender->id === $user->id) {
            return back()->with('error', 'You cannot collab with yourself.');
        }

        $this->authorize('create', [Collab::class, $user]);

        if (! $send($sender, $user)) {
            return back()->with('error', 'A collab request already exists or you are already connected.');
        }

        return back()->with('success', 'Collab request sent successfully!');
    }

    public function accept(Collab $collab, AnswerCollabRequest $answer): RedirectResponse
    {
        $user = Auth::user();

        if ($notPending = $this->guardAnswer($collab)) {
            return $notPending;
        }

        $answer->accept($collab, $user);

        return back()->with('success', 'You are now connected with '.$collab->sender->name.'!');
    }

    public function reject(Collab $collab, AnswerCollabRequest $answer): RedirectResponse
    {
        if ($notPending = $this->guardAnswer($collab)) {
            return $notPending;
        }

        $answer->reject($collab);

        return back()->with('success', 'Collab request rejected.');
    }

    // --- Answering a request ---

    /**
     * Only the recipient may answer, and only while the request is pending; returns the redirect to send otherwise.
     */
    private function guardAnswer(Collab $collab): ?RedirectResponse
    {
        $this->authorize('answer', $collab);

        return $collab->isPending()
            ? null
            : back()->with('error', 'This request is no longer pending.');
    }
}
