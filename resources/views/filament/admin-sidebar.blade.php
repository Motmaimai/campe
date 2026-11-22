<div
    hidden
    x-data="{
        nav: null,
        onDisclosure: null,
        groups() {
            return [...this.nav.querySelectorAll(':scope > .fi-sidebar-nav-groups > .fi-sidebar-group[data-group-label]')]
                .filter(group => group.dataset.groupLabel);
        },
        keepOpen(label) {
            const groups = this.groups().map(group => group.dataset.groupLabel);
            const sidebar = this.$store.sidebar;
            sidebar.collapsedGroups = [
                ...(sidebar.collapsedGroups ?? []).filter(group => ! groups.includes(group)),
                ...groups.filter(group => group !== label),
            ];
        },
        init() {
            this.nav = this.$el.closest('.fi-sidebar-nav');
            this.$nextTick(() => {
                const groups = this.groups();
                const active = groups.find(group => group.classList.contains('fi-active'));
                const fallback = groups.find(group => group.dataset.groupLabel === this.$el.dataset.defaultGroup);
                this.keepOpen((active ?? fallback)?.dataset.groupLabel);
            });

            this.onDisclosure = event => {
                const button = event.target.closest('.fi-sidebar-group-btn');
                const group = button?.parentElement;
                if (! group || ! this.groups().includes(group)) return;

                const label = group.dataset.groupLabel;
                if (! this.$store.sidebar.groupIsCollapsed(label)) return;

                // Keep the clicked group closed until Filament handles its own toggle.
                this.keepOpen(null);
            };
            this.nav.addEventListener('click', this.onDisclosure, true);
        },
        destroy() {
            this.nav?.removeEventListener('click', this.onDisclosure, true);
        },
    }"
    data-default-group="{{ \App\Filament\NavigationGroup::Operations->getLabel() }}"
></div>
