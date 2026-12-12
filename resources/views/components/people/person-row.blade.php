@if ($variant === 'byline')
    <span class="{{ $rowClass }}">
        <x-ui.thumb :src="$photo" :name="$person->name" :size="$size" round :class="$textSize" />
        <span class="min-w-0 truncate text-sm font-semibold text-brand-700">by {{ $person->name }} &raquo;</span>
    </span>
@else
    <div class="{{ $rowClass }}">
        <x-ui.thumb :src="$photo" :name="$person->name" :size="$size" round :class="$textSize" />
        <div @class([
            'min-w-0',
            'flex-1' => in_array($variant, ['profile', 'testimony']),
        ])>
            @if ($variant === 'admin')
                <p class="truncate font-semibold text-gray-900">{{ $person->name }}</p>
            @else
                <a @if ($variant === 'profile') id="person-{{ $person->id }}" @endif href="{{ route('users.show', $person) }}" @class([
                    'block',
                    'truncate' => $variant !== 'inbox',
                    'text-lg font-semibold text-brand-900 hover:underline',
                ])>{{ $person->name }}</a>
            @endif
            {{ $slot }}
        </div>
    </div>
@endif
