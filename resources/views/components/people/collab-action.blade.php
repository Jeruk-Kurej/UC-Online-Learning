@props(['person', 'status', 'buttonLabel', 'connectedLabel', 'businesses', 'small' => false])

@if ($person)
    @if ($status === \App\Models\Collab::STATUS_ACCEPTED)
        <span class="badge badge-success text-sm"><i class="bi bi-person-check" aria-hidden="true"></i> {{ $connectedLabel }}</span>
    @elseif ($status === \App\Models\Collab::STATUS_PENDING)
        <span class="badge badge-warning text-sm"><i class="bi bi-clock-history" aria-hidden="true"></i> Collab request sent</span>
    @else
        <div x-data="{ open: {{ $errors->hasAny(['business_id', 'message']) ? 'true' : 'false' }} }" class="w-full max-w-sm">
            <button type="button" x-show="!open" @click="open = true" @class(['btn btn-primary', 'btn-sm' => $small])>
                <i class="bi bi-person-plus" aria-hidden="true"></i>
                {{ $buttonLabel }}
            </button>
            <form action="{{ route('collabs.store', $person) }}" method="POST" x-show="open" x-cloak class="space-y-3">
                @csrf
                @if ($businesses->isNotEmpty())
                    <x-forms.field name="business_id" label="Your business" required>
                        <select name="business_id" id="business_id" required class="field-input">
                            @foreach ($businesses as $business)
                                <option value="{{ $business->id }}" @selected(old('business_id') == $business->id)>{{ $business->name }}</option>
                            @endforeach
                        </select>
                    </x-forms.field>
                @endif
                <x-forms.field name="message" label="Message (optional)">
                    <textarea name="message" id="message" maxlength="300" rows="2" placeholder="Hi! I'd love to explore working together on..." class="field-input">{{ old('message') }}</textarea>
                </x-forms.field>
                <div class="flex gap-3">
                    <button type="submit" class="btn btn-primary btn-sm">Send request</button>
                    <button type="button" @click="open = false" class="btn btn-quiet btn-sm">Cancel</button>
                </div>
            </form>
        </div>
    @endif
@endif
