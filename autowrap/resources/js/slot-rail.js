// Memuat pecahan HTML rel slot (SlotRailController) ke sebuah wadah. Dipakai "Ubah jam" (S11) dan walk-in (S10).

/**
 * @param {HTMLElement} container
 * @param {string} url
 */
export async function loadRail(container, url) {
    container.setAttribute('aria-busy', 'true');

    try {
        const response = await fetch(url, {
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        // Respons 422 dari server adalah kalimat pendek yang sudah aman (dibuat dengan e()).
        container.innerHTML = await response.text();
    } catch (error) {
        container.innerHTML = '<p class="text-danger" role="alert">Jam kosong gagal dimuat. Periksa koneksi lalu coba lagi.</p>';
    } finally {
        container.removeAttribute('aria-busy');
    }
}
