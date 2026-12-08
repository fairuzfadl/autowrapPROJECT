// S6 Antrean hari ini: polling 10 detik, filter ringkasan, menu ⋯ per baris, dan dialog per baris.
// Render pertama dari server; modul ini hanya menyegarkan dan menambah interaksi. Semua aksi tetap formulir biasa.
import Alpine from 'alpinejs';
import { changedStageIds, createPoller, dialogOpen, flashElement, formSubmitting, stageChangeMessage } from './live-poll';

const MENU_WIDTH = 240;
const EDGE = 8;

Alpine.data('queueBoard', (config) => ({
    filter: config.filter ?? null,
    counts: config.counts,
    updatedAt: config.updatedAt,
    stages: config.stages ?? {},
    offline: false,
    announcement: '',
    menu: { open: false, ctx: null, x: 0, y: 0, trigger: null },
    ctx: null,
    techChoice: '',
    poller: null,

    init() {
        this.poller = createPoller({
            url: config.pollUrl,
            interval: config.interval,
            initialHash: config.hash,
            shouldPause: () => this.menu.open || dialogOpen() || formSubmitting(),
            onData: (data, changed) => this.apply(data, changed),
            onOffline: (offline) => {
                this.offline = offline;
            },
        });
        this.poller.start();

        this.onDocumentClick = (event) => {
            if (!this.menu.open) return;
            if (this.$refs.menuPanel.contains(event.target) || event.target.closest('[data-row-menu]')) return;
            this.closeMenu();
        };
        this.onViewportChange = () => this.closeMenu();
        document.addEventListener('click', this.onDocumentClick);
        window.addEventListener('resize', this.onViewportChange);
        window.addEventListener('scroll', this.onViewportChange, { passive: true });

        if (config.openDialog === 'walk-in') {
            this.$nextTick(() => this.$dispatch('open-dialog', 'walk-in'));
        }
        this.scrollToHashedRow();
    },

    destroy() {
        this.poller?.stop();
        document.removeEventListener('click', this.onDocumentClick);
        window.removeEventListener('resize', this.onViewportChange);
        window.removeEventListener('scroll', this.onViewportChange);
    },

    // --- Polling ---------------------------------------------------------------------------------------------

    apply(data, changed) {
        this.updatedAt = data.updated_at;
        this.counts = data.counts;

        const movedIds = changedStageIds(this.stages, data.stages);
        const message = stageChangeMessage(this.stages, data.stages);
        if (message) this.announcement = message;
        this.stages = data.stages;

        if (!changed) return;

        const region = this.$root.querySelector('[data-board-region]');
        const active = document.activeElement;
        const focusKey = active && region.contains(active) ? active.closest('[data-focus-key]')?.dataset.focusKey : null;

        region.innerHTML = data.html;

        movedIds.forEach((id) => this.flashRow(id));
        if (focusKey) {
            region.querySelector(`[data-focus-key="${CSS.escape(focusKey)}"]`)?.focus({ preventScroll: true });
        }
    },

    flashRow(id) {
        flashElement(document.getElementById(`baris-${id}`));
        flashElement(document.getElementById(`baris-${id}-l`));
    },

    // Tautan #baris-ID menuju baris tabel; di bawah 1024 px baris itu tersembunyi, jadi gulir ke baris daftarnya.
    scrollToHashedRow() {
        const match = window.location.hash.match(/^#baris-(\d+)$/);
        if (!match) return;

        const row = document.getElementById(`baris-${match[1]}`);
        if (row && row.offsetParent === null) {
            document.getElementById(`baris-${match[1]}-l`)?.scrollIntoView({ block: 'center' });
        }
    },

    // --- Filter ringkasan ------------------------------------------------------------------------------------

    toggleFilter(key) {
        this.filter = this.filter === key ? null : key;

        const url = new URL(window.location.href);
        if (this.filter) url.searchParams.set('tahap', this.filter);
        else url.searchParams.delete('tahap');
        window.history.replaceState(null, '', url);
    },

    // --- Menu ⋯ dan "Tugaskan" (delegasi klik: baris diganti polling, pendengar tetap di papan) -------------

    onBoardClick(event) {
        const trigger = event.target.closest('[data-row-menu]');
        if (trigger) {
            this.menu.open && this.menu.trigger === trigger ? this.closeMenu({ restoreFocus: true }) : this.openMenu(trigger);
            return;
        }

        const assign = event.target.closest('[data-assign]');
        if (assign) {
            this.openAssign(JSON.parse(assign.dataset.ctx), assign);
            return;
        }

        const rollback = event.target.closest('[data-rollback]');
        if (rollback) {
            this.ctx = JSON.parse(rollback.dataset.ctx);
            this.openDialog('mundur', rollback);
        }
    },

    onBoardKeydown(event) {
        const trigger = event.target.closest?.('[data-row-menu]');
        if (trigger && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            this.openMenu(trigger);
        }
    },

    openMenu(trigger) {
        const rect = trigger.getBoundingClientRect();
        const x = Math.max(EDGE, Math.min(rect.right - MENU_WIDTH, window.innerWidth - MENU_WIDTH - EDGE));

        this.menu = { open: true, ctx: JSON.parse(trigger.dataset.ctx), x, y: rect.bottom + 4, trigger };
        trigger.setAttribute('aria-expanded', 'true');

        this.$nextTick(() => {
            const height = this.$refs.menuPanel.offsetHeight;
            if (rect.bottom + 4 + height > window.innerHeight - EDGE) {
                this.menu.y = Math.max(EDGE, rect.top - 4 - height);
            }
            this.menuItems()[0]?.focus();
        });
    },

    closeMenu({ restoreFocus = false } = {}) {
        if (!this.menu.open) return;

        const trigger = this.menu.trigger;
        trigger?.setAttribute('aria-expanded', 'false');
        this.menu = { open: false, ctx: null, x: 0, y: 0, trigger: null };

        if (restoreFocus && trigger?.isConnected) trigger.focus();
    },

    menuItems() {
        return Array.from(this.$refs.menuPanel.querySelectorAll('[role="menuitem"]')).filter((item) => item.offsetParent !== null);
    },

    onMenuKeydown(event) {
        const items = this.menuItems();
        const index = items.indexOf(document.activeElement);
        const focusAt = (next) => {
            event.preventDefault();
            items[(next + items.length) % items.length]?.focus();
        };

        switch (event.key) {
            case 'ArrowDown':
                focusAt(index + 1);
                break;
            case 'ArrowUp':
                focusAt(index - 1);
                break;
            case 'Home':
                focusAt(0);
                break;
            case 'End':
                focusAt(items.length - 1);
                break;
            case 'Escape':
                event.preventDefault();
                this.closeMenu({ restoreFocus: true });
                break;
            case 'Tab':
                this.closeMenu();
                break;
        }
    },

    // --- Dialog per baris ------------------------------------------------------------------------------------

    // Dialog dibuka dari tombol ⋯ (atau "Tugaskan") agar fokus kembali ke sana saat ditutup.
    openDialog(name, origin) {
        (origin ?? this.$root).dispatchEvent(new CustomEvent('open-dialog', { detail: name, bubbles: true }));
    },

    openAssign(ctx, origin) {
        this.ctx = ctx;
        this.techChoice = ctx.technicianId ? String(ctx.technicianId) : '';
        this.openDialog('tugaskan', origin);
    },

    chooseAssign() {
        const { ctx, trigger } = this.menu;
        this.closeMenu();
        this.openAssign(ctx, trigger);
    },

    chooseReason(name) {
        const { ctx, trigger } = this.menu;
        this.closeMenu();
        this.ctx = ctx;
        this.openDialog(name, trigger);
    },
}));
