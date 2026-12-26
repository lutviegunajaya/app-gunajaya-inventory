export function formatRupiah(value: number): string {
    const rounded = Math.round(value);
    const formatted = Math.abs(rounded).toLocaleString('id-ID');
    return rounded < 0 ? `-Rp${formatted}` : `Rp${formatted}`;
}

export function formatSignedRupiah(value: number): string {
    const rounded = Math.round(value);
    if (rounded > 0) {
        return `+${formatRupiah(rounded)}`;
    }
    return formatRupiah(rounded);
}

export function formatInteger(value: number): string {
    return Math.round(value).toLocaleString('id-ID');
}

export function formatPercent(value: number, decimals = 1): string {
    return `${value.toLocaleString('id-ID', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    })}%`;
}

export function formatRoas(value: number | null | undefined, decimals = 1): string {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return '-';
    }
    return `${value.toLocaleString('id-ID', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    })}x`;
}

export function formatPlatformLabel(platform: string): string {
    switch (platform) {
        case 'shopee':
            return 'Shopee';
        case 'tiktok_shop':
            return 'TikTok Shop';
        default:
            return 'Lainnya';
    }
}

import { formatDateTime } from '@/lib/date';

export function formatDateWIB(date: string | Date): string {
    return formatDateTime(date);
}
