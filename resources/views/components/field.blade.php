@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null, 'id' => null])
@php($id = $id ?? 'field-'.str_replace(['[', ']', '.'], '-', $name))
<div class="mb-4">
    <label for="{{ $id }}" class="block text-sm font-medium text-zinc-800 dark:text-zinc-200">{{ $label }}</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        @error($name) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror
        @if ($help) aria-describedby="{{ $id }}-help" @endif
        {{ $attributes->merge(['class' => 'field-input']) }}>
    @if ($help)
        <p id="{{ $id }}-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $help }}</p>
    @endif
    @error($name)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
    @enderror
</div>
