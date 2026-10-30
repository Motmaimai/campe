/**
 * Alpine wrapper for the 3D explorer. Owns all UI state (selection, panels,
 * loading/error, 2D fallback) and lazy-loads Three.js only on this page.
 */
export function registerExperienceComponent(Alpine) {
    Alpine.data('campeExperience', (config) => ({
        config,
        hotspots: config.hotspots || [],
        status: 'loading', // loading | ready | error
        errorKind: null,
        progress: 0,
        selectedId: null,
        view: '3d', // 3d | map
        listOpen: window.matchMedia('(min-width: 1024px)').matches,
        api: null,

        get selected() {
            return this.hotspots.find((h) => h.id === this.selectedId) || null;
        },

        get groups() {
            const groups = {};
            for (const h of this.hotspots) (groups[h.kindLabel] ||= []).push(h);
            return Object.entries(groups);
        },

        async init() {
            if (!window.WebGLRenderingContext) {
                return this.fail('webgl');
            }

            try {
                const { createExperience } = await import('./scene.js');
                this.api = createExperience(this.$refs.stage, { ...config, overlay: this.$refs.overlay }, {
                    onProgress: (p) => (this.progress = Math.round(p * 100)),
                    onReady: () => (this.status = 'ready'),
                    onSelect: (id) => this.select(id, true),
                    onError: (kind) => this.fail(kind),
                });
                if (!this.api) this.fail('webgl');
            } catch (error) {
                console.error(error);
                this.fail('load');
            }
        },

        fail(kind) {
            this.status = 'error';
            this.errorKind = kind;
            this.view = 'map';
        },

        select(id, focus = true) {
            this.selectedId = id;
            if (focus) this.api?.focus(id);
            if (window.matchMedia('(max-width: 1023px)').matches) this.listOpen = false;
        },

        clear() {
            this.selectedId = null;
            this.api?.reset();
        },

        step(direction) {
            if (!this.hotspots.length) return;
            const index = this.hotspots.findIndex((h) => h.id === this.selectedId);
            const next = (index + direction + this.hotspots.length) % this.hotspots.length;
            this.select(this.hotspots[next < 0 ? 0 : next].id);
        },

        destroy() {
            this.api?.dispose();
        },
    }));
}
