import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDateWIB, formatRupiah } from '@/utils/format';
import { Head, router } from '@inertiajs/react';
import { Search, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import { OrderDetailModal } from './components/OrderDetailModal';
import { getOrderStatusLabel } from './utils/orderStatusLabels';

interface SaleRow {
    id: number;
    no_pesanan: string;
    store_id: number;
    store_name: string;
    store_sync_mode?: string;
    store_allow_api_arrange_shipment?: boolean;
    store_allow_api_bulk_arrange_shipment?: boolean;
    store_last_synced_at?: string | null;
    label_locked?: boolean;
    label_print_count?: number;
    label_last_printed_at?: string | null;
    platform: string;
    cs_id: number;
    cs_name: string;
    tanggal: string;
    age_days: number;
    products_summary: string;
    courier_name: string;
    no_resi: string | null;
    status_gudang: string;
    status_pesanan: string;
    total_jual: number;
    net_profit: number;
    is_ad_synced: boolean;
    is_monitor: boolean;
    warning_type: string;
}

interface SalesProps {
    orders: {
        data: SaleRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    summary: {
        total_orders: number;
        gmv: number;
        profit_in_transit: number;
        profit_completed: number;
        monitor_count: number;
    };
    tabCounts: Record<string, number>;
    stores: Array<{ id: number; name: string; platform: string; sync_mode?: string; last_synced_at?: string | null }>;
    couriers: Array<{ id: number; official_name: string }>;
    isAdmin: boolean;
    activePrintSetting?: { id: number; name: string; paper_size: string; printer_type: string } | null;
    filters: {
        store_id: string;
        date_from: string;
        date_to: string;
        courier_id: string;
        search: string;
        tab: string;
        group_by: string;
    };
}

export default function Sales({
    orders,
    summary,
    tabCounts,
    stores,
    couriers,
    isAdmin,
    activePrintSetting,
    filters,
}: SalesProps) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [search, setSearch] = useState(filters.search);
    const [detailOrderId, setDetailOrderId] = useState<number | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);
    const [bulkPrintOpen, setBulkPrintOpen] = useState(false);
    const [thermalMode, setThermalMode] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        const saved = window.localStorage.getItem('sales_bulk_print_thermal_mode');
        return saved === null ? true : saved === 'true';
    });
    const [paperSize, setPaperSize] = useState<string>(() => {
        if (typeof window === 'undefined') return '80mm';
        return window.localStorage.getItem('sales_bulk_print_paper_size') || activePrintSetting?.paper_size || '80mm';
    });
    const [isPrinting, setIsPrinting] = useState(false);
    const [printError, setPrintError] = useState<string | null>(null);
    const [reprintConfirmOpen, setReprintConfirmOpen] = useState(false);
    const [reprintOrders, setReprintOrders] = useState<Array<{ id: number; no_pesanan: string; label_print_count: number }>>([]);
    const [singleReprintRow, setSingleReprintRow] = useState<SaleRow | null>(null);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/penjualan',
            { ...filters, ...patch },
            { preserveState: true, replace: true }
        );
    };

    const pageIds = orders.data.map((o) => o.id);
    const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));
    const somePageSelected = pageIds.some((id) => selectedIds.includes(id)) && !allPageSelected;

    const toggleSelectAll = (checked: boolean) => {
        if (checked) {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...pageIds])));
        } else {
            setSelectedIds((prev) => prev.filter((id) => !pageIds.includes(id)));
        }
    };

    const toggleSelectOne = (id: number, checked: boolean) => {
        setSelectedIds((prev) =>
            checked ? [...prev, id] : prev.filter((item) => item !== id)
        );
    };

    const selectedOrders = orders.data.filter((o) => selectedIds.includes(o.id));
    const selectedBreakdown = {
        manual: selectedOrders.filter((o) => !o.store_sync_mode || o.store_sync_mode === 'manual_only').length,
        hybrid: selectedOrders.filter((o) => o.store_sync_mode === 'hybrid_fallback').length,
        hybridFallbackPerluDiproses: selectedOrders.filter(
            (o) => o.store_sync_mode === 'hybrid_fallback' && o.status_pesanan === 'perlu_diproses'
        ).length,
        apiActive: selectedOrders.filter((o) => o.store_sync_mode === 'api_active').length,
        labelLocked: selectedOrders.filter((o) => Boolean(o.label_locked)).length,
    };
    const uniqueSelectedStoreIds = Array.from(new Set(selectedOrders.map((o) => o.store_id)));
    const uniqueSelectedCouriers = Array.from(new Set(selectedOrders.map((o) => o.courier_name)));
    const isSedangDiprosesTab = filters.tab === 'sedang_diproses';
    const canBulkPrintResi =
        isSedangDiprosesTab &&
        selectedOrders.length > 0 &&
        uniqueSelectedStoreIds.length === 1 &&
        uniqueSelectedCouriers.length === 1;

    const bulkPrintGuardReason = !isSedangDiprosesTab
        ? 'Bulk Print Resi hanya aktif di tab Sedang Diproses'
        : selectedOrders.length === 0
          ? 'Pilih minimal 1 order'
          : uniqueSelectedStoreIds.length > 1
            ? 'Pilih order dari 1 toko yang sama'
            : uniqueSelectedCouriers.length > 1
              ? 'Pilih order dengan 1 ekspedisi yang sama'
              : null;

    const handleThermalModeChange = (checked: boolean) => {
        setThermalMode(checked);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem('sales_bulk_print_thermal_mode', String(checked));
        }
    };

    const handlePaperSizeChange = (value: string) => {
        setPaperSize(value);
        if (typeof window !== 'undefined') {
            window.localStorage.setItem('sales_bulk_print_paper_size', value);
        }
    };

    const executeBulkPrint = async (orderIdsToPrint: number[], allowReprint = false) => {
        if (orderIdsToPrint.length === 0) return;
        setIsPrinting(true);
        setPrintError(null);

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
            const res = await fetch('/penjualan/batch-label-pdf', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    order_ids: orderIdsToPrint,
                    paper_size: paperSize,
                    thermal_mode: thermalMode,
                    allow_reprint: allowReprint,
                }),
            });

            if (res.status === 409) {
                const data = await res.json();
                if (data.requires_reprint_confirmation) {
                    setReprintOrders(data.reprint_orders ?? []);
                    setReprintConfirmOpen(true);
                    return;
                }
            }

            if (!res.ok) {
                const data = await res.json().catch(() => ({}));
                setPrintError(data.message || 'Gagal mengunduh batch label PDF.');
                return;
            }

            const blob = await res.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `batch-labels-${paperSize}-${new Date().toISOString().slice(0, 10)}.zip`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(url);

            setReprintConfirmOpen(false);
            setBulkPrintOpen(false);
            router.reload({ only: ['orders'] });
        } catch {
            setPrintError('Terjadi kesalahan jaringan saat mengunduh label.');
        } finally {
            setIsPrinting(false);
        }
    };

    const isSingleStoreFiltered = Boolean(filters.store_id && filters.store_id !== 'all');

    const triggerSinglePrintDownload = (row: SaleRow) => {
        window.open(`/penjualan/orders/${row.id}/label-pdf`, '_blank', 'noopener');
        setTimeout(() => router.reload({ only: ['orders'] }), 1200);
    };

    const handleSinglePrint = (row: SaleRow) => {
        if (!isSingleStoreFiltered || row.label_locked || row.status_pesanan === 'dibatalkan') return;
        const count = row.label_print_count ?? 0;
        if (count > 0) {
            setSingleReprintRow(row);
            return;
        }
        triggerSinglePrintDownload(row);
    };

    const hasSelectedApiActive = selectedBreakdown.apiActive > 0;
    const bulkStatusBlocked = !isAdmin && hasSelectedApiActive;
    const selectedStoreIds = Array.from(new Set(selectedOrders.map((o) => o.store_id)));
    const canBulkArrangeShipment =
        selectedStoreIds.length === 1 &&
        selectedOrders.length > 0 &&
        selectedOrders.every(
            (o) =>
                (o.store_sync_mode === 'hybrid_fallback' || o.store_sync_mode === 'api_active') &&
                Boolean(o.store_allow_api_arrange_shipment) &&
                Boolean(o.store_allow_api_bulk_arrange_shipment) &&
                !o.label_locked &&
                o.status_pesanan !== 'dibatalkan'
        );

    const handleBulkArrangeShipment = async () => {
        if (!canBulkArrangeShipment) return;
        const csrfToken =
            document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        try {
            const response = await fetch('/penjualan/orders/bulk-arrange-shipment', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ order_ids: selectedIds }),
            });
            const data = await response.json().catch(() => null);
            alert(
                data?.message ??
                    'Konektor Bulk Atur Pengiriman (API) masih 501 not_implemented / belum aktif.'
            );
        } catch {
            alert('Gagal menghubungi endpoint Bulk Atur Pengiriman (API).');
        }
    };

    const handleBulkComplete = () => {
        if (selectedIds.length === 0 || bulkStatusBlocked) return;
        router.post(
            '/penjualan/ubah-status-massal-pilihan',
            { order_ids: selectedIds, status: 'pesanan_selesai' },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedIds([]),
            }
        );
    };

    const tabs = [
        { key: 'all', label: `Semua ${tabCounts.all ?? 0}` },
        { key: 'perlu_diproses', label: `Perlu Diproses ${tabCounts.perlu_diproses ?? 0}` },
        { key: 'sedang_diproses', label: `Sedang Diproses ${tabCounts.sedang_diproses ?? 0}` },
        { key: 'sedang_dikirim', label: `Sedang Dikirim ${tabCounts.sedang_dikirim ?? 0}` },
        { key: 'pesanan_selesai', label: `Pesanan Selesai ${tabCounts.pesanan_selesai ?? 0}` },
        { key: 'retur', label: `Retur ${tabCounts.retur ?? 0}` },
        { key: 'perlu_dipantau', label: `Perlu Dipantau ${tabCounts.perlu_dipantau ?? 0}` },
        { key: 'rts_followup', label: `Follow-up RTS ${tabCounts.rts_followup ?? 0}` },
        { key: 'arsip_evaluasi', label: `Arsip Evaluasi ${tabCounts.arsip_evaluasi ?? 0}` },
    ];

    return (
        <AppLayout>
            <Head title="Penjualan" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Penjualan</h1>
                        <p className="text-sm text-muted-foreground">
                            Data penjualan dan status pesanan marketplace dalam satu halaman.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            variant="outline"
                            onClick={() => router.visit('/penjualan/ubah-status-massal')}
                        >
                            <Upload className="mr-2 h-4 w-4" />
                            Unggah CSV status
                        </Button>
                        <Button
                            disabled={selectedIds.length === 0 || bulkStatusBlocked}
                            title={bulkStatusBlocked ? 'Order mode API Aktif mengikuti status dari API/webhook' : undefined}
                            onClick={handleBulkComplete}
                        >
                            {bulkStatusBlocked
                                ? 'Status mengikuti API'
                                : `Ubah status (${selectedIds.length} dipilih)`}
                        </Button>
                        {selectedIds.length > 0 && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!canBulkPrintResi}
                                    title={bulkPrintGuardReason ?? 'Buka preview Bulk Print Resi'}
                                    onClick={() => {
                                        setPrintError(null);
                                        setBulkPrintOpen(true);
                                    }}
                                >
                                    Bulk Print Resi ({selectedIds.length})
                                </Button>
                                {bulkPrintGuardReason && (
                                    <span className="text-xs text-amber-600">{bulkPrintGuardReason}</span>
                                )}
                                {canBulkArrangeShipment && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={handleBulkArrangeShipment}
                                        title="Kerangka Bulk Atur Pengiriman (API) - konektor live masih 501 not_implemented"
                                    >
                                        Bulk Atur Pengiriman (API · 501)
                                    </Button>
                                )}
                                <span className="text-xs text-muted-foreground">
                                    {activePrintSetting
                                        ? `Printer: ${activePrintSetting.name} (${activePrintSetting.paper_size})`
                                        : 'Ukuran label mengikuti PDF bawaan Shopee/TikTok'}
                                </span>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() => setDeleteDialogOpen(true)}
                                >
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    Hapus Terpilih ({selectedIds.length})
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {/* Filter Bar */}
                <div className="grid gap-3 md:grid-cols-5">
                    <Select
                        value={String(filters.store_id)}
                        onValueChange={(val) => applyFilter({ store_id: val })}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Pilih Toko" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua toko ({stores.length})</SelectItem>
                            {stores.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <div className="flex items-center gap-1.5">
                        <Input
                            type="date"
                            value={filters.date_from}
                            onChange={(e) => applyFilter({ date_from: e.target.value })}
                        />
                        <Input
                            type="date"
                            value={filters.date_to}
                            onChange={(e) => applyFilter({ date_to: e.target.value })}
                        />
                    </div>

                    <Select
                        value={String(filters.courier_id)}
                        onValueChange={(val) => applyFilter({ courier_id: val })}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Semua kurir" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua kurir</SelectItem>
                            {couriers.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.official_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <div className="relative">
                        <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                        <Input
                            className="pl-8"
                            placeholder="Ketik atau scan resi"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && applyFilter({ search })}
                        />
                    </div>

                    <Select
                        value={filters.group_by}
                        onValueChange={(val) => applyFilter({ group_by: val })}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Kelompokkan" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="none">Tanpa kelompok</SelectItem>
                            <SelectItem value="store">Per toko</SelectItem>
                            {isAdmin && <SelectItem value="cs">Per CS</SelectItem>}
                        </SelectContent>
                    </Select>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground">
                    <span>
                        Filter tanggal aktif: <strong className="text-foreground">{filters.date_from}</strong> s/d{' '}
                        <strong className="text-foreground">{filters.date_to}</strong> (otomatis 30 hari terakhir jika kosong)
                    </span>
                </div>

                {/* Summary Cards */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold">{summary.total_orders}</div>
                            <div className="text-xs text-muted-foreground">order sesuai filter</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold">{formatRupiah(summary.gmv)}</div>
                            <div className="text-xs text-muted-foreground">omzet (GMV)</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold">{formatRupiah(summary.profit_in_transit)}</div>
                            <div className="text-xs text-muted-foreground">laba pesanan sedang dikirim</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold">{formatRupiah(summary.profit_completed)}</div>
                            <div className="text-xs text-muted-foreground">laba pesanan selesai</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold">{summary.monitor_count}</div>
                            <div className="text-xs text-muted-foreground">perlu dipantau</div>
                        </CardContent>
                    </Card>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-4 border-b text-sm">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => applyFilter({ tab: t.key })}
                            className={`pb-2 font-medium transition-colors ${
                                filters.tab === t.key
                                    ? 'border-b-2 border-primary text-primary'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                {/* Mixed-Store Selection Breakdown */}
                {selectedIds.length > 0 && (
                    <div className="flex flex-wrap items-center gap-2 rounded-md border bg-muted/40 px-3 py-2 text-xs">
                        <span className="font-medium text-foreground">
                            Rincian {selectedIds.length} order terpilih:
                        </span>
                        {selectedBreakdown.manual > 0 && (
                            <Badge variant="outline" className="bg-background">
                                Manual: {selectedBreakdown.manual} (bisa diproses)
                            </Badge>
                        )}
                        {selectedBreakdown.hybrid > 0 && (
                            <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-800">
                                Hybrid: {selectedBreakdown.hybrid}
                                {selectedBreakdown.hybridFallbackPerluDiproses > 0
                                    ? ` (${selectedBreakdown.hybridFallbackPerluDiproses} fallback perlu_diproses → sedang_diproses)`
                                    : ' (bisa diproses manual)'}
                            </Badge>
                        )}
                        {selectedBreakdown.apiActive > 0 && (
                            <Badge variant="outline" className="border-red-300 bg-red-50 text-red-800">
                                API Aktif: {selectedBreakdown.apiActive}{' '}
                                {isAdmin ? '(Admin Override)' : '(Terkunci API)'}
                            </Badge>
                        )}
                        {selectedBreakdown.labelLocked > 0 && (
                            <Badge variant="destructive">
                                Label Terkunci (Batal): {selectedBreakdown.labelLocked}
                            </Badge>
                        )}
                    </div>
                )}

                {/* Table */}
                {orders.data.length === 0 ? (
                    <EmptyState
                        title="Belum ada data penjualan"
                        description="Tidak ada order yang cocok dengan filter saat ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-md border bg-card">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="w-10 px-3 py-2.5">
                                        <Checkbox
                                            checked={allPageSelected ? true : somePageSelected ? 'indeterminate' : false}
                                            onCheckedChange={(c) => toggleSelectAll(Boolean(c))}
                                            aria-label="Pilih semua baris di halaman ini"
                                        />
                                    </th>
                                    <th className="px-3 py-2.5">No. pesanan</th>
                                    <th className="px-3 py-2.5">Toko</th>
                                    <th className="px-3 py-2.5">Tgl · umur</th>
                                    <th className="px-3 py-2.5">Produk</th>
                                    <th className="px-3 py-2.5">Kurir / resi</th>
                                    <th className="px-3 py-2.5">Gudang</th>
                                    <th className="px-3 py-2.5">Status</th>
                                    <th className="px-3 py-2.5 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {orders.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className={`cursor-pointer hover:bg-muted/40 ${
                                            row.is_monitor ? 'bg-amber-50/70' : ''
                                        }`}
                                        onClick={() => {
                                            setDetailOrderId(row.id);
                                            setDetailOpen(true);
                                        }}
                                    >
                                        <td
                                            className="px-3 py-2.5"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <Checkbox
                                                checked={selectedIds.includes(row.id)}
                                                onCheckedChange={(c) => toggleSelectOne(row.id, Boolean(c))}
                                            />
                                        </td>
                                        <td className="px-3 py-2.5 font-mono text-xs font-medium">{row.no_pesanan}</td>
                                        <td className="px-3 py-2.5">
                                            <div className="flex items-center gap-1.5">
                                                <span>{row.store_name}</span>
                                                {row.store_sync_mode && (
                                                    <Badge variant="outline" className="px-1.5 py-0 text-[10px] font-normal">
                                                        {row.store_sync_mode === 'api_active'
                                                            ? 'API'
                                                            : row.store_sync_mode === 'hybrid_fallback'
                                                              ? 'Hybrid'
                                                              : 'Manual'}
                                                    </Badge>
                                                )}
                                            </div>
                                            {row.store_last_synced_at && (
                                                <div className="mt-0.5 text-[10px] text-muted-foreground">
                                                    Sync: {formatDateWIB(row.store_last_synced_at)}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-3 py-2.5 text-xs text-muted-foreground">
                                            {formatDateWIB(row.tanggal)} · {row.age_days}h
                                        </td>
                                        <td className="max-w-xs truncate px-3 py-2.5">{row.products_summary}</td>
                                        <td className="px-3 py-2.5 text-xs">
                                            <div>{row.courier_name}</div>
                                            <div className="font-mono text-[11px] text-muted-foreground">
                                                {row.no_resi ? row.no_resi : 'Menunggu resi / proses di Seller Centre'}
                                            </div>
                                            <div className="mt-1 flex flex-wrap items-center gap-1.5">
                                                {(row.label_print_count ?? 0) > 0 ? (
                                                    <Badge
                                                        variant="secondary"
                                                        className="text-[10px]"
                                                        title={
                                                            row.label_last_printed_at
                                                                ? `Terakhir dicetak: ${new Date(row.label_last_printed_at).toLocaleString('id-ID')}`
                                                                : undefined
                                                        }
                                                    >
                                                        Sudah Dicetak ({row.label_print_count}x)
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="outline" className="text-[10px] text-muted-foreground">
                                                        Belum Dicetak
                                                    </Badge>
                                                )}
                                                {!row.label_locked && row.status_pesanan !== 'dibatalkan' && (
                                                    <button
                                                        type="button"
                                                        disabled={!isSingleStoreFiltered}
                                                        title={
                                                            isSingleStoreFiltered
                                                                ? 'Cetak resi satuan'
                                                                : 'Filter per toko terlebih dahulu untuk mencetak resi'
                                                        }
                                                        onClick={() => handleSinglePrint(row)}
                                                        className={
                                                            isSingleStoreFiltered
                                                                ? 'text-[11px] font-medium text-blue-600 hover:underline'
                                                                : 'cursor-not-allowed text-[11px] text-muted-foreground/60'
                                                        }
                                                    >
                                                        Cetak Resi
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <Badge variant="outline" className="text-xs">
                                                {getOrderStatusLabel(row.status_gudang)}
                                            </Badge>
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <div className="flex items-center gap-1">
                                                <Badge
                                                    variant={
                                                        row.status_pesanan === 'retur'
                                                            ? 'destructive'
                                                            : row.status_pesanan === 'pesanan_selesai'
                                                              ? 'default'
                                                              : 'secondary'
                                                    }
                                                >
                                                    {getOrderStatusLabel(row.status_pesanan)}
                                                </Badge>
                                                {row.is_monitor && (
                                                    <Badge className="bg-amber-100 text-amber-800">Dipantau</Badge>
                                                )}
                                                {row.label_locked && (
                                                    <Badge variant="destructive" className="text-[10px]">
                                                        Label Terkunci (Batal)
                                                    </Badge>
                                                )}
                                                {(row.store_sync_mode === 'hybrid_fallback' ||
                                                    row.store_sync_mode === 'api_active') &&
                                                    (row.store_allow_api_arrange_shipment ? (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-6 px-2 text-[11px]"
                                                            onClick={async (e) => {
                                                                e.stopPropagation();
                                                                const res = await fetch(
                                                                    `/penjualan/orders/${row.id}/arrange-shipment`,
                                                                    {
                                                                        method: 'POST',
                                                                        headers: {
                                                                            'Content-Type': 'application/json',
                                                                            'X-CSRF-TOKEN':
                                                                                document
                                                                                    .querySelector('meta[name="csrf-token"]')
                                                                                    ?.getAttribute('content') ?? '',
                                                                        },
                                                                    }
                                                                );
                                                                const data = await res.json().catch(() => ({}));
                                                                window.alert(data.message ?? 'Konektor Atur Pengiriman belum tersedia.');
                                                            }}
                                                        >
                                                            Atur Pengiriman
                                                        </Button>
                                                    ) : (
                                                        <span className="text-[11px] text-muted-foreground">
                                                            Penerimaan awal &amp; atur kirim masih di Seller Centre
                                                        </span>
                                                    ))}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2.5 text-right font-medium">{formatRupiah(row.total_jual)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Pagination */}
                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span>
                        Menampilkan {orders.from ?? 0} sampai {orders.to ?? 0} dari {orders.total}
                    </span>
                    <div className="flex gap-1">
                        {orders.links.map((link, idx) => (
                            <Button
                                key={idx}
                                size="sm"
                                variant={link.active ? 'default' : 'outline'}
                                disabled={!link.url}
                                onClick={() => link.url && router.visit(link.url)}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                </div>
            </div>

            <OrderDetailModal
                orderId={detailOrderId}
                open={detailOpen}
                onOpenChange={setDetailOpen}
                isAdmin={isAdmin}
                isSingleStoreFiltered={isSingleStoreFiltered}
                onUpdated={() => router.reload({ only: ['orders', 'summary', 'tabCounts'] })}
            />

            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Hapus Pesanan Terpilih</DialogTitle>
                        <DialogDescription>
                            Anda akan menghapus <strong>{selectedIds.length}</strong> pesanan terpilih. Stok produk dari pesanan yang masih aktif akan dikembalikan otomatis ke inventori.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={isDeleting}
                            onClick={() => setDeleteDialogOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={isDeleting}
                            onClick={() => {
                                setIsDeleting(true);
                                router.post(
                                    '/penjualan/hapus-massal',
                                    { order_ids: selectedIds },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setSelectedIds([]);
                                            setDeleteDialogOpen(false);
                                        },
                                        onFinish: () => setIsDeleting(false),
                                    },
                                );
                            }}
                        >
                            {isDeleting ? 'Menghapus...' : 'Ya, Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal Preview Bulk Print Resi */}
            <Dialog open={bulkPrintOpen} onOpenChange={setBulkPrintOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Preview Bulk Print Resi ({selectedOrders.length} order)</DialogTitle>
                        <DialogDescription>
                            Atur ukuran kertas dan mode termal sebelum mengunduh arsip ZIP label PDF.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="flex items-center gap-2 rounded-md border p-3">
                                <Checkbox
                                    id="thermal-mode-toggle"
                                    checked={thermalMode}
                                    onCheckedChange={(c) => handleThermalModeChange(Boolean(c))}
                                />
                                <label htmlFor="thermal-mode-toggle" className="cursor-pointer text-sm font-medium">
                                    Mode Print Termal
                                </label>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-medium text-muted-foreground">Ukuran Kertas Resi</label>
                                <Select value={paperSize} onValueChange={handlePaperSizeChange}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih ukuran kertas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="80mm">80mm / 8 cm (Thermal Continuous)</SelectItem>
                                        <SelectItem value="100x150">100 x 150 mm (A6 Thermal)</SelectItem>
                                        <SelectItem value="100x100">100 x 100 mm</SelectItem>
                                        <SelectItem value="58mm">58mm (Thermal Mini)</SelectItem>
                                        <SelectItem value="a4">A4 (4 Label per Halaman)</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        {selectedOrders.some((o) => !o.no_resi || o.label_locked) && (
                            <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-800">
                                Perhatian: Terdapat{' '}
                                {selectedOrders.filter((o) => !o.no_resi).length} order tanpa no. resi dan{' '}
                                {selectedOrders.filter((o) => o.label_locked).length} order dengan label terkunci (batal).
                                Order yang terkunci akan dilewati oleh server.
                            </div>
                        )}

                        {printError && (
                            <div className="rounded-md border border-destructive/50 bg-destructive/10 p-3 text-xs text-destructive">
                                {printError}
                            </div>
                        )}

                        <div className="max-h-60 overflow-y-auto rounded-md border">
                            <table className="w-full text-xs">
                                <thead className="bg-muted/50 text-left">
                                    <tr>
                                        <th className="px-3 py-2">No. Pesanan</th>
                                        <th className="px-3 py-2">No. Resi</th>
                                        <th className="px-3 py-2">Status Label</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {selectedOrders.map((o) => (
                                        <tr key={o.id}>
                                            <td className="px-3 py-2 font-medium">{o.no_pesanan}</td>
                                            <td className="px-3 py-2 font-mono">{o.no_resi || '-'}</td>
                                            <td className="px-3 py-2">
                                                <div className="flex flex-wrap gap-1">
                                                    {o.label_locked && (
                                                        <Badge variant="destructive" className="text-[10px]">
                                                            Terkunci
                                                        </Badge>
                                                    )}
                                                    {(o.label_print_count ?? 0) > 0 && (
                                                        <Badge variant="secondary" className="text-[10px]">
                                                            Sudah Dicetak ({o.label_print_count}x)
                                                        </Badge>
                                                    )}
                                                    {!o.label_locked && (o.label_print_count ?? 0) === 0 && (
                                                        <span className="text-muted-foreground">Siap Cetak</span>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setBulkPrintOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            type="button"
                            disabled={isPrinting || selectedIds.length === 0}
                            onClick={() => executeBulkPrint(selectedIds, false)}
                        >
                            {isPrinting ? 'Memproses...' : `Cetak ${selectedIds.length} Label`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Dialog Konfirmasi Reprint */}
            <Dialog open={reprintConfirmOpen} onOpenChange={setReprintConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Cetak Ulang Resi</DialogTitle>
                        <DialogDescription>
                            {reprintOrders.length} order berikut sudah pernah dicetak sebelumnya:
                        </DialogDescription>
                    </DialogHeader>
                    <div className="max-h-40 overflow-y-auto rounded-md border p-2 text-xs">
                        {reprintOrders.map((o) => (
                            <div key={o.id} className="flex items-center justify-between py-1">
                                <span className="font-mono font-medium">{o.no_pesanan}</span>
                                <Badge variant="secondary">Sudah Dicetak ({o.label_print_count}x)</Badge>
                            </div>
                        ))}
                    </div>
                    <DialogFooter className="flex-col gap-2 sm:flex-row">
                        <Button type="button" variant="outline" onClick={() => setReprintConfirmOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={isPrinting}
                            onClick={() => {
                                const reprintIdSet = new Set(reprintOrders.map((r) => r.id));
                                const freshIds = selectedIds.filter((id) => !reprintIdSet.has(id));
                                setReprintConfirmOpen(false);
                                if (freshIds.length > 0) {
                                    executeBulkPrint(freshIds, false);
                                } else {
                                    setPrintError('Semua order yang dipilih sudah pernah dicetak.');
                                }
                            }}
                        >
                            Kecualikan yang Sudah Dicetak
                        </Button>
                        <Button
                            type="button"
                            disabled={isPrinting}
                            onClick={() => executeBulkPrint(selectedIds, true)}
                        >
                            {isPrinting ? 'Memproses...' : 'Lanjutkan Cetak Ulang'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Dialog Konfirmasi Cetak Ulang Satuan */}
            <Dialog open={Boolean(singleReprintRow)} onOpenChange={(open) => !open && setSingleReprintRow(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Cetak Ulang Resi</DialogTitle>
                        <DialogDescription>
                            Resi untuk pesanan ini sudah pernah dicetak sebelumnya.
                        </DialogDescription>
                    </DialogHeader>
                    {singleReprintRow && (
                        <div className="space-y-2 rounded-md border p-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">No. Pesanan</span>
                                <span className="font-mono font-medium">{singleReprintRow.no_pesanan}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Jumlah Cetakan</span>
                                <Badge variant="secondary">Sudah Dicetak ({singleReprintRow.label_print_count ?? 0}x)</Badge>
                            </div>
                            {singleReprintRow.label_last_printed_at && (
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Terakhir Dicetak</span>
                                    <span>{new Date(singleReprintRow.label_last_printed_at).toLocaleString('id-ID')}</span>
                                </div>
                            )}
                        </div>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setSingleReprintRow(null)}>
                            Batal
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                const target = singleReprintRow;
                                setSingleReprintRow(null);
                                if (target) {
                                    triggerSinglePrintDownload(target);
                                }
                            }}
                        >
                            Lanjutkan Cetak Ulang
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
