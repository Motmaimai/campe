@props([
    'options' => [],
    'model',
    'value' => null,
    'live' => true,
    'locked' => false,
    'allowEmpty' => false,
    'emptyLabel' => 'Chọn chi nhánh',
    'id' => null,
    'hint' => null,
    'guardScope' => false,
])

@php
    $options = collect($options)->all();
    $provinces = \App\Support\BranchScope::pickerProvinces(auth()->user(), array_keys($options));
    $rows = collect($options)->map(fn ($name, $key) => [
        'key' => (string) $key,
        'name' => (string) $name,
        'province' => $provinces[$key] ?? '',
        'branch' => ctype_digit((string) $key),
    ])->values()->all();
    if ($allowEmpty && ! array_key_exists('', $options)) {
        array_unshift($rows, ['key' => '', 'name' => $emptyLabel, 'province' => '', 'branch' => false]);
    }
    $initial = $options[$value ?? ''] ?? $emptyLabel;
@endphp

<div {{ $attributes->class('campe-branch-picker') }}
     x-data="{
        state: $wire.$entangle(@js($model), @js($live)),
        rows: @js($rows), storageKey: @js('campe.admin.branches.'.auth()->id()),
        query: '', recentKeys: [], open: false, guardScope: @js($guardScope),
        normalize(value) {
            return String(value).toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/g, 'd').trim();
        },
        get results() {
            const term = this.normalize(this.query);
            return this.rows.filter(row => this.normalize(row.name + ' ' + row.province).includes(term));
        },
        get recent() {
            if (this.query.trim()) return [];
            return this.recentKeys.map(key => this.rows.find(row => row.key === key && row.branch)).filter(Boolean);
        },
        get remaining() {
            const recent = this.recent.map(row => row.key);
            return this.results.filter(row => !recent.includes(row.key));
        },
        get selected() {
            return this.rows.find(row => row.key === String(this.state ?? ''));
        },
        show() {
            this.query = '';
            try {
                const stored = JSON.parse(localStorage.getItem(this.storageKey) || '[]');
                this.recentKeys = Array.isArray(stored) ? stored.slice(0, 4) : [];
            } catch {}
            this.$refs.dialog.showModal();
            this.open = true;
        },
        pick(row) {
            if (!row) return;
            if (this.guardScope && row.key !== String(this.state ?? '') && typeof window.jsMd5 === 'function'
                && window.jsMd5(JSON.stringify($wire.data).replace(/\\/g, '')) !== $wire.savedDataHash
                && !window.confirm('Bạn có thay đổi chưa lưu. Tiếp tục đổi phạm vi?')) return;
            this.state = row.key === '' ? null : (row.branch ? Number(row.key) : row.key);
            if (row.branch) {
                this.recentKeys = [row.key, ...this.recentKeys.filter(key => key !== row.key)].slice(0, 4);
                try { localStorage.setItem(this.storageKey, JSON.stringify(this.recentKeys)); } catch {}
            }
            this.$refs.dialog.close();
        }
     }">
    <button type="button" @if ($id) id="{{ $id }}" @endif @disabled($locked)
            aria-haspopup="dialog" :aria-expanded="open.toString()" x-on:click="show()"
            class="campe-branch-trigger">
        <span class="campe-branch-icon"><x-heroicon-o-building-storefront /></span>
        <span class="campe-branch-copy">
            <strong x-text="selected?.name || @js($emptyLabel)">{{ $initial }}</strong>
            <small x-show="selected?.province" x-text="selected?.province">{{ $provinces[$value ?? ''] ?? '' }}</small>
            @if ($hint)<small>{{ $hint }}</small>@endif
        </span>
        @unless ($locked)
            <x-heroicon-o-chevron-up-down class="campe-branch-chevron" />
        @endunless
    </button>

    @unless ($locked)
        <dialog x-ref="dialog" class="campe-branch-dialog" aria-label="Chọn chi nhánh"
                x-on:close="open = false" x-on:click.self="$el.close()">
            <div class="campe-branch-panel">
                <header>
                    <div><h2>Chọn chi nhánh</h2><p>Tìm theo tên hoặc tỉnh/thành</p></div>
                    <button type="button" class="campe-branch-close" aria-label="Đóng" x-on:click="$refs.dialog.close()"><x-heroicon-o-x-mark /></button>
                </header>
                <div class="campe-branch-search">
                    <x-heroicon-o-magnifying-glass />
                    <input type="search" autofocus placeholder="Tìm chi nhánh…" aria-label="Tìm theo tên hoặc tỉnh/thành"
                           x-model="query" x-on:keydown.enter.prevent="pick(results[0])"
                           x-on:keydown.arrow-down.prevent="$refs.branchList.querySelector('button')?.focus()">
                </div>
                <div class="campe-branch-list" x-ref="branchList">
                    <template x-for="group in [{ title: 'Dùng gần đây', rows: recent }, { title: 'Chi nhánh', rows: remaining }]" :key="group.title">
                        <section x-show="group.rows.length">
                            <h3 x-text="group.title"></h3>
                            <template x-for="row in group.rows" :key="row.key">
                                <button type="button" class="campe-branch-option"
                                        :aria-current="String(state ?? '') === row.key ? 'true' : null" x-on:click="pick(row)">
                                    <span class="campe-branch-icon"><x-heroicon-o-map-pin /></span>
                                    <span class="campe-branch-copy"><strong x-text="row.name"></strong><small x-show="row.province" x-text="row.province"></small></span>
                                    <x-heroicon-o-check class="campe-branch-chevron" x-show="String(state ?? '') === row.key" />
                                </button>
                            </template>
                        </section>
                    </template>
                    <p class="campe-branch-empty" x-show="!results.length" role="status">Không tìm thấy chi nhánh phù hợp.</p>
                </div>
            </div>
        </dialog>
    @endunless
</div>
