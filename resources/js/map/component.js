/**
 * <div x-data="campeMap({ markers: [...], ... })"><div x-ref="map"></div></div>
 * MapLibre is loaded only when the map scrolls into view.
 */
export function registerMapComponent(Alpine) {
    Alpine.data('campeMap', (config) => ({
        status: 'idle',
        map: null,
        init() {
            const start = async () => {
                if (this.status !== 'idle') return;
                this.status = 'loading';
                try {
                    const { mountMap } = await import('./branch-map.js');
                    this.map = mountMap(this.$refs.map, { ...window.CampeMapConfig, ...config });
                    this.status = 'ready';
                } catch (error) {
                    console.error(error);
                    this.status = 'error';
                }
            };

            if (!('IntersectionObserver' in window)) return start();

            const observer = new IntersectionObserver((entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    observer.disconnect();
                    start();
                }
            }, { rootMargin: '200px' });
            observer.observe(this.$el);
        },
        destroy() {
            this.map?.remove();
        },
    }));
}
