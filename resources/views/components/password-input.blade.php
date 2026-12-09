{{-- A password box with a button that shows or hides what was typed. --}}
@props(['id', 'name' => 'password', 'autocomplete' => 'current-password'])

<div x-data="{ show: false }" class="relative">
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        :type="show ? 'text' : 'password'"
        type="password"
        autocomplete="{{ $autocomplete }}"
        {{ $attributes->class(['field pr-12']) }}
    >
    <button type="button" @click="show = ! show" class="absolute top-1/2 right-2 grid size-9 -translate-y-1/2 place-items-center rounded-lg text-muted hover:text-ink" :aria-label="show ? 'Hide password' : 'Show password'" aria-label="Show password" aria-controls="{{ $id }}">
        <x-lucide-eye class="size-[18px]" x-show="! show" aria-hidden="true" />
        <x-lucide-eye-off class="size-[18px]" x-show="show" x-cloak aria-hidden="true" />
    </button>
</div>
