// S7 Tugas saya: polling 30 detik dan unggah foto dengan progres terlihat (XHR).
// Tanpa JS, tombol "Unggah" di setiap kartu mengirim formulir biasa; tombol tahap juga formulir PATCH biasa.
import Alpine from 'alpinejs';
import { changedStageIds, createPoller, dialogOpen, flashElement, formSubmitting, stageChangeMessage } from './live-poll';

const GENERIC_ERROR = 'Foto gagal diunggah. Coba lagi.';
const SESSION_ERROR = 'Sesi Anda berakhir. Muat ulang halaman ini, lalu masuk kembali.';
const UPLOAD_TIMEOUT_MS = 120000;

// File yang gagal diunggah, per formulir, supaya "Coba lagi" tidak meminta teknisi memotret ulang.
const failedFiles = new WeakMap();

function photoParts(form) {
    return {
        input: form.querySelector('[data-photo-input]'),
        progress: form.querySelector('[data-photo-progress]'),
        bar: form.querySelector('[data-photo-bar]'),
        status: form.querySelector('[data-photo-status]'),
        error: form.querySelector('[data-photo-error]'),
        errorText: form.querySelector('[data-photo-error-text]'),
        retry: form.querySelector('[data-photo-retry]'),
    };
}

function setProgress(parts, percent, text) {
    parts.bar.style.width = `${percent}%`;
    parts.bar.parentElement.setAttribute('aria-valuenow', String(percent));
    parts.status.textContent = text;
}

/** Pesan untuk teknisi: kalimat server hanya dipakai untuk galat yang memang dari aturan foto (403, 409, 422). */
function errorMessage(status, payload) {
    if (status === 419 || status === 401) return SESSION_ERROR;
    if ([403, 409, 422].includes(status) && typeof payload.message === 'string' && payload.message !== '') return payload.message;

    return GENERIC_ERROR;
}

Alpine.data('techTasks', (config) => ({
    updatedAt: config.updatedAt,
    stages: config.stages ?? {},
    offline: false,
    announcement: '',
    uploads: 0,
    poller: null,

    init() {
        this.poller = createPoller({
            url: config.pollUrl,
            interval: config.interval,
            initialHash: config.hash,
            // Unggahan berjalan atau pesan galat foto sedang tampil: mengganti kartu akan menghapusnya.
            shouldPause: () => this.uploads > 0 || this.hasUploadError() || dialogOpen() || formSubmitting(),
            onData: (data, changed) => this.apply(data, changed),
            onOffline: (offline) => {
                this.offline = offline;
            },
        });
        this.poller.start();

        this.scrollToHashedCard();
    },

    destroy() {
        this.poller?.stop();
    },

    // --- Polling ---------------------------------------------------------------------------------------------

    apply(data, changed) {
        this.updatedAt = data.updated_at;

        const movedIds = changedStageIds(this.stages, data.stages);
        const message = stageChangeMessage(this.stages, data.stages);
        if (message) this.announcement = message;
        this.stages = data.stages;

        if (!changed) return;

        const region = this.$root.querySelector('[data-task-region]');
        const active = document.activeElement;
        const focusKey = active && region.contains(active) ? active.closest('[data-focus-key]')?.dataset.focusKey : null;

        region.innerHTML = data.html;

        movedIds.forEach((id) => flashElement(document.getElementById(`tugas-${id}`)));
        if (focusKey) {
            region.querySelector(`[data-focus-key="${CSS.escape(focusKey)}"]`)?.focus({ preventScroll: true });
        }
    },

    hasUploadError() {
        return this.$root.querySelector('[data-photo-error]:not(.hidden)') !== null;
    },

    scrollToHashedCard() {
        const match = window.location.hash.match(/^#tugas-(\d+)$/);
        if (match) document.getElementById(`tugas-${match[1]}`)?.scrollIntoView({ block: 'center' });
    },

    // --- Unggah foto -----------------------------------------------------------------------------------------

    // Foto dipilih (atau dipotret): kirim langsung, tanpa langkah "Unggah" tambahan di depan mobil.
    onChange(event) {
        const input = event.target.closest('[data-photo-input]');
        if (!input || !input.files || input.files.length === 0) return;

        const file = input.files[0];
        input.value = '';
        this.upload(input.closest('form'), file);
    },

    onClick(event) {
        const retry = event.target.closest('[data-photo-retry]');
        if (!retry) return;

        const form = retry.closest('form');
        const file = failedFiles.get(form);
        if (file) this.upload(form, file);
    },

    upload(form, file) {
        if (form.dataset.uploading === '1') return;

        const parts = photoParts(form);
        const label = form.dataset.photoLabel ?? 'Foto';

        form.dataset.uploading = '1';
        form.setAttribute('aria-busy', 'true');
        parts.input.disabled = true;
        parts.error.classList.add('hidden');
        parts.progress.classList.remove('hidden');
        setProgress(parts, 0, `Mengunggah ${label.toLowerCase()}...`);
        this.uploads += 1;

        const body = new FormData(form);
        body.set('photo', file, file.name);

        const finish = () => {
            this.uploads -= 1;
            delete form.dataset.uploading;
            form.removeAttribute('aria-busy');
            parts.input.disabled = false;
        };

        const fail = (message) => {
            finish();
            failedFiles.set(form, file);
            parts.progress.classList.add('hidden');
            parts.errorText.textContent = message;
            parts.error.classList.remove('hidden');
            parts.retry.focus();
        };

        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.timeout = UPLOAD_TIMEOUT_MS;

        xhr.upload.addEventListener('progress', (event) => {
            if (!event.lengthComputable) return;

            const percent = Math.min(100, Math.round((event.loaded / event.total) * 100));
            // Sesudah semua byte terkirim, server masih memperkecil foto: jangan tampak macet di 100%.
            setProgress(parts, percent, percent >= 100 ? 'Memproses foto...' : `Mengunggah ${label.toLowerCase()}... ${percent}%`);
        });

        xhr.addEventListener('load', () => {
            let payload = {};
            try {
                payload = JSON.parse(xhr.responseText);
            } catch (error) {
                payload = {};
            }

            if (xhr.status < 200 || xhr.status >= 300) {
                fail(errorMessage(xhr.status, payload));
                return;
            }

            finish();
            failedFiles.delete(form);
            setProgress(parts, 100, `${label} terunggah.`);
            this.announcement = `${label} terunggah.`;
            // Kartu diperbarui di tempat: hitungan foto dan tombol "Foto sebelum (1)" berubah tanpa memuat ulang halaman.
            this.poller.now();
        });

        xhr.addEventListener('error', () => fail(GENERIC_ERROR));
        xhr.addEventListener('timeout', () => fail(GENERIC_ERROR));
        xhr.addEventListener('abort', () => fail(GENERIC_ERROR));

        xhr.send(body);
    },
}));
