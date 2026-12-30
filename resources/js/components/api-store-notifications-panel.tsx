import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatInteger } from '@/utils/format';
import { Link } from '@inertiajs/react';
import { AlertTriangle, Bell, CheckCircle2, ChevronDown, ChevronUp, ExternalLink, Info, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

export interface ApiStoreNotificationRow {
    store_id: number;
    store_name: string;
    platform: string;
    sync_mode: 'api_active' | 'hybrid_fallback' | string;
    pending_process_count: number;
    missing_resi_count: number;
    token_status: 'expired' | 'warning_h14' | 'ok' | 'unknown' | string;
    token_days_remaining: number | null;
    is_h14_warning: boolean;
    failed_webhook_count: number;
    latest_webhook_code: string | null;
    needs_action: boolean;
}

interface ApiStoreNotificationsPanelProps {
    notifications?: ApiStoreNotificationRow[];
    isAdmin?: boolean;
}

export function ApiStoreNotificationsPanel({
    notifications = [],
    isAdmin = false,
}: ApiStoreNotificationsPanelProps) {
    const [collapsed, setCollapsed] = useState(false);
    const [onlyNeedsAction, setOnlyNeedsAction] = useState(true);

    if (notifications.length === 0) {
        return null;
    }

    const actionCount = notifications.filter((item) => item.needs_action).length;
    const displayedRows = onlyNeedsAction
        ? notifications.filter((item) => item.needs_action)
        : notifications;

    return (
        <Card className="border-amber-200/80 bg-amber-50/30 dark:border-amber-900/50 dark:bg-amber-950/10">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <Bell className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                        <CardTitle className="text-base">
                            Notifikasi Toko API &amp; Hybrid ({notifications.length} toko)
                        </CardTitle>
                        {actionCount > 0 ? (
                            <Badge variant="destructive" className="text-xs">
                                {actionCount} perlu tindakan
                            </Badge>
                        ) : (
                            <Badge variant="secondary" className="text-xs">
                                Semua aman
                            </Badge>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={onlyNeedsAction ? 'default' : 'outline'}
                            onClick={() => setOnlyNeedsAction((prev) => !prev)}
                        >
                            {onlyNeedsAction ? 'Hanya yang perlu tindakan' : 'Semua toko API'}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={() => setCollapsed((prev) => !prev)}
                            aria-label={collapsed ? 'Tampilkan panel notifikasi' : 'Ciutkan panel notifikasi'}
                        >
                            {collapsed ? <ChevronDown className="h-4 w-4" /> : <ChevronUp className="h-4 w-4" />}
                        </Button>
                    </div>
                </div>
                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <Info className="h-3.5 w-3.5 shrink-0" />
                    Catatan: Penerimaan awal pesanan tetap dilakukan di Seller Centre marketplace.
                </p>
            </CardHeader>

            {!collapsed && (
                <CardContent className="pt-0">
                    {displayedRows.length === 0 ? (
                        <div className="flex items-center gap-2 rounded-lg border bg-background/80 p-3 text-sm text-muted-foreground">
                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                            <span>Tidak ada toko API/Hybrid yang memerlukan tindakan saat ini.</span>
                        </div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {displayedRows.map((row) => (
                                <div
                                    key={row.store_id}
                                    className="flex flex-col justify-between gap-2.5 rounded-lg border bg-background p-3 shadow-xs"
                                >
                                    <div className="space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <div className="font-medium leading-tight">{row.store_name}</div>
                                                <div className="text-xs capitalize text-muted-foreground">
                                                    {row.platform}
                                                </div>
                                            </div>
                                            <Badge variant={row.sync_mode === 'api_active' ? 'default' : 'secondary'}>
                                                {row.sync_mode === 'api_active' ? 'API Aktif' : 'Hybrid Fallback'}
                                            </Badge>
                                        </div>

                                        <div className="space-y-1 text-xs">
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">Menunggu proses:</span>
                                                <span className="font-semibold tabular-nums">
                                                    {formatInteger(row.pending_process_count)} pesanan
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">Belum ada no. resi:</span>
                                                <span
                                                    className={`font-semibold tabular-nums ${
                                                        row.missing_resi_count > 0 ? 'text-amber-600 dark:text-amber-400' : ''
                                                    }`}
                                                >
                                                    {formatInteger(row.missing_resi_count)} pesanan
                                                </span>
                                            </div>
                                            <div className="flex items-center justify-between">
                                                <span className="text-muted-foreground">Status token:</span>
                                                {row.token_status === 'expired' ? (
                                                    <span className="inline-flex items-center gap-1 font-semibold text-destructive">
                                                        <ShieldAlert className="h-3.5 w-3.5" />
                                                        Kedaluwarsa
                                                    </span>
                                                ) : row.token_status === 'warning_h14' ? (
                                                    <span className="inline-flex items-center gap-1 font-semibold text-amber-600 dark:text-amber-400">
                                                        <AlertTriangle className="h-3.5 w-3.5" />
                                                        H-{row.token_days_remaining ?? 0}
                                                    </span>
                                                ) : row.token_status === 'ok' ? (
                                                    <span className="font-medium text-emerald-600 dark:text-emerald-400">
                                                        Aktif ({row.token_days_remaining ?? '-'} hari)
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">Belum diatur</span>
                                                )}
                                            </div>
                                            {row.failed_webhook_count > 0 && (
                                                <div className="flex items-center justify-between text-destructive">
                                                    <span>Gagal webhook:</span>
                                                    <span className="font-semibold tabular-nums">
                                                        {formatInteger(row.failed_webhook_count)}
                                                        {row.latest_webhook_code ? ` (${row.latest_webhook_code})` : ''}
                                                    </span>
                                                </div>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2 border-t pt-2">
                                        <Link
                                            href={`/penjualan?store_id=${row.store_id}`}
                                            className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                        >
                                            Buka Penjualan
                                            <ExternalLink className="h-3 w-3" />
                                        </Link>
                                        {isAdmin && (
                                            <Link
                                                href="/pengaturan/pengguna"
                                                className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                                            >
                                                Kelola Toko
                                            </Link>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </CardContent>
            )}
        </Card>
    );
}
