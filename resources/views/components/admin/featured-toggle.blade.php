@props(['action', 'visible', 'featured', 'buttonOnly' => false])

@if ($buttonOnly)
    <x-admin.featured-button type="button" :visible="$visible" :featured="$featured" data-testimony-featured-toggle="{{ $action }}" {{ $attributes }} />
@else
    <form action="{{ $action }}" method="POST" {{ $attributes }}>
        @csrf
        <x-admin.featured-button :visible="$visible" :featured="$featured" />
    </form>
@endif
