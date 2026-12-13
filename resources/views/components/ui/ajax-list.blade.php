@props(['id', 'action', 'directory' => false])

<form x-ref="filterForm" action="{{ $action }}" method="GET" @class(['card mb-6 space-y-3' => !$directory]) @submit.prevent="updateList()" @ajax-pagination.window="paginate($event.detail.url)">
    {{ $slot }}
</form>

@if ($directory)
    <div class="page">
        <div id="{{ $id }}" x-ref="container" class="min-h-[24rem] transition-opacity" :class="{ 'pointer-events-none opacity-60': isLoading }" aria-live="polite">
            {{ $results }}
        </div>
    </div>
@else
    <div id="{{ $id }}" x-ref="container" :class="{ 'pointer-events-none opacity-50': isSubmitting }" aria-live="polite">
        {{ $results }}
    </div>
@endif
