@once
<style>
.campe-detail { --detail-border: var(--gray-200); --detail-bg: white; --detail-subtle: var(--gray-50); --detail-muted: var(--gray-600); display:grid; gap:1rem; min-width:0; container-type:inline-size; }
.dark .campe-detail { --detail-border: var(--gray-700); --detail-bg: var(--gray-900); --detail-subtle: var(--gray-800); --detail-muted: var(--gray-300); }
.campe-detail :is(.detail-meta,.detail-layout,.detail-stack,.detail-stats,.detail-fields) { display:grid; gap:1rem; min-width:0; align-content:start; }
.campe-detail .detail-meta { display:flex; flex-wrap:wrap; align-items:center; gap:.5rem .875rem; color:var(--detail-muted); font-size:.875rem; }
.campe-detail .detail-stats, .campe-detail .detail-fields { grid-template-columns:repeat(2,minmax(0,1fr)); }
.campe-detail .detail-stats > div { background:var(--detail-bg); border:1px solid var(--detail-border); padding:1rem; border-radius:.875rem; }
.campe-detail :is(dt,.detail-muted) { color:var(--detail-muted); font-size:.8125rem; }
.campe-detail dd { font-weight:550; overflow-wrap:anywhere; }
.campe-detail .detail-stats dd { margin-top:.35rem; font-size:clamp(1rem,2vw,1.4rem); font-variant-numeric:tabular-nums; }
.campe-detail .detail-scroll { overflow-x:auto; }
.campe-detail table { width:100%; border-collapse:collapse; font-size:.875rem; }
.campe-detail :is(th,td) { text-align:left; vertical-align:top; padding:.65rem .5rem; border-bottom:1px solid var(--detail-border); }
.campe-detail th { background:var(--detail-subtle); color:var(--detail-muted); white-space:nowrap; }
.campe-detail .detail-number { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
.campe-detail .detail-product { display:flex; gap:.65rem; min-width:11rem; }
.campe-detail .detail-product img { width:2.5rem; height:2.5rem; border-radius:.5rem; object-fit:cover; }
.campe-detail .detail-timeline { border-inline-start:1px solid var(--detail-border); margin-inline-start:.35rem; }
.campe-detail .detail-timeline li { position:relative; padding-inline-start:1rem; padding-bottom:.875rem; }
.campe-detail .detail-timeline li::before { content:''; position:absolute; inset-inline-start:-.27rem; top:.4rem; width:.48rem; height:.48rem; border-radius:50%; background:var(--primary-500); }
.campe-detail .detail-list > li { padding:.65rem 0; border-bottom:1px solid var(--detail-border); overflow-wrap:anywhere; }
.campe-detail a { text-decoration:underline; text-underline-offset:.18em; }
.campe-detail .detail-copy { display:inline-flex; vertical-align:middle; cursor:pointer; padding:.25rem; border-radius:.25rem; }
.campe-detail .detail-copy svg { width:1rem; height:1rem; }
.campe-detail :is(a,button,.detail-scroll):focus-visible { outline:2px solid var(--primary-500); outline-offset:2px; }
.campe-detail .detail-note { white-space:pre-wrap; overflow-wrap:anywhere; }
.campe-detail .detail-stats [data-due] { border-inline-start:3px solid var(--warning-500); }
@container (min-width: 56rem) {
    .campe-detail .detail-layout { grid-template-columns:minmax(0,2fr) minmax(0,1fr); }
    .campe-detail .detail-stats { grid-template-columns:repeat(4,minmax(0,1fr)); }
}
@container (max-width: 22rem) {
    .campe-detail .detail-fields { grid-template-columns:minmax(0,1fr); }
}
</style>
@endonce
