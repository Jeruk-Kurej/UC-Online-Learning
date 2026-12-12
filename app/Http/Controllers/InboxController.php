<?php

namespace App\Http\Controllers;

use App\Models\Collab;
use App\Models\Message;
use Illuminate\Http\Request;

class InboxController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Message::class);

        $user = $request->user();

        $messages = $user->receivedMessages()->with('sender')->newestFirst()->paginate(15);

        $sentCollabs = $user->sentCollabs()->with(['recipient'])->latest()->get();

        $connections = Collab::accepted()->involving($user)
            ->with([
                'sender.businesses' => fn ($businesses) => $businesses->visible(),
                'recipient.businesses' => fn ($businesses) => $businesses->visible(),
            ])
            ->latest()
            ->get();

        return view('inbox.index', compact('messages', 'sentCollabs', 'connections'));
    }

    public function show(Message $message)
    {
        $this->authorize('view', $message);

        $message->markAsRead();

        return view('inbox.show', [
            'message' => $message,
            'collab' => $message->invitedCollab(),
            'senderBusiness' => $message->sender?->businesses()->visible()->first(),
        ]);
    }
}
