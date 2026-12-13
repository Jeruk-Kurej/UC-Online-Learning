// --- Toasts raised from JavaScript, and the session messages of the guest layout ---
// x-data="toastStack({ initial, timeout, max, styles })": window.showToast(message, type) dispatches a `notify` event; `initial` toasts show on load, `max` (null = no limit) toasts stay on screen, `styles` maps a type to its class, icon and icon colour. Ids count up, so two toasts in the same millisecond never share one.

let nextId = 0;

export default function toastStack({ initial = [], timeout, max = null, styles = {} }) {
    return {
        toasts: [],
        styles,

        init() {
            initial.forEach((detail) => this.add({ detail }));
        },

        add(event) {
            const id = ++nextId;
            const { message, type } = event.detail;
            this.toasts.push({ id, message, type: type || 'success' });

            if (max !== null && this.toasts.length > max) {
                this.toasts.shift();
            }

            setTimeout(() => this.remove(id), timeout);
        },

        remove(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    };
}
