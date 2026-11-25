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
    .campe-calendar-toolbar, .campe-calendar-toolbar nav, .campe-calendar-date, .campe-calendar-actions { display: flex; align-items: center; gap: .375rem; flex-wrap: wrap; }
    .campe-calendar-toolbar, .campe-calendar-date { justify-content: space-between; }
    .campe-calendar-toolbar { margin-bottom: .75rem; font-weight: 600; }
    .campe-calendar-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); min-width: 55rem; border: 1px solid currentColor; border-color: color-mix(in srgb, currentColor 14%, transparent); border-radius: .75rem; overflow: hidden; }
    .campe-calendar-weekday, .campe-calendar-day { padding: .5rem; border-inline-end: 1px solid color-mix(in srgb, currentColor 12%, transparent); border-bottom: 1px solid color-mix(in srgb, currentColor 12%, transparent); }
    .campe-calendar-weekday { background: color-mix(in srgb, currentColor 5%, transparent); font-weight: 600; text-align: center; }
    .campe-calendar-day { min-height: 7rem; font-size: .8125rem; }
    .campe-calendar-other-month { background: color-mix(in srgb, currentColor 4%, transparent); }
    .campe-calendar-date time { font-weight: 600; }
    .campe-calendar-date time[aria-current] { border-bottom: 2px solid currentColor; }
    .campe-calendar-target { outline: 2px dashed currentColor; outline-offset: -3px; }
    .campe-calendar-shift { display: grid; gap: .125rem; margin-block: .375rem; padding: .45rem; border-radius: .375rem; background: color-mix(in srgb, currentColor 6%, transparent); overflow-wrap: anywhere; }
    .campe-calendar-shift[draggable=true] { cursor: grab; }
    .campe-calendar-hours { font-variant-numeric: tabular-nums; font-weight: 600; }
    .campe-calendar-actions { margin-top: .25rem; }
    .campe-workforce-branch { display: grid; gap: .5rem; max-width: 32rem; }
    .campe-workforce-meta { font-size: .8125rem; }
    .campe-workforce-templates { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: .75rem; }
    .campe-workforce-template { display: grid; align-content: start; gap: .45rem; min-width: 0; padding: .9rem 1rem; border: 1px solid color-mix(in srgb, currentColor 14%, transparent); border-radius: .75rem; }
    .campe-workforce-template header, .campe-workforce-template footer { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; }
    .campe-workforce-template header { justify-content: space-between; }
    .campe-workforce-template h3, .campe-workforce-time { font-weight: 600; overflow-wrap: anywhere; }
    .campe-workforce-time { font-size: 1.125rem; font-variant-numeric: tabular-nums; }
    .campe-workforce-time small { font-size: .75rem; }
    .campe-workforce-template footer { margin-top: .25rem; }
    .campe-workforce-totals { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .625rem; margin-bottom: 1rem; }
    .campe-workforce-totals > div { padding: .65rem .85rem; border-radius: .625rem; background: color-mix(in srgb, currentColor 5%, transparent); }
    .campe-workforce-totals dt, .campe-workforce-employee label { font-size: .8125rem; }
    .campe-workforce-totals dd { margin-top: .1rem; font-size: 1.4rem; font-weight: 650; font-variant-numeric: tabular-nums; }
    .campe-workforce-toolbar { gap: .6rem 1rem; padding: .5rem 0; }
    .campe-workforce-toolbar h3 { flex: 1; min-width: 8rem; }
    .campe-workforce-employee { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem; }
    .campe-workforce-employee .fi-input-wrp { min-width: min(12rem, 100%); }
    .campe-analytics { display: grid; gap: 1rem; font-size: .875rem; }
    .campe-analytics-axis, .campe-analytics-steps li > div { display: flex; justify-content: space-between; gap: .75rem; }
    .campe-analytics-breakdowns h3 { font-weight: 650; }
    .campe-report-filters { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .85rem 1rem; }
    .campe-report-filters-analytics { max-width: 42rem; }
    .campe-report-field { display: grid; grid-template-rows: auto 1fr; gap: .375rem; min-width: 0; }
    .campe-report-field > label { font-size: .875rem; font-weight: 600; line-height: 1.35; }
    .campe-report-field > .fi-input-wrp, .campe-report-field .campe-branch-trigger { min-height: 2.875rem; }
    .campe-report-field .campe-branch-picker { width: 100%; }
    .campe-report-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .4rem 1rem; margin-top: 1rem; padding-top: .75rem; border-top: 1px solid color-mix(in srgb,currentColor 14%,transparent); font-size: .8125rem; line-height: 1.5; }
    @media (min-width: 1280px) {
        .campe-report-filters-sepay { grid-template-columns: minmax(0,1.65fr) repeat(3,minmax(0,1fr)); }
        .campe-report-filters-sepay.campe-report-filters-has-branch { grid-template-columns: minmax(0,1.65fr) minmax(0,1.5fr) repeat(3,minmax(0,1fr)); }
    }
    @media (max-width: 520px) { .campe-report-filters { grid-template-columns: minmax(0,1fr); } }
    .campe-analytics-kpis, .campe-analytics-bookings { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr)); gap: .65rem; }
    .campe-analytics-kpis > div, .campe-analytics-bookings > div { padding: .65rem .75rem; border-radius: .55rem; background: color-mix(in srgb, currentColor 4%, transparent); }
    .campe-analytics-kpis dt, .campe-analytics-bookings dt { font-size: .8125rem; }
    .campe-analytics-kpis dd, .campe-analytics-bookings dd { font-size: 1.25rem; font-weight: 650; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .campe-analytics-kpis small { color: inherit; opacity: .75; }
    .campe-analytics-columns, .campe-analytics-breakdowns { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: 1rem; }
    .campe-analytics-columns > *, .campe-analytics-breakdowns > * { min-width: 0; }
    .campe-analytics-breakdowns > section { padding-top: .65rem; border-top: 1px solid color-mix(in srgb, currentColor 12%, transparent); overflow-wrap: anywhere; }
    .campe-analytics-breakdowns h3 { margin-bottom: .4rem; }
    .campe-analytics-insight { margin-block: .5rem .75rem; }
    .campe-analytics-trend { display: grid; grid-template-columns: repeat(var(--days), minmax(0, 1fr)); gap: .18rem; height: 8rem; padding-bottom: .25rem; border-bottom: 1px solid color-mix(in srgb, currentColor 20%, transparent); }
    .campe-analytics-column { display: flex; align-items: end; justify-content: center; }
    .campe-analytics-column > span { display: block; width: min(100%, 1.7rem); height: var(--share); border-radius: .2rem .2rem 0 0; background: var(--primary-500, currentColor); }
    .campe-analytics-axis { font-size: .75rem; margin-top: .25rem; }
    .campe-analytics-details { margin-top: .75rem; }
    .campe-analytics-details summary { cursor: pointer; font-weight: 600; }
    .campe-analytics-steps { display: grid; gap: .45rem; margin-bottom: .75rem; }
    .campe-analytics-steps meter { width: 100%; height: .625rem; }
    .campe-sepay-admin { display: grid; gap: 1rem; }
    .campe-sepay-admin table { min-width: 46rem; }
    .campe-sepay-admin td small { display: block; max-width: 22rem; overflow-wrap: anywhere; }
    .campe-branch-picker { min-width: 0; width: min(100%, 26rem); }
    .campe-branch-trigger, .campe-branch-option { display: flex; align-items: center; width: 100%; min-width: 0; gap: .65rem; text-align: start; }
    .campe-branch-trigger { min-height: 2.75rem; padding: .35rem .65rem; border: 1px solid color-mix(in srgb, currentColor 18%, transparent); border-radius: .7rem; background: color-mix(in srgb, currentColor 2%, transparent); }
    .campe-branch-trigger:not(:disabled):hover, .campe-branch-option:hover { background: color-mix(in srgb, var(--primary-500) 10%, transparent); }
    .campe-branch-trigger:focus-visible, .campe-branch-option:focus-visible, .campe-branch-close:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }
    .campe-branch-icon { display: grid; place-items: center; width: 2rem; height: 2rem; flex: 0 0 auto; border-radius: .5rem; background: color-mix(in srgb, var(--primary-500) 12%, transparent); }
    .campe-branch-icon svg, .campe-branch-chevron, .campe-branch-close svg, .campe-branch-search svg { width: 1rem; height: 1rem; flex: 0 0 auto; }
    .campe-branch-copy { display: grid; flex: 1; min-width: 0; gap: .1rem; overflow-wrap: anywhere; }
    .campe-branch-copy strong { font-size: .875rem; font-weight: 650; }
    .campe-branch-copy small, .campe-branch-panel header p { font-size: .75rem; opacity: .75; }
    .campe-branch-dialog { position: fixed; inset: 0; margin: auto; width: min(92vw, 30rem); height: fit-content; max-height: 85dvh; border-radius: 1rem; color: var(--gray-950); background: white; box-shadow: 0 1rem 3rem rgb(0 0 0 / .22); }
    .campe-branch-dialog::backdrop { background: rgb(0 0 0 / .45); }
    .dark .campe-branch-dialog { color: var(--gray-50); background: var(--gray-900); }
    .campe-branch-panel { display: grid; padding: 1rem; gap: .75rem; }
    .campe-branch-panel header { display: flex; align-items: flex-start; justify-content: space-between; gap: .5rem; }
    .campe-branch-panel header h2 { font-size: 1.125rem; font-weight: 650; }
    .campe-branch-close { display: grid; place-items: center; width: 2.25rem; height: 2.25rem; border-radius: .4rem; }
    .campe-branch-search { display: flex; align-items: center; gap: .5rem; padding-inline: .65rem; border: 1px solid color-mix(in srgb, currentColor 20%, transparent); border-radius: .625rem; }
    .campe-branch-search:focus-within { outline: 2px solid var(--primary-500); }
    .campe-branch-search input { min-width: 0; width: 100%; height: 2.5rem; padding: 0; border: 0; background: transparent; outline: none; }
    .campe-branch-list { max-height: min(55dvh, 24rem); overflow: auto; overscroll-behavior: contain; padding: .2rem; }
    .campe-branch-list h3 { margin: .5rem .4rem .25rem; font-size: .75rem; font-weight: 650; opacity: .78; }
    .campe-branch-option { padding: .45rem .5rem; min-height: 2.75rem; border-radius: .5rem; }
    .campe-branch-option[aria-current="true"] { background: color-mix(in srgb, var(--primary-500) 15%, transparent); }
    .campe-branch-empty { padding: 1rem .5rem; font-size: .875rem; }
    .campe-filters > .campe-branch-picker { flex: 0 1 19rem; }
    @media (max-width: 640px) {
        .campe-branch-dialog { inset: auto 0 0; margin: 0; width: 100%; max-width: none; border-radius: 1rem 1rem 0 0; }
        .campe-branch-panel { padding-bottom: max(1rem, env(safe-area-inset-bottom)); }
    }
</style>
