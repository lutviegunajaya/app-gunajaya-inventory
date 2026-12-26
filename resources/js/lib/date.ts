export const MONTH_OPTIONS = [
    { value: 1, label: 'Januari' },
    { value: 2, label: 'Februari' },
    { value: 3, label: 'Maret' },
    { value: 4, label: 'April' },
    { value: 5, label: 'Mei' },
    { value: 6, label: 'Juni' },
    { value: 7, label: 'Juli' },
    { value: 8, label: 'Agustus' },
    { value: 9, label: 'September' },
    { value: 10, label: 'Oktober' },
    { value: 11, label: 'November' },
    { value: 12, label: 'Desember' },
] as const;

const SHORT_MONTHS_ID = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
] as const;

const FULL_MONTHS_ID = [
    'Januari',
    'Februari',
    'Maret',
    'April',
    'Mei',
    'Juni',
    'Juli',
    'Agustus',
    'September',
    'Oktober',
    'November',
    'Desember',
] as const;

function pad2(n: number): string {
    return String(n).padStart(2, '0');
}

function parseDateValue(value: string | Date | null | undefined): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }

    const trimmed = String(value).trim();
    if (!trimmed) {
        return null;
    }

    // Safe parse for pure YYYY-MM-DD strings without UTC day-shift
    const dateOnlyMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed);
    if (dateOnlyMatch) {
        const year = Number(dateOnlyMatch[1]);
        const month = Number(dateOnlyMatch[2]);
        const day = Number(dateOnlyMatch[3]);
        const d = new Date(year, month - 1, day);
        return Number.isNaN(d.getTime()) ? null : d;
    }

    const parsed = new Date(trimmed);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * Mengembalikan string `YYYY-MM-DD` berdasarkan waktu lokal browser
 * tanpa memakai `toISOString()` agar tidak mundur 1 hari pada pukul 00:00-06:59 WIB.
 */
export function toLocalDateInput(date: Date = new Date()): string {
    const year = date.getFullYear();
    const month = pad2(date.getMonth() + 1);
    const day = pad2(date.getDate());
    return `${year}-${month}-${day}`;
}

/**
 * Memformat tanggal ke format Indonesia seragam `03 Apr 2026`.
 * Mengembalikan `'-'` jika kosong atau tidak valid.
 */
export function formatDate(value: string | Date | null | undefined): string {
    const date = parseDateValue(value);
    if (!date) {
        return '-';
    }

    const day = pad2(date.getDate());
    const month = SHORT_MONTHS_ID[date.getMonth()];
    const year = date.getFullYear();
    return `${day} ${month} ${year}`;
}

/**
 * Memformat tanggal dan waktu ke format Indonesia seragam `03 Apr 2026, 14:30` (zona waktu lokal/WIB).
 * Mengembalikan `'-'` jika kosong atau tidak valid.
 */
export function formatDateTime(value: string | Date | null | undefined): string {
    const date = parseDateValue(value);
    if (!date) {
        return '-';
    }

    const day = pad2(date.getDate());
    const month = SHORT_MONTHS_ID[date.getMonth()];
    const year = date.getFullYear();
    const hours = pad2(date.getHours());
    const minutes = pad2(date.getMinutes());
    return `${day} ${month} ${year}, ${hours}:${minutes}`;
}

/**
 * Menampilkan nama bulan Indonesia + tahun (contoh: `April 2026`).
 * @param year Tahun 4 digit
 * @param month Bulan 1-12
 */
export function formatMonthYear(year: number, month: number): string {
    const monthName = FULL_MONTHS_ID[month - 1];
    if (!monthName) {
        return `${month} ${year}`;
    }
    return `${monthName} ${year}`;
}
