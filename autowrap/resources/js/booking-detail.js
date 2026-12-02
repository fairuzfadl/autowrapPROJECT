// S11 Detail pesanan: membuka kembali dialog setelah isian ditolak atau dari menu ⋯ papan (?buka=...),
// dan memuat rel slot untuk tanggal yang dipilih pada "Ubah jam".
import Alpine from 'alpinejs';
import { loadRail } from './slot-rail';

Alpine.data('bookingDetail', (config) => ({
    init() {
        if (config.openDialog) {
            this.$nextTick(() => this.$dispatch('open-dialog', config.openDialog));
        }
    },

    async onDateChanged(event) {
        const date = event.target.value;
        if (!date) return;

        // Dialog punya lingkup Alpine sendiri, jadi $refs dari sini tidak melihat isinya: cari lewat atribut data.
        this.$root.querySelector('[data-rail-date]').value = date;
        const query = new URLSearchParams({ booking: String(config.bookingId), date });
        await loadRail(this.$root.querySelector('[data-rail-box]'), `${config.railUrl}?${query}`);
    },
}));
