import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import {
    AlertTriangle,
    Check,
    Copy,
    FileWarning,
    Lock,
    RefreshCw,
    ScanLine,
    ServerCrash,
    ShieldAlert,
    WifiOff,
    type LucideIcon,
} from 'lucide-react';
import { useState } from 'react';

export type ErrorStatePattern =
    | 'server'
    | 'forbidden'
    | 'not_found'
    | 'session_expired'
    | 'offline'
    | 'scan_failed'
    | 'import_failed'
    | 'validation';

interface PatternConfig {
    icon: LucideIcon;
    defaultTitle: string;
    defaultMessage: string;
}

const PATTERN_CONFIG: Record<ErrorStatePattern, PatternConfig> = {
    server: {
        icon: ServerCrash,
        defaultTitle: 'Terjadi kesalahan pada server',
        defaultMessage:
            'Permintaan tidak dapat diproses. Kirimkan kode error di bawah ini ke Admin untuk ditindaklanjuti.',
    },
    forbidden: {
        icon: Lock,
        defaultTitle: 'Akses ditolak (403)',
        defaultMessage:
            'Anda tidak memiliki izin untuk membuka halaman atau melakukan tindakan ini.',
    },
    not_found: {
        icon: FileWarning,
        defaultTitle: 'Data tidak ditemukan (404)',
        defaultMessage:
            'Halaman atau data yang Anda cari mungkin sudah dipindahkan atau dinonaktifkan.',
    },
    session_expired: {
        icon: ShieldAlert,
        defaultTitle: 'Sesi halaman kedaluwarsa (419)',
        defaultMessage: 'Silakan muat ulang halaman lalu ulangi tindakan Anda.',
    },
    offline: {
        icon: WifiOff,
        defaultTitle: 'Koneksi terputus',
        defaultMessage: 'Perubahan dan scan tidak dicatat selama offline. Periksa koneksi internet Anda.',
    },
    scan_failed: {
        icon: ScanLine,
        defaultTitle: 'Barcode tidak dikenali',
        defaultMessage:
            'Nomor pesanan, resi, atau SKU tidak cocok. Gunakan pencarian ketik atau Tandai Manual.',
    },
    import_failed: {
        icon: AlertTriangle,
        defaultTitle: 'Impor file gagal',
        defaultMessage:
            'Beberapa baris bermasalah atau format file tidak sesuai template. Unduh daftar baris gagal untuk diperbaiki.',
    },
    validation: {
        icon: AlertTriangle,
        defaultTitle: 'Perubahan ditolak',
        defaultMessage: 'Periksa kembali isian formulir yang ditandai merah.',
    },
};

export interface ErrorStateProps {
    pattern?: ErrorStatePattern;
    title?: string;
    message?: string;
    correlationId?: string | null;
    onRetry?: () => void;
    retryLabel?: string;
    className?: string;
}

/**
 * Layar 49 — Kondisi Error standar (inline/card).
 */
export function ErrorState({
    pattern = 'validation',
    title,
    message,
    correlationId,
    onRetry,
    retryLabel = 'Coba lagi',
    className,
}: ErrorStateProps) {
    const [copied, setCopied] = useState(false);
    const config = PATTERN_CONFIG[pattern];
    const Icon = config.icon;

    const handleCopy = () => {
        if (!correlationId || typeof navigator === 'undefined') {
            return;
        }
        navigator.clipboard?.writeText(correlationId);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <Alert variant="destructive" className={cn('border-red-300 bg-red-50 text-red-900', className)}>
            <Icon className="h-4 w-4 text-red-600" />
            <AlertTitle className="font-semibold text-red-900">
                {title ?? config.defaultTitle}
            </AlertTitle>
            <AlertDescription className="mt-1 space-y-2 text-red-800">
                <p>{message ?? config.defaultMessage}</p>
                {correlationId && (
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <code className="rounded bg-red-100 px-2 py-0.5 font-mono text-xs font-semibold text-red-900">
                            {correlationId}
                        </code>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-7 border-red-300 bg-background px-2 text-xs text-red-900 hover:bg-red-100"
                            onClick={handleCopy}
                        >
                            {copied ? (
                                <>
                                    <Check className="mr-1 h-3 w-3" /> Tersalin
                                </>
                            ) : (
                                <>
                                    <Copy className="mr-1 h-3 w-3" /> Salin Kode
                                </>
                            )}
                        </Button>
                    </div>
                )}
                {onRetry && (
                    <div className="pt-1">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="h-7 border-red-300 bg-background text-xs text-red-900 hover:bg-red-100"
                            onClick={onRetry}
                        >
                            <RefreshCw className="mr-1 h-3 w-3" />
                            {retryLabel}
                        </Button>
                    </div>
                )}
            </AlertDescription>
        </Alert>
    );
}
