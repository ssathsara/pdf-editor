import { create } from 'zustand';

export type ThemePreference = 'light' | 'dark' | 'system';

const STORAGE_KEY = 'docspace.theme';

function read(): ThemePreference {
    try {
        const value = localStorage.getItem(STORAGE_KEY);
        return value === 'light' || value === 'dark' ? value : 'system';
    } catch {
        return 'system';
    }
}

function apply(preference: ThemePreference): void {
    const dark = preference === 'dark' || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
    document.documentElement.classList.toggle('dark', dark);
}

interface ThemeState {
    preference: ThemePreference;
    set: (preference: ThemePreference) => void;
}

export const useThemeStore = create<ThemeState>((set) => ({
    preference: read(),
    set(preference) {
        try {
            localStorage.setItem(STORAGE_KEY, preference);
        } catch {
            // Storage unavailable (private mode) — theme still applies for this session.
        }
        apply(preference);
        set({ preference });
    },
}));

export function initTheme(): void {
    apply(read());
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => apply(useThemeStore.getState().preference));
}
