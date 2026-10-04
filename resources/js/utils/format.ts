import i18n from '@/i18n';

export function formatBytes(bytes: number | null | undefined, digits = 1): string {
    if (bytes === null || bytes === undefined || Number.isNaN(bytes)) return '—';
    if (bytes < 1024) return `${bytes} B`;
    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1024;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${value.toLocaleString(i18n.language, { maximumFractionDigits: value < 10 ? digits : 0 })} ${units[unit]}`;
}

const DIVISIONS: Array<[number, Intl.RelativeTimeFormatUnit]> = [
    [60, 'second'],
    [60, 'minute'],
    [24, 'hour'],
    [7, 'day'],
    [4.34524, 'week'],
    [12, 'month'],
    [Number.POSITIVE_INFINITY, 'year'],
];

export function formatRelative(iso: string | null | undefined): string {
    if (!iso) return '—';
    let duration = (new Date(iso).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat(i18n.language, { numeric: 'auto' });
    for (const [amount, unit] of DIVISIONS) {
        if (Math.abs(duration) < amount) return rtf.format(Math.round(duration), unit);
        duration /= amount;
    }
    return formatDate(iso);
}

export function formatDate(iso: string | null | undefined, withTime = false): string {
    if (!iso) return '—';
    return new Intl.DateTimeFormat(i18n.language, {
        dateStyle: 'medium',
        ...(withTime ? { timeStyle: 'short' } : {}),
    }).format(new Date(iso));
}

export function formatNumber(value: number): string {
    return value.toLocaleString(i18n.language);
}

export function percent(used: number, limit: number | null): number {
    if (!limit) return 0;
    return Math.min(100, Math.round((used / limit) * 100));
}
