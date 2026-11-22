{{-- Styles for Campe's custom admin views (Filament does not compile app Tailwind classes). --}}
<style>
    .fi-sidebar-nav > .fi-sidebar-nav-groups { row-gap: .5rem; }
    .fi-sidebar-nav > .fi-sidebar-nav-groups > .fi-sidebar-group > .fi-sidebar-group-btn {
        min-height: 2.5rem;
        padding: .25rem .5rem;
        gap: .5rem;
        border-radius: .5rem;
    }
    .fi-sidebar-nav .fi-sidebar-group-label { font-weight: 600; color: var(--gray-700); }
    .fi-sidebar-nav .fi-sidebar-group-btn:hover { background: var(--gray-100); }
    .fi-sidebar-nav .fi-sidebar-group.fi-active > .fi-sidebar-group-btn { background: var(--primary-50); }
    .fi-sidebar-nav .fi-sidebar-group.fi-active > .fi-sidebar-group-btn .fi-sidebar-group-label { color: var(--primary-800); }
    .fi-sidebar-nav .fi-sidebar-group-items { row-gap: .125rem; }
    .dark .fi-sidebar-nav .fi-sidebar-group-label { color: var(--gray-200); }
    .dark .fi-sidebar-nav .fi-sidebar-group-btn:hover { background: var(--gray-800); }
    .dark .fi-sidebar-nav .fi-sidebar-group.fi-active > .fi-sidebar-group-btn { background: var(--primary-950); }
    .dark .fi-sidebar-nav .fi-sidebar-group.fi-active > .fi-sidebar-group-btn .fi-sidebar-group-label { color: var(--primary-200); }
    .campe-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .campe-table th { padding: .5rem 1rem .5rem 0; text-align: left; font-weight: 500; color: rgb(107 114 128); border-bottom: 1px solid rgb(229 231 235); white-space: nowrap; }
    .campe-table td { padding: .625rem 1rem .625rem 0; border-bottom: 1px solid rgb(243 244 246); vertical-align: middle; }
    .campe-table tr:last-child td { border-bottom: 0; }
    .campe-table .num { text-align: right; font-variant-numeric: tabular-nums; }
    .campe-table .strong { font-weight: 600; }
    .campe-scroll { overflow-x: auto; }
    .campe-list-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .5rem 0; border-bottom: 1px solid rgb(243 244 246); }
    .campe-list-row:last-child { border-bottom: 0; }
    .campe-muted { font-size: .75rem; color: rgb(107 114 128); }
    .campe-stat-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); }
    .campe-stat-value { margin-top: .25rem; font-size: 1.5rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .campe-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem; }
    .campe-filters label { display: grid; gap: .25rem; font-size: .875rem; font-weight: 500; }
    .dark .campe-table th, .dark .campe-table td, .dark .campe-list-row { border-color: rgb(255 255 255 / .08); }
</style>
