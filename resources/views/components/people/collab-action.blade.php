@props(['person', 'status', 'buttonLabel', 'connectedLabel', 'small' => false])

@if ($person)
    @if ($status === \App\Models\Collab::STATUS_ACCEPTED)
        <span class="badge badge-success text-sm"><i class="bi bi-person-check" aria-hidden="true"></i> {{ $connectedLabel }}</span>
    @elseif ($status === \App\Models\Collab::STATUS_PENDING)
        <span class="badge badge-warning text-sm"><i class="bi bi-clock-history" aria-hidden="true"></i> Collab request sent</span>
    @else
        <form action="{{ route('collabs.store', $person) }}" method="POST">
            @csrf
            <button type="submit" @class(['btn btn-primary', 'btn-sm' => $small])>
                <i class="bi bi-person-plus" aria-hidden="true"></i>
                {{ $buttonLabel }}
            </button>
        </form>
    @endif
@endif
