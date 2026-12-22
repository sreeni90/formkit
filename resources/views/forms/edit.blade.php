<x-layouts.app :title="$form->title">
    @include('forms._tabs')
    <livewire:forms.editor :workspace-id="$workspace->id" :form-id="$form->id" />
</x-layouts.app>
