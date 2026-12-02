// S10 Walk-in: menampilkan jam mulai otomatis ("Mulai 10.30") dan rel slot hari ini untuk "Ubah jam".
// Server tetap penentu: bila `time` kosong, BookingService memakai slot berikutnya saat formulir dikirim.
import Alpine from 'alpinejs';
import { loadRail } from './slot-rail';

const SLOT_MINUTES = 30;

/** Menit sejak tengah malam di Asia/Jakarta, dengan pecahan detik (sama dengan TimeHelper::roundUpToSlot di server). */
function jakartaMinutes() {
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date());
    const value = (type) => Number(parts.find((part) => part.type === type)?.value ?? 0);

    return value('hour') * 60 + value('minute') + value('second') / 60;
}

function nextSlotLabel(openTime) {
    const [openHour, openMinute] = openTime.split(':').map(Number);
    const minutes = Math.max(Math.ceil(jakartaMinutes() / SLOT_MINUTES) * SLOT_MINUTES, openHour * 60 + openMinute);
    const hour = String(Math.floor(minutes / 60) % 24).padStart(2, '0');
    const minute = String(minutes % 60).padStart(2, '0');

    return `${hour}.${minute}`;
}

Alpine.data('walkInForm', (config) => ({
    startLabel: config.startLabel,
    time: config.time || '',
    railOpen: false,
    railLoading: false,
    timer: null,

    init() {
        // Label "Mulai" tetap benar bila lembar dibiarkan terbuka melewati batas slot.
        this.timer = setInterval(() => this.refreshStart(), 20000);

        // Setelah ditolak dengan jam pilihan, rel langsung terbuka agar pilihan itu terlihat.
        if (this.time !== '') {
            this.railOpen = true;
            this.loadRail();
        }
    },

    destroy() {
        clearInterval(this.timer);
    },

    refreshStart() {
        this.startLabel = nextSlotLabel(config.openTime);
    },

    dotted(time) {
        return time.replace(':', '.');
    },

    async toggleRail() {
        this.railOpen = !this.railOpen;
        if (this.railOpen) await this.loadRail();
    },

    async loadRail() {
        const field = (name) => this.$root.querySelector(`[name="${name}"]`)?.value ?? '';
        const query = new URLSearchParams({
            service_id: field('service_id'),
            car_size: field('car_size'),
            date: config.today,
        });
        if (this.time !== '') query.set('selected', this.time);

        this.railLoading = true;
        await loadRail(this.$refs.rail, `${config.railUrl}?${query}`);
        this.railLoading = false;
    },

    onRailChange(event) {
        if (event.target.name === 'time') this.time = event.target.value;
    },

    // Tombol saran mengirim `time`-nya sendiri. Isian `time` lain (hidden dan radio rel) dimatikan secara sinkron: nilai
    // terakhir menang di server, dan pembaruan DOM Alpine baru terjadi setelah formulir dibentuk.
    pickSuggestion() {
        this.$root.querySelectorAll('input[name="time"]').forEach((input) => {
            input.disabled = true;
        });
        this.time = '';
    },

    // Layanan atau ukuran berubah: durasi berbeda, jadi jam yang sudah dipilih belum tentu muat.
    onChoiceChanged() {
        this.time = '';
        if (this.railOpen) this.loadRail();
    },
}));
