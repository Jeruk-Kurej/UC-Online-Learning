{{-- --- One accepted connection, shown from the signed-in user's side ($partner is the other person) --- --}}
<article class="card flex h-full flex-col gap-4">
    <x-people.person-row :person="$partner" variant="connection">
        <p class="truncate text-sm text-gray-600">{{ $partner->major }}</p>
    </x-people.person-row>

    @if ($partner->businesses->first())
        <p class="text-base text-gray-800"><a href="{{ route('businesses.show', $partner->businesses->first()->slug) }}" class="text-link">{{ $partner->businesses->first()->name }}</a></p>
    @endif

    {{-- --- Contacts follow what the partner chose to share --- --}}
    <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-line pt-4">
        @if ($partner->contactsVisibleTo(auth()->user()))
            <x-people.contact-links :person="$partner" :email="$partner->contact_email" buttons />
        @else
            <p class="text-sm text-gray-600"><i class="bi bi-lock" aria-hidden="true"></i> Contact details are private.</p>
        @endif
        <form action="{{ route('collabs.end', $conn) }}" method="POST" data-confirm="End this collaboration?" class="ml-auto">
            @csrf
            <button type="submit" class="btn btn-secondary btn-sm">End collaboration</button>
        </form>
    </div>
</article>
