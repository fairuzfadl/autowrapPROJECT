// Dialog alasan wajib (mundur tahap, batal): pilihan cepat mengisi kolom teks; tombol konfirmasi aktif setelah alasan terisi.
import Alpine from 'alpinejs';

Alpine.data('reasonForm', ({ text = '' } = {}) => ({
    text,
    picked: '',

    pick(option) {
        this.picked = option;
        if (option === 'Lainnya') {
            this.text = '';
            this.$nextTick(() => this.$refs.reason?.focus());
        } else {
            this.text = option;
        }
    },

    isPicked(option) {
        return this.picked === option;
    },

    canSubmit() {
        return this.text.trim() !== '';
    },

    reset() {
        this.text = '';
        this.picked = '';
    },
}));
