<x-app-layout>
    @section('title', $company ? 'Edit work profile' : 'Add a work profile')

    @push('styles')
        @vite('resources/css/vendor/tom-select.css')
    @endpush

    <div class="mx-auto max-w-3xl space-y-6">
        <x-ui.page-header :title="$company ? 'Edit work profile' : 'Add a work profile'" :subtitle="$company ? $company->name : 'Show where you work and what you do there. You do not need to own the company.'" />

        <form method="POST" action="{{ $company ? route('intrapreneurs.update', $company) : route('intrapreneurs.store') }}" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @if ($company)
                @method('PUT')
            @endif

            <x-forms.section title="Your job">
                @include('work-profiles.partials.fields')

                @if ($company)
                    <x-forms.removable-image class="md:col-span-2" label="Company logo" name="logo_url" delete-name="delete_logo" :url="$company->logo_url" :has-image="$company->has_logo" :initial="$company->initial" noun="Logo" hint="JPG, PNG or WEBP, up to 5 MB.">
                        @error('logo_url')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </x-forms.removable-image>
                @else
                    <x-forms.file-drop class="md:col-span-2" label="Company logo (optional)" name="logo_url" accept="image/*" prompt="Choose a logo or drop it here" formats="JPG, PNG or WEBP, up to 5 MB">
                        <x-slot:selection>
                            <x-forms.picked-image label="Selected logo" />
                        </x-slot:selection>
                        @error('logo_url')
                            <p class="field-error">{{ $message }}</p>
                        @enderror
                    </x-forms.file-drop>
                @endif

                <x-forms.field name="job_description" label="What you do" required class="md:col-span-2">
                    <textarea name="job_description" id="job_description" rows="5" required class="field-input @error('job_description') !border-red-700 @enderror" placeholder="Describe your role, your daily work and what you have contributed.">{{ old('job_description', $company?->job_description) }}</textarea>
                </x-forms.field>
            </x-forms.section>

            @if (!$company && auth()->user()->isAdmin())
                <x-forms.section title="Owner">
                    <x-forms.field name="user_id" label="Student" required class="md:col-span-2">
                        <select name="user_id" id="user_id" data-tom-select="Choose the student" required class="block w-full">
                            <option value="">Choose the student</option>
                            @foreach ($owners as $ownerUser)
                                <option value="{{ $ownerUser->id }}" {{ old('user_id') == $ownerUser->id ? 'selected' : '' }}>{{ $ownerUser->name }} ({{ $ownerUser->email }})</option>
                            @endforeach
                        </select>
                    </x-forms.field>
                </x-forms.section>
            @endif

            <x-forms.actions>
                <a href="{{ $cancelUrl }}" class="btn btn-secondary">Cancel</a>
                @if ($company)
                    <button type="button" data-confirm-submit="delete-work-profile-form" data-confirm-message="Delete the work profile at {{ $company->name }}? This cannot be undone." class="btn btn-danger">Delete work profile</button>
                    <button type="submit" class="btn btn-primary">Save changes</button>
                @else
                    <button type="submit" class="btn btn-primary">Add work profile</button>
                @endif
            </x-forms.actions>
        </form>

        @if ($company)
            <form id="delete-work-profile-form" action="{{ route('intrapreneurs.destroy', $company) }}" method="POST" class="hidden">
                @csrf
                @method('DELETE')
            </form>
        @endif
    </div>
</x-app-layout>
