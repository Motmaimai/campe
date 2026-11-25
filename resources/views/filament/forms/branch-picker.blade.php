<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament.branch-picker
        :id="$getId()"
        :options="$getOptions()"
        :model="$getStatePath()"
        :value="$getState()"
        :live="in_array('live', $field->getStateBindingModifiers())"
        :locked="$isDisabled()"
        :empty-label="$getPlaceholder() ?: 'Chọn chi nhánh'"
        :allow-empty="! $isRequired() && $field->canSelectPlaceholder()"
        :guard-scope="$guardScope ?? false"
    />
</x-dynamic-component>
