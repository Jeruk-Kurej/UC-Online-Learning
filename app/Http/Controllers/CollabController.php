<?php

namespace App\Http\Controllers;

use App\Actions\Collabs\AnswerCollabRequest;
use App\Actions\Collabs\SendCollabRequest;
use App\Models\Collab;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CollabController extends Controller
{
    public function store(User $user, SendCollabRequest $send): RedirectResponse
    {
        $sender = Auth::user();

        if ($sender->id === $user->id) {
            return back()->with('error', 'You cannot collab with yourself.');
        }

        $this->authorize('create', [Collab::class, $user]);

        $data = request()->validate([
            'business_id' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:300'],
        ]);

        if (! $sender->businesses()->whereKey($data['business_id'])->exists()) {
            return back()->with('error', 'Choose one of your businesses to collaborate with.');
        }

        if ($refusal = $send($sender, $user, (int) $data['business_id'], $data['message'] ?? null)) {
            return back()->with('error', $refusal);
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

        $data = request()->validate([
            'reject_reason' => ['nullable', Rule::in(array_keys(Collab::REJECT_REASONS))],
            'reject_note' => ['nullable', 'string', 'max:300'],
        ]);

        $answer->reject($collab, Auth::user(), $data['reject_reason'] ?? null, $data['reject_note'] ?? null);

        return back()->with('success', 'Collab request rejected.');
    }

    public function cancel(Collab $collab, AnswerCollabRequest $answer): RedirectResponse
    {
        $this->authorize('cancel', $collab);

        if (! $collab->isPending()) {
            return back()->with('error', 'This request is no longer pending.');
        }

        $answer->cancel($collab);

        return back()->with('success', 'Collab request cancelled.');
    }

    public function end(Collab $collab, AnswerCollabRequest $answer): RedirectResponse
    {
        $this->authorize('end', $collab);

        if (! $collab->isAccepted()) {
            return back()->with('error', 'You are not collaborating.');
        }

        $answer->end($collab, Auth::user());

        return back()->with('success', 'Collaboration ended.');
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
