{{-- Choose a student on roll, grouped by class: $options is class => [student ulid => name] from StudentPicker::options(). --}}
@props(['options', 'name' => 'student', 'bag' => 'default', 'label' => 'Student'])

@php($id = $bag.'-'.$name)
<div class="flex flex-col gap-1.5">
    <label for="{{ $id }}" class="text-sm font-semibold">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" class="field" required>
        <option value="">Choose a student</option>
        @foreach ($options as $class => $students)
            <optgroup label="{{ $class }}">
                @foreach ($students as $ulid => $studentName)<option value="{{ $ulid }}" @selected(old($name) === $ulid)>{{ $studentName }}</option>@endforeach
            </optgroup>
        @endforeach
    </select>
    @error($name, $bag)<p class="m-0 text-[13px] font-medium text-danger">{{ $message }}</p>@enderror
</div>
