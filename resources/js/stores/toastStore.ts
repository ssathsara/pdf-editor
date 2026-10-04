import { create } from 'zustand';

export type ToastTone = 'info' | 'success' | 'error';

export interface Toast {
    id: number;
    tone: ToastTone;
    message: string;
    action?: { label: string; onClick: () => void };
}

interface ToastState {
    toasts: Toast[];
    push: (toast: Omit<Toast, 'id'>, durationMs?: number) => number;
    dismiss: (id: number) => void;
}

let nextId = 1;

export const useToastStore = create<ToastState>((set, get) => ({
    toasts: [],
    push(toast, durationMs = 4500) {
        const id = nextId++;
        set({ toasts: [...get().toasts.slice(-4), { ...toast, id }] });
        if (durationMs > 0) window.setTimeout(() => get().dismiss(id), durationMs);
        return id;
    },
    dismiss(id) {
        set({ toasts: get().toasts.filter((t) => t.id !== id) });
    },
}));

export const toast = {
    info: (message: string, action?: Toast['action']) => useToastStore.getState().push({ tone: 'info', message, action }),
    success: (message: string, action?: Toast['action']) => useToastStore.getState().push({ tone: 'success', message, action }),
    error: (message: string, action?: Toast['action']) => useToastStore.getState().push({ tone: 'error', message, action }, 7000),
};
