@php($manager = $currentRole?->atLeast(\App\Enums\Role::Manager))
<nav aria-label="Form" class="mb-6 flex flex-wrap gap-1 text-sm">
    @foreach (array_filter([
        ['Publish and share', route('forms.show', [$workspace->slug, $form->id]), request()->routeIs('forms.show')],
        ['Builder', route('forms.edit', [$workspace->slug, $form->id]), request()->routeIs('forms.edit')],
        ['Preview', route('forms.preview', [$workspace->slug, $form->id]), request()->routeIs('forms.preview')],
        $manager ? ['Responses', route('forms.responses', [$workspace->slug, $form->id]), request()->routeIs('forms.responses', 'responses.*')] : null,
        $manager ? ['Settings', route('forms.settings', [$workspace->slug, $form->id]), request()->routeIs('forms.settings')] : null,
        $manager ? ['Webhooks', route('forms.webhooks', [$workspace->slug, $form->id]), request()->routeIs('forms.webhooks')] : null,
    ]) as [$label, $href, $active])
        <a href="{{ $href }}" class="rounded px-3 py-2 {{ $active ? 'bg-zinc-200 font-semibold dark:bg-zinc-700' : 'hover:bg-zinc-100 dark:hover:bg-zinc-800' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
