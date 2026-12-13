@props(['person', 'status', 'buttonLabel', 'connectedLabel', 'small' => false])

@if ($person)
    @if ($status === \App\Models\Collab::STATUS_ACCEPTED)
        <span class="badge badge-success text-sm"><i class="bi bi-person-check" aria-hidden="true"></i> {{ $connectedLabel }}</span>
    @elseif ($status === \App\Models\Collab::STATUS_PENDING)
        <span class="badge badge-warning text-sm"><i class="bi bi-clock-history" aria-hidden="true"></i> Collab request sent</span>
    @elseif (auth()->user()->businesses->isEmpty())
        <p class="text-sm text-gray-600">Add your business to your profile to send a collab request.</p>
    @else
        <form action="{{ route('collabs.store', $person) }}" method="POST" class="space-y-2">
            @csrf
            <label class="block text-sm text-gray-700">Your business
                <select name="business_id" required class="mt-1 block w-full rounded-md border-line text-sm">
                    @foreach (auth()->user()->businesses as $business)
                        <option value="{{ $business->id }}">{{ $business->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm text-gray-700">Message (optional)
                <textarea name="message" maxlength="300" rows="2" placeholder="Hi! I'd love to explore working together on..." class="mt-1 block w-full rounded-md border-line text-sm"></textarea>
            </label>
            <button type="submit" @class(['btn btn-primary', 'btn-sm' => $small])>
                <i class="bi bi-person-plus" aria-hidden="true"></i>
                {{ $buttonLabel }}
            </button>
        </form>
    @endif
@endif
