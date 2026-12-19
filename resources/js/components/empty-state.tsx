import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    FileSpreadsheet,
    Filter,
    Inbox,
    Megaphone,
    PackageOpen,
    RotateCcw,
    Search,
    Settings2,
    type LucideIcon,
} from 'lucide-react';

export type EmptyStateVariant =
    | 'default'
    | 'search'
    | 'filter'
    | 'orders'
    | 'warehouse'
    | 'returns'
    | 'ads'
    | 'settings';

const VARIANT_ICONS: Record<EmptyStateVariant, LucideIcon> = {
    default: Inbox,
    search: Search,
    filter: Filter,
    orders: CheckCircle2,
    warehouse: PackageOpen,
    returns: RotateCcw,
    ads: Megaphone,
    settings: Settings2,
};

export const EMPTY_STATE_PRESETS: Record<
    EmptyStateVariant,
    { title: string; description: string }
> = {
    default: {
        title: 'Belum ada data',
        description: 'Data akan muncul di sini setelah Anda menambahkannya.',
    },
    search: {
        title: 'Tidak ditemukan hasil',
        description: 'Coba ubah kata kunci pencarian atau periksa ejaan.',
    },
    filter: {
        title: 'Tidak ada data yang cocok dengan filter',
        description: 'Atur ulang filter untuk melihat semua data yang tersedia.',
    },
    orders: {
        title: 'Tidak ada order peringatan',
        description: 'Semua order berada di atas ambang margin aman.',
    },
    warehouse: {
        title: 'Antrean gudang kosong',
        description: 'Belum ada pesanan yang menunggu atau sedang diproses packing.',
    },
    returns: {
        title: 'Belum ada retur masuk',
        description: 'Pesanan retur yang menunggu konfirmasi gudang akan tampil di sini.',
    },
    ads: {
        title: 'Belum ada spend iklan diinput',
        description: 'Input biaya iklan harian agar potongan iklan tersinkron ke order.',
    },
    settings: {
        title: 'Belum ada konfigurasi',
        description: 'Tambahkan pengaturan pertama agar sistem dapat menggunakannya.',
    },
};

export interface EmptyStateProps {
    variant?: EmptyStateVariant;
    icon?: LucideIcon;
    title?: string;
    description?: string;
    actionLabel?: string;
    onAction?: () => void;
    actionHref?: string;
    secondaryActionLabel?: string;
    onSecondaryAction?: () => void;
    className?: string;
}

/**
 * Layar 48 — Kondisi Kosong standar (8 pola empty state).
 */
export function EmptyState({
    variant = 'default',
    icon,
    title,
    description,
    actionLabel,
    onAction,
    actionHref,
    secondaryActionLabel,
    onSecondaryAction,
    className,
}: EmptyStateProps) {
    const preset = EMPTY_STATE_PRESETS[variant];
    const IconComponent = icon ?? VARIANT_ICONS[variant] ?? FileSpreadsheet ?? AlertCircle;

    return (
        <div
            className={cn(
                'flex flex-col items-center justify-center rounded-lg border border-dashed border-border bg-muted/20 px-6 py-12 text-center',
                className,
            )}
        >
            <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <IconComponent className="h-6 w-6" />
            </div>
            <h3 className="text-sm font-semibold text-foreground">{title ?? preset.title}</h3>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">
                {description ?? preset.description}
            </p>
            {(actionLabel || secondaryActionLabel) && (
                <div className="mt-5 flex flex-wrap items-center justify-center gap-2">
                    {actionLabel && actionHref && (
                        <Button asChild size="sm">
                            <Link href={actionHref}>{actionLabel}</Link>
                        </Button>
                    )}
                    {actionLabel && !actionHref && onAction && (
                        <Button type="button" size="sm" onClick={onAction}>
                            {actionLabel}
                        </Button>
                    )}
                    {secondaryActionLabel && onSecondaryAction && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={onSecondaryAction}
                        >
                            {secondaryActionLabel}
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
