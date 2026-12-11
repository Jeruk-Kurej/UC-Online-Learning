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

        $connections = Collab::where('status', 'accepted')
            ->where(function ($q) use ($user) {
                $q->where('sender_id', $user->id)
                    ->orWhere('recipient_id', $user->id);
            })
            ->with([
                'sender.businesses' => fn ($businesses) => $businesses->visible(),
                'recipient.businesses' => fn ($businesses) => $businesses->visible(),
            ])
            ->latest()
            ->get();

        return view('inbox.index', compact('messages', 'sentCollabs', 'connections'));
    }

    public function show(Request $request, Message $message)
    {
        $this->authorize('view', $message);

        $message->markAsRead();

        $collab = $message->type === 'collab_invite'
            ? Collab::where('sender_id', $message->sender_id)->where('recipient_id', $request->user()->id)->first()
            : null;

        return view('inbox.show', [
            'message' => $message,
            'collab' => $collab,
            'senderBusiness' => $message->sender?->businesses()->visible()->first(),
        ]);
    }
}
