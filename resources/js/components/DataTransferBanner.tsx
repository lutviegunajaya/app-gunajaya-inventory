import { useEffect, useState } from 'react';

export interface DataTransferItem {
    id: number;
    user_id: number;
    type: string;
    status: 'pending' | 'processing' | 'completed' | 'failed';
    total_rows: number;
    processed_rows: number;
    failed_rows: number;
    error_summary: { message?: string } | null;
    meta: Record<string, unknown> | null;
    has_download: boolean;
    download_url: string | null;
    completed_at: string | null;
    created_at: string | null;
}

interface DataTransferBannerProps {
    transferId: number | null;
    onCompleted?: (transfer: DataTransferItem) => void;
    onDismiss?: () => void;
}

export default function DataTransferBanner({
    transferId,
    onCompleted,
    onDismiss,
}: DataTransferBannerProps) {
    const [transfer, setTransfer] = useState<DataTransferItem | null>(null);

    useEffect(() => {
        if (!transferId) {
            setTransfer(null);
            return;
        }

        let cancelled = false;
        let timer: ReturnType<typeof setInterval> | null = null;

        const fetchStatus = async () => {
            try {
                const res = await fetch(`/data-transfers/${transferId}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok || cancelled) return;
                const data: DataTransferItem = await res.json();
                setTransfer(data);

                if (data.status === 'completed' || data.status === 'failed') {
                    if (timer) clearInterval(timer);
                    if (data.status === 'completed' && onCompleted) {
                        onCompleted(data);
                    }
                }
            } catch {
                // ignore transient polling errors
            }
        };

        fetchStatus();
        timer = setInterval(fetchStatus, 3000);

        return () => {
            cancelled = true;
            if (timer) clearInterval(timer);
        };
    }, [transferId, onCompleted]);

    if (!transfer) return null;

    const isPending = transfer.status === 'pending' || transfer.status === 'processing';
    const isFailed = transfer.status === 'failed';
    const progress =
        transfer.total_rows > 0
            ? Math.min(100, Math.round((transfer.processed_rows / transfer.total_rows) * 100))
            : null;

    return (
        <div
            className={`rounded-lg border p-4 text-sm ${
                isFailed
                    ? 'border-red-300 bg-red-50 text-red-900'
                    : isPending
                      ? 'border-blue-300 bg-blue-50 text-blue-900'
                      : 'border-emerald-300 bg-emerald-50 text-emerald-900'
            }`}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="space-y-1">
                    <div className="font-semibold">
                        {transfer.status === 'pending' && 'Menunggu antrean proses...'}
                        {transfer.status === 'processing' && 'Sedang memproses data di latar belakang...'}
                        {transfer.status === 'completed' && 'Proses latar belakang selesai.'}
                        {transfer.status === 'failed' && 'Proses latar belakang gagal.'}
                    </div>
                    {transfer.total_rows > 0 && (
                        <div className="text-xs opacity-80">
                            Progres: {transfer.processed_rows} / {transfer.total_rows} baris
                            {progress !== null ? ` (${progress}%)` : ''}
                            {transfer.failed_rows > 0 ? ` • ${transfer.failed_rows} baris gagal` : ''}
                        </div>
                    )}
                    {isFailed && transfer.error_summary?.message && (
                        <div className="text-xs text-red-700">{transfer.error_summary.message}</div>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    {transfer.has_download && transfer.download_url && (
                        <a
                            href={transfer.download_url}
                            className="inline-flex items-center rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700"
                        >
                            Unduh File
                        </a>
                    )}
                    {!isPending && onDismiss && (
                        <button
                            type="button"
                            onClick={onDismiss}
                            className="rounded-md border border-current px-2.5 py-1 text-xs opacity-75 hover:opacity-100"
                        >
                            Tutup
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
}
