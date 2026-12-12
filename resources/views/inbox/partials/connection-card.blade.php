{{-- --- One accepted connection, shown from the signed-in user's side ($partner is the other person) --- --}}
<article class="card flex h-full flex-col gap-4">
    <x-people.person-row :person="$partner" variant="connection">
        <p class="truncate text-sm text-gray-600">{{ $partner->major }}</p>
    </x-people.person-row>

    @if ($partner->businesses->first())
        <p class="text-base text-gray-800"><a href="{{ route('businesses.show', $partner->businesses->first()->slug) }}" class="text-link">{{ $partner->businesses->first()->name }}</a></p>
    @endif

    {{-- --- Connected people see each other's contact details (the accept screen says so) --- --}}
    <div class="mt-auto flex flex-wrap gap-2 border-t border-line pt-4">
        <x-people.contact-links :person="$partner" :email="$partner->contact_email" buttons />
    </div>
</article>
