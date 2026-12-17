{{-- --- Business page top: breadcrumbs, logo, type and mode badges, edit and collab buttons --- --}}
<x-ui.breadcrumbs class="mb-6" :href="route('businesses.index', ['view' => 'entrepreneur'])" :current="$business->name" />

<x-business.profile-heading :name="$business->name" :logo-url="$business->logo_url">
    <x-slot:badges>
        <span class="badge badge-info">Business</span>
        <x-business.mode-badge :mode="$business->offering_mode" />
    </x-slot:badges>

    <x-slot:actions>
        @auth
            <div class="flex flex-wrap items-center gap-2">
                @if ($canManageBusiness)
                    <a href="{{ route('businesses.edit', $business) }}" class="btn btn-secondary">
                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                        Edit business
                    </a>
                @endif

                <x-people.collab-action :person="$collabPerson" :status="$collabStatus" :businesses="$collabBusinesses" button-label="Collab with the owner" connected-label="Collaborating with the owner" />
            </div>
        @endauth
    </x-slot:actions>
</x-business.profile-heading>
