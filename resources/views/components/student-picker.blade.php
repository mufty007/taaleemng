{{-- Type a name or admission number; the list suggests "GFA/2024/015 · Name · Class". --}}
@props(['options', 'name' => 'student', 'bag' => 'default', 'label' => 'Student'])

<x-field :label="$label" :name="$name" :bag="$bag" list="{{ $name }}-options" placeholder="Type a name or admission number" autocomplete="off" required />
<datalist id="{{ $name }}-options">
    @foreach ($options as $admissionNo => $description)
        <option value="{{ $admissionNo }} · {{ $description }}"></option>
    @endforeach
</datalist>
