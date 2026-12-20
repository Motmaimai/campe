{{--
    Custom dropdown. Options: list of ['value' => , 'label' => , 'group' => ?, 'hint' => ?].
    Plain forms: pass `name`. Livewire: pass wire:model / wire:model.live (bound via x-modelable).
    variant="search": label inside the box (search bars). variant="field": standard form field.
    variant="compact": borderless filter/toolbar control (label read by screen readers only).
    hideLabel: keep the label for screen readers only. buttonClass: extra classes for the trigger.
    align="right": open the menu from the right edge. Listen to `@picked` for the chosen value.
--}}
@props([
    'name' => null,
    'label',
    'options' => [],
    'value' => '',
    'placeholder' => '',
    'searchable' => false,
    'searchPlaceholder' => __('Tìm…'),
    'icon' => null,
    'variant' => 'field',
    'emptyText' => __('Không có kết quả phù hợp'),
    'hideLabel' => false,
    'buttonClass' => '',
    'align' => 'left',
    'menuClass' => '',
])
@php
    $search = $variant === 'search';
    $compact = $variant === 'compact';
    $hideLabel = $hideLabel || $compact;
@endphp
<div
    x-data="campeSelect(@js(['options' => array_values($options), 'value' => (string) $value, 'placeholder' => $placeholder, 'searchable' => (bool) $searchable]))"
    x-modelable="value"
    {{ $attributes->whereStartsWith('wire:model') }}
    @click.outside="close()"
    @keydown.escape.prevent.stop="close(true)"
    {{ $attributes->whereDoesntStartWith('wire:model')->class(['relative']) }}
>
    @if ($name)
        <input type="hidden" name="{{ $name }}" :value="value">
    @endif

    @unless ($search)
        <span :id="$id('label')" @class(['sr-only' => $hideLabel, 'field-label' => ! $hideLabel])>{{ $label }}</span>
    @endunless

    <button type="button" x-ref="button"
        role="combobox" aria-haspopup="listbox" :aria-expanded="open.toString()" :aria-controls="$id('list')"
        @if ($search) aria-label="{{ $label }}" @else :aria-labelledby="$id('label')" @endif
        @click="toggle()"
        @keydown.arrow-down.prevent="open ? move(1) : show()"
        @keydown.arrow-up.prevent="open ? move(-1) : show()"
        @keydown="typeahead($event)"
        @class([
            'group flex w-full items-center gap-3 text-left transition',
            'rounded-xl px-4 py-2.5 hover:bg-forest-50 focus-visible:bg-forest-50' => $search,
            'field-input justify-between pr-3' => ! $search && ! $compact,
            'h-10 rounded-md bg-ivory-100 pr-2.5 pl-3 text-sm font-medium text-forest-950 hover:bg-ivory-200/70 focus-visible:ring-2 focus-visible:ring-forest-700/30 focus-visible:outline-none' => $compact,
            $buttonClass,
        ])
        :class="open && '{{ $search ? 'bg-forest-50' : ($compact ? 'ring-2 ring-forest-700/30' : 'border-forest-600 ring-4 ring-forest-600/15') }}'">
        @if ($icon)
            <x-dynamic-component :component="$icon" class="h-5 w-5 shrink-0 text-ember-500" aria-hidden="true" />
        @endif
        <span class="min-w-0 flex-1">
            @if ($search)
                <span class="block text-[0.7rem] font-semibold tracking-wide text-forest-900/55 uppercase">{{ $label }}</span>
            @endif
            <span class="block truncate" :class="selected ? 'text-forest-950 {{ $search ? 'font-semibold' : '' }}' : 'text-forest-900/45'"
                  x-text="selected ? selected.label : placeholder">{{ $placeholder }}</span>
        </span>
        <x-heroicon-m-chevron-down class="h-4 w-4 shrink-0 text-forest-900/50 transition-transform" ::class="open && 'rotate-180'" aria-hidden="true" />
    </button>

    <div x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100" x-transition:leave-end="opacity-0"
         @class(['absolute z-[70] mt-2 w-full overflow-hidden rounded-2xl border border-forest-900/10 bg-white shadow-(--shadow-lift)', 'right-0' => $align === 'right', 'left-0' => $align !== 'right', $menuClass ?: 'min-w-[17rem]'])>
        @if ($searchable)
            <div class="border-b border-forest-900/8 p-2">
                <label class="relative block">
                    <span class="sr-only">{{ $searchPlaceholder }}</span>
                    <x-heroicon-m-magnifying-glass class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-forest-900/40" aria-hidden="true" />
                    <input x-ref="search" type="text" x-model="query" @input="active = 0" placeholder="{{ $searchPlaceholder }}" autocomplete="off"
                           role="searchbox" :aria-controls="$id('list')" :aria-activedescendant="filtered.length ? optionId(active) : null"
                           @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                           @keydown.enter.prevent="chooseActive()" @keydown.tab="close()"
                           class="w-full rounded-lg border-0 bg-ivory-100 py-2 pr-3 pl-9 text-sm focus:ring-2 focus:ring-forest-600/30 focus:outline-none">
                </label>
            </div>
        @endif

        <ul x-ref="listbox" :id="$id('list')" role="listbox" tabindex="-1"
            :aria-activedescendant="filtered.length ? optionId(active) : null"
            @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
            @keydown.home.prevent="edge(false)" @keydown.end.prevent="edge(true)"
            @keydown.enter.prevent="chooseActive()" @keydown.space.prevent="chooseActive()"
            @keydown.tab="close()" @keydown="typeahead($event)"
            class="max-h-96 overflow-y-auto overscroll-contain p-1.5 focus:outline-none">
            <template x-for="group in groups" :key="group.name">
                <li role="presentation">
                    <p x-show="group.name" x-text="group.name" class="px-3 pt-3 pb-1 text-[0.7rem] font-semibold tracking-wide text-ember-600 uppercase"></p>
                    <ul role="group" :aria-label="group.name || null">
                        <template x-for="item in group.items" :key="item.option.value">
                            <li role="option" :id="optionId(item.index)" :aria-selected="(isSelected(item.option.value)).toString()"
                                @click="choose(item.option)" @mousemove="active = item.index"
                                class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm"
                                :class="active === item.index ? 'bg-forest-50 text-forest-950' : 'text-forest-900'">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate" :class="isSelected(item.option.value) && 'font-semibold'" x-text="item.option.label"></span>
                                    <span x-show="item.option.hint" x-text="item.option.hint" class="block truncate text-xs text-forest-900/55"></span>
                                </span>
                                <x-heroicon-m-check x-show="isSelected(item.option.value)" class="h-4 w-4 shrink-0 text-forest-700" aria-hidden="true" />
                            </li>
                        </template>
                    </ul>
                </li>
            </template>
            <li x-show="filtered.length === 0" class="px-3 py-6 text-center text-sm text-forest-900/55" role="presentation">{{ $emptyText }}</li>
        </ul>
    </div>
</div>
