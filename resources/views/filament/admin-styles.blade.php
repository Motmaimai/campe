{{-- Styles for Campe's custom admin views (Filament does not compile app Tailwind classes). --}}
<style>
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
