// Peringatan "Foto sesudah belum diunggah" (UC-13): formulir tahap yang bertanda data-warn-after-photo ditahan,
// dialog konfirmasi dibuka, dan formulir dikirim ulang dengan confirm_no_after_photo=1 bila pengguna tetap lanjut.
// Hanya peringatan; tidak pernah memblokir. Tanpa JS, server menahan dengan peringatan yang sama.
import Alpine from 'alpinejs';

Alpine.store('photoGuard', {
    question: '',
    confirmLabel: 'Tetap lanjutkan',
    form: null,

    ask(form) {
        this.form = form;
        this.question = form.dataset.warnAfterPhoto ?? '';
        this.confirmLabel = `Tetap ${form.dataset.warnConfirmLabel ?? 'lanjutkan'}`;
        window.dispatchEvent(new CustomEvent('open-dialog', { detail: 'konfirmasi-foto' }));
    },

    confirm() {
        const form = this.form;
        this.form = null;
        if (!form) return;

        form.dataset.photoConfirmed = '1';
        if (!form.querySelector('input[name="confirm_no_after_photo"]')) {
            const flag = document.createElement('input');
            flag.type = 'hidden';
            flag.name = 'confirm_no_after_photo';
            flag.value = '1';
            form.append(flag);
        }
        form.requestSubmit();
    },

    cancel() {
        this.form = null;
    },
});

// Fase tangkap: berjalan sebelum forms.js, sehingga tombol belum berubah menjadi "Memproses..." saat dialog muncul.
document.addEventListener(
    'submit',
    (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.warnAfterPhoto || form.dataset.photoConfirmed === '1') return;

        event.preventDefault();
        Alpine.store('photoGuard').ask(form);
    },
    true,
);
