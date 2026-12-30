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

interface SaleRow {
    id: number;
    no_pesanan: string;
    store_id: number;
    store_name: string;
    store_sync_mode?: string;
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
    stores: Array<{ id: number; name: string; platform: string }>;
    couriers: Array<{ id: number; official_name: string }>;
    isAdmin: boolean;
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

const statusLabels: Record<string, string> = {
    sedang_diproses: 'Sedang Diproses',
    sedang_dikirim: 'Sedang Dikirim',
    pesanan_selesai: 'Pesanan Selesai',
    retur: 'Retur',
    dibatalkan: 'Dibatalkan',
    menunggu_packing: 'Menunggu Packing',
    proses_packing: 'Proses Packing',
    diterima_kurir: 'Diterima Kurir',
};

export default function Sales({
    orders,
    summary,
    tabCounts,
    stores,
    couriers,
    isAdmin,
    filters,
}: SalesProps) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [search, setSearch] = useState(filters.search);
    const [detailOrderId, setDetailOrderId] = useState<number | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/penjualan',
            { ...filters, ...patch },
            { preserveState: true, replace: true }
        );
    };

    const toggleSelectAll = (checked: boolean) => {
        setSelectedIds(checked ? orders.data.map((o) => o.id) : []);
    };

    const toggleSelectOne = (id: number, checked: boolean) => {
        setSelectedIds((prev) =>
            checked ? [...prev, id] : prev.filter((item) => item !== id)
        );
    };

    const handleBulkComplete = () => {
        if (selectedIds.length === 0) return;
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
                            disabled={selectedIds.length === 0}
                            onClick={handleBulkComplete}
                        >
                            Ubah status ({selectedIds.length} dipilih)
                        </Button>
                        {selectedIds.length > 0 && (
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setDeleteDialogOpen(true)}
                            >
                                <Trash2 className="mr-2 h-4 w-4" />
                                Hapus Terpilih ({selectedIds.length})
                            </Button>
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
                                            checked={selectedIds.length === orders.data.length && orders.data.length > 0}
                                            onCheckedChange={(c) => toggleSelectAll(Boolean(c))}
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
                                        </td>
                                        <td className="px-3 py-2.5 text-xs text-muted-foreground">
                                            {formatDateWIB(row.tanggal)} · {row.age_days}h
                                        </td>
                                        <td className="max-w-xs truncate px-3 py-2.5">{row.products_summary}</td>
                                        <td className="px-3 py-2.5 text-xs">
                                            <div>{row.courier_name}</div>
                                            <div className="font-mono text-[11px] text-muted-foreground">
                                                {row.no_resi ? row.no_resi : 'Resi belum terbit'}
                                            </div>
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <Badge variant="outline" className="text-xs">
                                                {statusLabels[row.status_gudang] ?? row.status_gudang}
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
                                                    {statusLabels[row.status_pesanan] ?? row.status_pesanan}
                                                </Badge>
                                                {row.is_monitor && (
                                                    <Badge className="bg-amber-100 text-amber-800">Dipantau</Badge>
                                                )}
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
        </AppLayout>
    );
}
