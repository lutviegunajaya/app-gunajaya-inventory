export function formatRupiah(value: number): string {
    const rounded = Math.round(value);
    const formatted = Math.abs(rounded).toLocaleString('id-ID');
    return rounded < 0 ? `-Rp${formatted}` : `Rp${formatted}`;
}

export function formatPercent(value: number, decimals = 1): string {
    return `${value.toLocaleString('id-ID', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    })}%`;
}

export function formatDateWIB(date: string | Date): string {
    const parsed = typeof date === 'string' ? new Date(date) : date;
    return parsed.toLocaleString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}
