import { reactive } from 'vue';

// One tooltip shared by every chart on the page, drawn by ChartTip.vue.
export const tip = reactive({ open: false, x: 0, y: 0, title: '', rows: [] });

// rows: [{ value, label, color? }]. Without a pointer (keyboard focus) the
// tooltip sits over the focused mark.
export function showTip(event, title, rows) {
    const pointer = event.clientX !== undefined;
    const box = pointer ? null : event.currentTarget.getBoundingClientRect();
    Object.assign(tip, {
        open: true,
        title,
        rows,
        x: pointer ? event.clientX : box.left + box.width / 2,
        y: pointer ? event.clientY : box.top,
    });
}

export function hideTip() {
    tip.open = false;
}

export const percent = (n, total) => (total > 0 ? `${((n / total) * 100).toFixed(1)}%` : '0%');
