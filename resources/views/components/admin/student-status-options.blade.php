@props(['selected'])

@foreach (\App\Support\StudentStatus::LABELS as $value => $label)
    <option value="{{ $value }}" @selected($selected === $value)>{{ $label }}</option>
@endforeach
