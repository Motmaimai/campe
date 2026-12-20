import * as maplibregl from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
// MapLibre locates its worker next to its own module; once bundled we must point it at the emitted chunk.
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url';
import { vietnameseStyle } from './vietnamese.js';

maplibregl.setWorkerUrl(workerUrl);

/**
 * Raster fallback, used only when no vector style URL is configured. Raster tiles
 * have their labels baked in, so they cannot be shown in Vietnamese (docs/MAPS.md).
 */
function rasterStyle({ tileUrl, attribution }) {
    return {
        version: 8,
        sources: {
            base: { type: 'raster', tiles: [tileUrl], tileSize: 256, attribution, maxzoom: 19 },
        },
        layers: [{ id: 'base', type: 'raster', source: 'base' }],
    };
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

/**
 * @param {HTMLElement} el
 * @param {{markers: Array<{lat:number,lng:number,title:string,subtitle?:string,url?:string}>, zoom?:number, interactive?:boolean}} config
 */
export function mountMap(el, config) {
    const markers = (config.markers || []).filter((m) => Number.isFinite(m.lat) && Number.isFinite(m.lng));
    const center = markers.length ? [markers[0].lng, markers[0].lat] : [106.0, 16.0]; // Vietnam

    const map = new maplibregl.Map({
        container: el,
        center,
        zoom: markers.length === 1 ? (config.zoom ?? 11) : 5,
        interactive: config.interactive !== false,
        cooperativeGestures: true,
        locale: {
            'CooperativeGesturesHandler.WindowsHelpText': 'Giữ Ctrl và cuộn để phóng to bản đồ',
            'CooperativeGesturesHandler.MacHelpText': 'Giữ ⌘ và cuộn để phóng to bản đồ',
            'CooperativeGesturesHandler.MobileHelpText': 'Dùng hai ngón tay để di chuyển bản đồ',
            'NavigationControl.ZoomIn': 'Phóng to',
            'NavigationControl.ZoomOut': 'Thu nhỏ',
            'AttributionControl.ToggleAttribution': 'Nguồn bản đồ',
        },
        attributionControl: { compact: true },
    });

    // Vector styles are rewritten for Vietnamese labels and the Hoàng Sa / Trường Sa names.
    if (config.styleUrl) {
        map.setStyle(config.styleUrl, { transformStyle: (_previous, next) => vietnameseStyle(next) });
    } else {
        map.setStyle(rasterStyle(config));
    }

    map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');

    for (const m of markers) {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'campe-map-marker';
        dot.setAttribute('aria-label', m.title);
        dot.innerHTML = '<span></span>';

        const popup = new maplibregl.Popup({ offset: 18, closeButton: false }).setHTML(
            `<div class="campe-map-popup"><strong>${escapeHtml(m.title)}</strong>${m.subtitle ? `<span>${escapeHtml(m.subtitle)}</span>` : ''}${m.url ? `<a href="${escapeHtml(m.url)}">Xem điểm đến →</a>` : ''}</div>`,
        );

        new maplibregl.Marker({ element: dot }).setLngLat([m.lng, m.lat]).setPopup(popup).addTo(map);
    }

    if (markers.length > 1) {
        const bounds = new maplibregl.LngLatBounds();
        markers.forEach((m) => bounds.extend([m.lng, m.lat]));
        map.fitBounds(bounds, { padding: 60, maxZoom: 10, duration: 0 });
    }

    return map;
}
