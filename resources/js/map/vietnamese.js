/**
 * Vietnamese labelling for MapLibre vector styles (OpenMapTiles schema, e.g.
 * OpenFreeMap "liberty").
 *
 * - Every name label prefers `name:vi`, then the Latin-script name, then `name`,
 *   so places in Viet Nam read in Vietnamese and foreign places never fall back
 *   to Chinese characters when a Latin form exists.
 * - Labels the tiles carry for the Hoàng Sa and Trường Sa archipelagos under
 *   other names (西沙区, 三沙市, Paracel Islands, ...) are hidden, as is any
 *   place label or boundary line drawn inside those two areas, and our own
 *   Vietnamese labels are added instead.
 *
 * A raster tile style cannot be relabelled (its text is baked into the images),
 * so this only applies to vector styles. See docs/MAPS.md.
 */

const NAME_VI = ['coalesce', ['get', 'name:vi'], ['get', 'name:latin'], ['get', 'name']];

/** Names the tiles may use for the archipelagos or the Chinese units drawn over them. */
const REPLACED_NAMES = [
    '西沙区', '西沙群岛', '西沙群島', '南沙群岛', '南沙群島', '三沙市', '三沙', '中沙群岛', '中沙区',
    'Xisha', 'Xisha District', 'Xisha Islands', 'Xīshā Qū', 'Xīshā Qúndǎo', 'Quận Tây Sa',
    'Nansha Islands', 'Nánshā Qúndǎo', 'Sansha', 'Sānshā', 'Sānshā Shì', 'Sansha City', 'Tam Sa',
    // Not 南沙区 / Nansha District: Guangzhou has a real district of that name. The Spratly
    // "南沙区" point lies inside ARCHIPELAGO_AREAS, where every place label is hidden anyway.
    'Paracel Islands', 'Spratly Islands', 'Quần đảo Hoàng Sa', 'Quần đảo Trường Sa',
    // Not bare "Trường Sa": it is also the Vietnamese name of Changsha (长沙市), a real Chinese city.
];

/** Rough sea areas around the two archipelagos (lng, lat). Kept clear of the mainland coasts. */
const ARCHIPELAGO_AREAS = {
    type: 'MultiPolygon',
    coordinates: [
        // Hoàng Sa
        [[[110.6, 15.4], [113.2, 15.4], [113.2, 17.6], [110.6, 17.6], [110.6, 15.4]]],
        // Trường Sa
        [[[111.2, 6.8], [116.2, 6.8], [116.2, 11.8], [111.2, 11.8], [111.2, 6.8]]],
    ],
};

export const ARCHIPELAGO_LABELS = {
    type: 'FeatureCollection',
    features: [
        { type: 'Feature', properties: { label: 'Quần đảo Hoàng Sa\n(Việt Nam)' }, geometry: { type: 'Point', coordinates: [111.9, 16.5] } },
        { type: 'Feature', properties: { label: 'Quần đảo Trường Sa\n(Việt Nam)' }, geometry: { type: 'Point', coordinates: [114.0, 9.8] } },
    ],
};

const nameIsReplaced = ['any',
    ['in', ['to-string', ['get', 'name']], ['literal', REPLACED_NAMES]],
    ['in', ['to-string', ['get', 'name:latin']], ['literal', REPLACED_NAMES]],
    ['in', ['to-string', ['get', 'name:vi']], ['literal', REPLACED_NAMES]],
    ['in', ['to-string', ['get', 'name_en']], ['literal', REPLACED_NAMES]],
];

const inArchipelagoArea = ['within', ARCHIPELAGO_AREAS];

/** Legacy (pre-expression) filters cannot be combined with expressions; leave those alone. */
function isExpressionFilter(filter) {
    if (!Array.isArray(filter)) return false;
    const [op, first] = filter;
    if (['has', '!has', 'in', '!in', 'none'].includes(op)) return Array.isArray(first);
    if (['==', '!=', '<', '<=', '>', '>='].includes(op)) return typeof first !== 'string';
    if (['all', 'any'].includes(op)) return filter.slice(1).every((f) => typeof f === 'boolean' || isExpressionFilter(f));
    return true;
}

function andNot(filter, condition) {
    const keep = ['!', condition];
    if (!filter) return keep;
    if (!isExpressionFilter(filter)) return filter;
    return ['all', filter, keep];
}

function usesName(textField) {
    return JSON.stringify(textField ?? '').includes('name');
}

/** Rewrites a style JSON: Vietnamese names, archipelago labels/boundaries removed. */
export function vietnameseStyle(style) {
    const layers = style.layers.map((layer) => {
        if (layer.type === 'symbol' && usesName(layer.layout?.['text-field'])) {
            const filter = layer['source-layer'] === 'place'
                ? ['any', nameIsReplaced, inArchipelagoArea]
                : nameIsReplaced;

            return {
                ...layer,
                filter: andNot(layer.filter, filter),
                layout: { ...layer.layout, 'text-field': ['case', nameIsReplaced, '', NAME_VI] },
            };
        }

        if (layer.type === 'line' && layer['source-layer'] === 'boundary') {
            return { ...layer, filter: andNot(layer.filter, inArchipelagoArea) };
        }

        return layer;
    });

    // Borrow the style's place-label font (water labels are often italic) so the glyphs exist.
    const fontOf = (l) => l.type === 'symbol' && Array.isArray(l.layout?.['text-font']) && l.layout['text-font'];
    const upright = (l) => fontOf(l) && !fontOf(l).some((f) => /italic/i.test(f));
    const font = fontOf(
        layers.find((l) => l['source-layer'] === 'place' && upright(l)) ?? layers.find(upright) ?? layers.find(fontOf) ?? {},
    );

    layers.push({
        id: 'campe-archipelago-labels',
        type: 'symbol',
        source: 'campe-archipelagos',
        minzoom: 3,
        layout: {
            'text-field': ['get', 'label'],
            ...(font ? { 'text-font': font } : {}),
            'text-size': ['interpolate', ['linear'], ['zoom'], 3, 11, 7, 15],
            'text-allow-overlap': true,
            'text-ignore-placement': true,
        },
        paint: { 'text-color': '#334155', 'text-halo-color': 'rgba(255,255,255,0.9)', 'text-halo-width': 1.4 },
    });

    return {
        ...style,
        sources: { ...style.sources, 'campe-archipelagos': { type: 'geojson', data: ARCHIPELAGO_LABELS } },
        layers,
    };
}
