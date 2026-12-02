// S4 Status pengerjaan (publik): isi diperbarui tiap 30 detik selama halaman terbuka dan tab terlihat.
// Tanpa JS, halaman tetap benar saat dimuat; pelanggan memuat ulang untuk melihat tahap terbaru.
import Alpine from 'alpinejs';
import { createPoller } from './live-poll';

Alpine.data('statusPage', (config) => ({
    updatedAt: config.updatedAt,
    stageLabel: config.stageLabel,
    offline: false,
    announcement: '',
    poller: null,

    init() {
        this.poller = createPoller({
            url: config.pollUrl,
            interval: config.interval,
            initialHash: config.hash,
            onData: (data, changed) => this.apply(data, changed),
            onOffline: (offline) => {
                this.offline = offline;
            },
        });
        this.poller.start();
    },

    destroy() {
        this.poller?.stop();
    },

    apply(data, changed) {
        this.updatedAt = data.updated_at;
        if (!changed) return;

        this.$root.querySelector('[data-status-region]').innerHTML = data.html;

        // Pembaca layar diberi tahu hanya saat tahap berubah, bukan tiap pembaruan.
        if (data.stage_label !== this.stageLabel) {
            this.announcement = `Status pesanan sekarang ${data.stage_label}.`;
            this.stageLabel = data.stage_label;
        }
    },
}));
