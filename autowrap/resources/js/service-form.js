// S17 Takaran bahan: baris ditambah dan dibuang di tempat. Tanpa JS formulir tetap jalan: baris yang ada ditambah satu baris
// kosong, dan baris yang kosong seluruhnya diabaikan server.
import Alpine from 'alpinejs';

Alpine.data('materialRows', (config) => ({
    next: config.next,

    add() {
        const list = this.$refs.list;
        const html = this.$refs.template.innerHTML
            .replaceAll('__INDEX__', String(this.next++))
            .replaceAll('__NUMBER__', String(list.children.length + 1));

        list.insertAdjacentHTML('beforeend', html);
        list.lastElementChild.querySelector('select')?.focus();
    },

    remove(event) {
        const row = event.currentTarget.closest('[data-material-row]');
        const neighbour = row.nextElementSibling ?? row.previousElementSibling;

        row.remove();
        (neighbour?.querySelector('select') ?? this.$refs.add).focus();
    },
}));
