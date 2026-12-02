// Polling bersama untuk S6 (10 detik), S7 dan S4 (30 detik). Tanpa pustaka tambahan: fetch + setTimeout berantai.
//
// Aturan (04-UIUX-FLOW F5, 7):
//  - diam saat tab tersembunyi dan saat shouldPause() true (dialog, menu, atau formulir sedang dikirim);
//  - hasil yang tiba saat shouldPause() true dibuang, jadi tidak ada baris yang berpindah di bawah pengguna;
//  - setelah `failuresBeforeOffline` kegagalan berturut-turut, onOffline(true); satu keberhasilan memulihkannya;
//  - `changed` memberi tahu pemanggil apakah isi berbeda dari sebelumnya (dari `hash` di respons).

/**
 * @param {object} options
 * @param {string} options.url
 * @param {number} options.interval milidetik antar permintaan
 * @param {() => boolean} [options.shouldPause]
 * @param {(data: any, changed: boolean) => void} options.onData
 * @param {(offline: boolean) => void} [options.onOffline]
 * @param {number} [options.failuresBeforeOffline]
 * @param {string|null} [options.initialHash] hash isi yang sudah dirender server, agar poll pertama tidak mengganti isi yang sama
 */
export function createPoller({
    url,
    interval,
    shouldPause = () => false,
    onData,
    onOffline = () => {},
    failuresBeforeOffline = 3,
    initialHash = null,
}) {
    let timer = null;
    let stopped = true;
    let failures = 0;
    let lastHash = initialHash;

    const schedule = (delay = interval) => {
        clearTimeout(timer);
        if (!stopped) timer = setTimeout(tick, delay);
    };

    async function tick() {
        if (stopped) return;
        if (document.hidden || shouldPause()) {
            schedule();
            return;
        }

        const controller = new AbortController();
        const abortTimer = setTimeout(() => controller.abort(), Math.min(interval, 8000));

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
                signal: controller.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();

            failures = 0;
            onOffline(false);

            if (!stopped && !shouldPause()) {
                const changed = data.hash !== lastHash;
                lastHash = data.hash;
                onData(data, changed);
            }
        } catch (error) {
            if (stopped) return;
            failures += 1;
            if (failures >= failuresBeforeOffline) onOffline(true);
        } finally {
            clearTimeout(abortTimer);
            schedule();
        }
    }

    // Tab kembali terlihat: segarkan segera, data selama tersembunyi pasti basi.
    const onVisibility = () => {
        if (!document.hidden && !stopped) schedule(400);
    };

    return {
        start() {
            if (!stopped) return;
            stopped = false;
            document.addEventListener('visibilitychange', onVisibility);
            schedule();
        },
        stop() {
            stopped = true;
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisibility);
        },
        /** Segarkan sekarang, mis. setelah unggahan foto selesai. */
        now() {
            schedule(0);
        },
    };
}

/** Pesan pembaca layar untuk perubahan tahap saja (bukan tiap pembaruan). */
export function stageChangeMessage(previous, next) {
    const messages = [];
    for (const [id, entry] of Object.entries(next)) {
        const before = previous[id];
        if (before && before.label !== entry.label) {
            messages.push(`${entry.plate} sekarang ${entry.label}.`);
        }
    }
    return messages.join(' ');
}

/** Id baris yang tahapnya berubah, untuk kilatan satu kali. */
export function changedStageIds(previous, next) {
    return Object.keys(next).filter((id) => previous[id] && previous[id].label !== next[id].label);
}

/** Kilatan satu kali pada baris atau kartu yang tahapnya berubah (token animate-stage-flash; durasi 0 saat gerak dikurangi). */
export function flashElement(element) {
    if (!element) return;

    element.classList.add('animate-stage-flash');
    const clear = () => element.classList.remove('animate-stage-flash');
    element.addEventListener('animationend', clear, { once: true });
    setTimeout(clear, 1000);
}

/** Satu formulir sedang dikirim (forms.js menandainya dengan data-submitting). */
export function formSubmitting() {
    return document.querySelector('form[data-submitting="true"]') !== null;
}

/** Dialog modal terbuka. */
export function dialogOpen() {
    return document.querySelector('dialog[open]') !== null;
}
