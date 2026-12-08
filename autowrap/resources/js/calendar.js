// S9 Kalender: pada hari ini, wadah gulir tabel jam dibuka dekat baris "Sekarang" supaya Kasir langsung melihat slot yang
// sedang berjalan. Tanpa JS tabel dimulai dari jam buka dan tetap lengkap. Hanya menggeser gulir, tidak mengubah isi.
import Alpine from 'alpinejs';

Alpine.data('calendarGrid', () => ({
    init() {
        const row = this.$el.querySelector('[data-now]');
        const header = this.$el.querySelector('thead');

        if (!row || !header) {
            return;
        }

        // Wadah hanya bergulir tegak dari lebar md ke atas; di HP perintah ini tidak berpengaruh.
        const offset = row.getBoundingClientRect().top - this.$el.getBoundingClientRect().top + this.$el.scrollTop;
        this.$el.scrollTop = Math.max(0, offset - header.offsetHeight - row.offsetHeight);
    },
}));
