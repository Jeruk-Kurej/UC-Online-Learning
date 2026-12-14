<x-app-layout>
    @section('title', $message->subject)

    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <x-ui.back-link :href="route('inbox.index')" label="Back to inbox" />
        </div>

        <article class="card space-y-6">
            <header class="border-b border-line pb-5">
                <h1 class="page-title !text-2xl sm:!text-3xl">{{ $message->subject }}</h1>
                <p class="mt-2 text-sm text-gray-600">Received {{ $message->created_at->format('j M Y, H:i') }} ({{ $message->created_at->diffForHumans() }})</p>
            </header>

            {{-- --- Sender --- --}}
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                @if ($message->sender)
                    <x-people.person-row :person="$message->sender">
                        <p class="text-sm text-gray-600">{{ $message->sender->current_status }}</p>
                    </x-people.person-row>
                    <a href="{{ route('users.show', $message->sender) }}" class="btn btn-secondary btn-sm">View profile</a>
                @else
                    <p class="text-lg font-semibold text-gray-900">System message</p>
                @endif
            </div>

            <div class="whitespace-pre-line text-lg text-gray-800">{!! nl2br(e($message->body)) !!}</div>

            {{-- --- Collab request --- --}}
            @if ($message->isCollabInvite())
                <section class="rounded-md border border-brand-200 bg-brand-50 p-5">
                    <h2 class="text-lg font-semibold text-brand-900">Collab request</h2>
                    <p class="mt-1 text-base text-gray-800">{{ $message->sender->name }} would like to collaborate with you.</p>
                    @if ($inviteBusiness)
                        <p class="mt-1 text-sm text-gray-700">Business: <a href="{{ route('businesses.show', $inviteBusiness) }}" class="text-link">{{ $inviteBusiness->name }}</a></p>
                    @endif
                    @if ($collab?->message)
                        <p class="mt-2 text-base italic text-gray-800">"{{ $collab->message }}"</p>
                    @endif

                    @if (!$collab)
                        <p class="mt-4 text-base text-gray-700">This request is no longer active.</p>
                    @elseif ($collab->isPending())
                        <div x-data="{ declining: false }" class="mt-4">
                            <div class="flex flex-wrap gap-3">
                                <form action="{{ route('collabs.accept', $collab) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-primary">Accept request</button>
                                </form>
                                <button type="button" x-show="!declining" @click="declining = true" class="btn btn-secondary">Decline</button>
                            </div>
                            <form action="{{ route('collabs.reject', $collab) }}" method="POST" x-show="declining" x-cloak class="mt-4 space-y-3">
                                @csrf
                                <x-forms.field name="reject_reason" label="Reason for declining (optional)">
                                    <select name="reject_reason" id="reject_reason" class="field-input">
                                        <option value="">No reason</option>
                                        @foreach (\App\Models\Collab::REJECT_REASONS as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </x-forms.field>
                                <x-forms.field name="reject_note" label="Note (optional)">
                                    <textarea name="reject_note" id="reject_note" maxlength="300" rows="2" class="field-input"></textarea>
                                </x-forms.field>
                                <div class="flex gap-3">
                                    <button type="submit" class="btn btn-secondary">Confirm decline</button>
                                    <button type="button" @click="declining = false" class="btn btn-quiet">Back</button>
                                </div>
                            </form>
                        </div>
                    @elseif ($collab->isAccepted())
                        <div class="mt-4 space-y-3">
                            <p class="text-base font-semibold text-green-800"><i class="bi bi-check-circle" aria-hidden="true"></i> You are collaborating with {{ $message->sender->name }}.</p>
                            <div class="flex flex-wrap gap-2">
                                @if ($message->sender->whatsapp_link && $message->sender->contactsVisibleTo(auth()->user()))
                                    <x-people.contact-link :href="$message->sender->whatsapp_link" icon="bi-whatsapp" label="Message on WhatsApp" new-tab button :fill-row="false" />
                                @endif
                                @if ($senderBusiness)
                                    <a href="{{ route('businesses.show', $senderBusiness) }}" class="btn btn-secondary btn-sm">View their business</a>
                                @endif
                            </div>
                        </div>
                        <form action="{{ route('collabs.end', $collab) }}" method="POST" data-confirm="End this collaboration?" class="mt-3">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">End collaboration</button>
                        </form>
                    @elseif ($collab->isRejected())
                        <p class="mt-4 text-base font-semibold text-red-800">You declined this request.</p>
                    @elseif ($collab->isCancelled())
                        <p class="mt-4 text-base text-gray-700">The sender cancelled this request.</p>
                    @elseif ($collab->isEnded())
                        <p class="mt-4 text-base text-gray-700">This collaboration has ended.</p>
                    @endif
                </section>
            @endif
        </article>
    </div>
</x-app-layout>
