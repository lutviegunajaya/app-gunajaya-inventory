import { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { PackageCheck, Search } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import PickingListModal from './components/PickingListModal';
import type { PickingListData, QueueOrder } from './types';

interface PaginatedOrders {
    data: QueueOrder[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Props {
    orders: PaginatedOrders;
    counts: {
        all: number;
        menunggu_packing: number;
        proses_packing: number;
        diterima_kurir: number;
    };
    nextSession: {
        label: string;
        target_iso: string;
    };
    overdueCount: number;
    selectableIds: number[];
    filters: {
        store_id?: string;
        courier_id?: string;
        tanggal?: string;
        search?: string;
        status_gudang?: string;
    };
    stores: { id: number; name: string; platform: string; sync_mode?: string }[];
    couriers: { id: number; official_name: string }[];
    activePrintSetting?: { id: number; name: string; paper_size: string; printer_type: string } | null;
}

export default function QueueIndex({
    orders,
    counts,
    nextSession,
    overdueCount,
    selectableIds,
    filters,
    stores,
    activePrintSetting,
    couriers,
}: Props) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [search, setSearch] = useState(filters.search ?? '');
    const [countdown, setCountdown] = useState('00:00:00');

    const [pickingOpen, setPickingOpen] = useState(false);
    const [pickingLoading, setPickingLoading] = useState(false);
    const [pickingData, setPickingData] = useState<PickingListData | null>(null);
    const [processingStart, setProcessingStart] = useState(false);

    useEffect(() => {
        const updateTimer = () => {
            const diff = Math.max(0, new Date(nextSession.target_iso).getTime() - Date.now());
            const h = String(Math.floor(diff / 3600000)).padStart(2, '0');
            const m = String(Math.floor((diff % 3600000) / 60000)).padStart(2, '0');
            const s = String(Math.floor((diff % 60000) / 1000)).padStart(2, '0');
            setCountdown(`${h}:${m}:${s}`);
        };
        updateTimer();
        const timer = setInterval(updateTimer, 1000);
        return () => clearInterval(timer);
    }, [nextSession.target_iso]);

    const activeTab = filters.status_gudang ?? 'all';

    const applyFilters = (patch: Record<string, string | undefined>) => {
        router.get(
            '/gudang/antrean',
            { ...filters, ...patch },
            { preserveState: true, replace: true },
        );
    };

    const pageSelectableIds = useMemo(
        () =>
            orders.data
                .filter((o) => o.status_gudang === 'menunggu_packing' || o.status_gudang === 'proses_packing')
                .map((o) => o.id),
        [orders.data],
    );

    const allPageSelected =
        pageSelectableIds.length > 0 && pageSelectableIds.every((id) => selectedIds.includes(id));
    const somePageSelected =
        pageSelectableIds.some((id) => selectedIds.includes(id)) && !allPageSelected;

    const togglePageAll = () => {
        if (allPageSelected) {
            setSelectedIds((prev) => prev.filter((id) => !pageSelectableIds.includes(id)));
        } else {
            setSelectedIds((prev) => Array.from(new Set([...prev, ...pageSelectableIds])));
        }
    };

    const toggleRow = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const openPickingList = async () => {
        if (selectedIds.length === 0) return;
        setPickingOpen(true);
        setPickingLoading(true);
        try {
            const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch('/gudang/antrean/rincian-barang', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ order_ids: selectedIds }),
            });
            const json = await res.json();
            setPickingData(json);
        } finally {
            setPickingLoading(false);
        }
    };

    const handleStartPacking = () => {
        if (selectedIds.length === 0) return;
        setProcessingStart(true);
        router.post(
            '/gudang/antrean/mulai-packing',
            { order_ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setPickingOpen(false);
                    setSelectedIds([]);
                },
                onFinish: () => setProcessingStart(false),
            },
        );
    };

    const formatProductSummary = (order: QueueOrder) => {
        const first = order.items[0];
        if (!first?.product) return '-';
        const base = `${first.product.sku} ${first.product.name} ×${first.qty}`;
        return order.items.length > 1 ? `${base} +${order.items.length - 1} item` : base;
    };

    const formatProductTooltip = (order: QueueOrder) =>
        order.items
            .map((i) => `${i.product?.sku ?? '-'} ${i.product?.name ?? '-'} ×${i.qty}`)
            .join('\n');

    const formatTimeWib = (iso: string) =>
        new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'Asia/Jakarta',
        }).format(new Date(iso));

    const statusBadge = (status: QueueOrder['status_gudang']) => {
        if (status === 'menunggu_packing') {
            return (
                <span className="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                    Menunggu Packing
                </span>
            );
        }
        if (status === 'proses_packing') {
            return (
                <span className="inline-flex rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-medium text-blue-800">
                    Proses Packing
                </span>
            );
        }
        return (
            <span className="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                Diterima Kurir
            </span>
        );
    };

    const hasActiveFilters = Boolean(
        filters.store_id || filters.courier_id || filters.tanggal || filters.search || (filters.status_gudang && filters.status_gudang !== 'all'),
    );

    return (
        <AppLayout>
            <Head title="Antrean Order Gudang" />

            <div className="space-y-5 pb-20">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Antrean Order</h1>
                    <p className="text-sm text-muted-foreground">
                        Diperbarui otomatis. Hanya Menunggu Packing dan Proses Packing yang bisa dicentang.
                    </p>
                </div>

                {/* 5 KPI Cards */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    <div className="rounded-xl border bg-card p-4">
                        <div className="text-2xl font-bold">{counts.menunggu_packing}</div>
                        <div className="text-xs text-muted-foreground">Menunggu Packing</div>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <div className="text-2xl font-bold">{counts.proses_packing}</div>
                        <div className="text-xs text-muted-foreground">Proses Packing</div>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <div className="text-2xl font-bold">{counts.diterima_kurir}</div>
                        <div className="text-xs text-muted-foreground">Diterima Kurir hari ini</div>
                    </div>
                    <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-4">
                        <div className="font-mono text-2xl font-bold text-amber-900">{countdown}</div>
                        <div className="text-xs text-amber-800">ke sesi jemputan {nextSession.label}</div>
                    </div>
                    <div className="rounded-xl border bg-card p-4">
                        <div className="text-2xl font-bold">{overdueCount}</div>
                        <div className="text-xs text-muted-foreground">belum siap (kuning)</div>
                    </div>
                </div>

                {/* Filters */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <select
                        value={filters.store_id ?? ''}
                        onChange={(e) => applyFilters({ store_id: e.target.value || undefined })}
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">Toko: semua</option>
                        {stores.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>

                    <select
                        value={filters.courier_id ?? ''}
                        onChange={(e) => applyFilters({ courier_id: e.target.value || undefined })}
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">Kurir: semua</option>
                        {couriers.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.official_name}
                            </option>
                        ))}
                    </select>

                    <Input
                        type="date"
                        value={filters.tanggal ?? ''}
                        onChange={(e) => applyFilters({ tanggal: e.target.value || undefined })}
                    />

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters({ search: search || undefined });
                        }}
                        className="relative"
                    >
                        <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari no. pesanan atau resi"
                            className="pl-8"
                        />
                    </form>
                </div>

                {/* Status Tabs */}
                <div className="flex flex-wrap gap-4 border-b text-sm">
                    {[
                        { key: 'all', label: `Semua ${counts.all}` },
                        { key: 'menunggu_packing', label: `Menunggu Packing ${counts.menunggu_packing}` },
                        { key: 'proses_packing', label: `Proses Packing ${counts.proses_packing}` },
                        ...(() => {
                            const selectedStore = stores.find((s) => String(s.id) === String(filters.store_id));
                            const isDualModeRestricted =
                                selectedStore?.sync_mode === 'api_active' ||
                                selectedStore?.sync_mode === 'hybrid_fallback';
                            return isDualModeRestricted
                                ? []
                                : [{ key: 'diterima_kurir', label: `Diterima Kurir (selesai packing) ${counts.diterima_kurir}` }];
                        })(),
                    ].map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => applyFilters({ status_gudang: tab.key })}
                            className={`border-b-2 pb-2 font-medium transition ${
                                activeTab === tab.key
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {/* Table or EmptyState */}
                {orders.data.length === 0 ? (
                    <EmptyState
                        icon={PackageCheck}
                        title={hasActiveFilters ? 'Tidak ada order yang cocok' : 'Antrean gudang kosong'}
                        description={
                            hasActiveFilters
                                ? 'Ubah atau reset filter untuk melihat daftar order lainnya.'
                                : 'Belum ada order baru dari CS yang perlu dipacking saat ini.'
                        }
                        actionLabel={hasActiveFilters ? 'Reset filter' : undefined}
                        onAction={
                            hasActiveFilters
                                ? () => {
                                      setSearch('');
                                      router.get('/gudang/antrean');
                                  }
                                : undefined
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border bg-card">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="w-10 px-3 py-3">
                                        <Checkbox
                                            checked={allPageSelected ? true : somePageSelected ? 'indeterminate' : false}
                                            onCheckedChange={togglePageAll}
                                            aria-label="Pilih semua baris di halaman ini"
                                        />
                                    </th>
                                    <th className="px-3 py-3">No. pesanan</th>
                                    <th className="px-3 py-3">Toko</th>
                                    <th className="px-3 py-3">Kurir</th>
                                    <th className="px-3 py-3">Resi</th>
                                    <th className="px-3 py-3">Produk (ringkas)</th>
                                    <th className="px-3 py-3">Masuk</th>
                                    <th className="px-3 py-3">Sesi</th>
                                    <th className="px-3 py-3">Status</th>
                                    <th className="px-3 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {orders.data.map((order) => {
                                    const canSelect =
                                        order.status_gudang === 'menunggu_packing' ||
                                        order.status_gudang === 'proses_packing';
                                    const checked = selectedIds.includes(order.id);

                                    return (
                                        <tr
                                            key={order.id}
                                            className={`transition ${
                                                checked ? 'bg-blue-50/70' : 'hover:bg-muted/30'
                                            }`}
                                        >
                                            <td className="px-3 py-2.5">
                                                <Checkbox
                                                    checked={checked}
                                                    disabled={!canSelect}
                                                    onCheckedChange={() => canSelect && toggleRow(order.id)}
                                                />
                                            </td>
                                            <td className="px-3 py-2.5 font-mono text-xs font-medium">
                                                <Link
                                                    href={`/gudang/antrean/${order.id}/packing`}
                                                    className="text-blue-600 hover:underline"
                                                >
                                                    {order.no_pesanan}
                                                </Link>
                                            </td>
                                            <td className="px-3 py-2.5">
                                                <div className="flex items-center gap-1.5">
                                                    <span>{order.store?.name ?? '-'}</span>
                                                    {order.store?.sync_mode && (
                                                        <span className="rounded border px-1.5 py-0.5 text-[10px] text-muted-foreground">
                                                            {order.store.sync_mode === 'api_active'
                                                                ? 'API'
                                                                : order.store.sync_mode === 'hybrid_fallback'
                                                                  ? 'Hybrid'
                                                                  : 'Manual'}
                                                        </span>
                                                    )}
                                                    {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds([])}
                                    className="font-medium text-muted-foreground hover:text-foreground hover:underline"
                                >
                                    Bersihkan pilihan ({selectedIds.length})
                                </button>
                            )}
                        </div>
                                            </td>
                                            <td className="px-3 py-2.5">{order.courier?.official_name ?? '-'}</td>
                                            <td className="px-3 py-2.5 font-mono text-xs">
                                                {order.no_resi ? (
                                                    <span>{order.no_resi}</span>
                                                ) : (
                                                    <span className="text-muted-foreground">-</span>
                                                )}
                                            </td>
                                            <td
                                                className="max-w-xs truncate px-3 py-2.5"
                                                title={formatProductTooltip(order)}
                                            >
                                                {formatProductSummary(order)}
                                            </td>
                                            <td className="px-3 py-2.5 text-xs text-muted-foreground">
                                                {formatTimeWib(order.created_at)}
                                            </td>
                                            <td className="px-3 py-2.5 text-xs">{order.pickup_session ?? '-'}</td>
                                            <td className="px-3 py-2.5">{statusBadge(order.status_gudang)}</td>
                                            <td className="px-3 py-2.5 text-right">
                                                <div className="inline-flex items-center gap-2">
                                                    <a
                                                        href={`/gudang/antrean/${order.id}/label-pdf`}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        className="text-xs font-medium text-emerald-600 hover:underline"
                                                    >
                                                        Label PDF
                                                    </a>
                                                    <Link
                                                        href={`/gudang/antrean/${order.id}/packing`}
                                                        className="text-xs font-medium text-blue-600 hover:underline"
                                                    >
                                                        Packing
                                                    </Link>
                                                    {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds([])}
                                    className="font-medium text-muted-foreground hover:text-foreground hover:underline"
                                >
                                    Bersihkan pilihan ({selectedIds.length})
                                </button>
                            )}
                        </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Pagination & Select All Filter Info */}
                {orders.total > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                        <span>
                            Menampilkan {orders.from ?? 0} sampai {orders.to ?? 0} dari {orders.total} · 50 baris per halaman
                        </span>
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                onClick={togglePageAll}
                                className="font-medium text-blue-600 hover:underline"
                            >
                                Pilih semua halaman
                            </button>
                            {selectableIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds(selectableIds)}
                                    className="font-medium text-blue-600 hover:underline"
                                >
                                    Pilih semua hasil filter ({selectableIds.length} yang bisa dicentang)
                                </button>
                            )}
                            {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds([])}
                                    className="font-medium text-muted-foreground hover:text-foreground hover:underline"
                                >
                                    Bersihkan pilihan ({selectedIds.length})
                                </button>
                            )}
                        </div>
                    </div>
                )}
            </div>

            {/* Bottom Sticky Selection Bar */}
            {selectedIds.length > 0 && (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t bg-slate-900 px-6 py-3 text-white shadow-lg">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-col">
                            <span className="text-sm font-semibold">{selectedIds.length} order dipilih</span>
                            <span className="text-[11px] text-slate-300">
                                {activePrintSetting
                                    ? `Printer aktif: ${activePrintSetting.name} (${activePrintSetting.paper_size}) · PDF bawaan marketplace`
                                    : 'Format PDF label mengikuti ukuran bawaan Shopee/TikTok (atur skala di dialog print)'}
                            </span>
                            {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds([])}
                                    className="font-medium text-muted-foreground hover:text-foreground hover:underline"
                                >
                                    Bersihkan pilihan ({selectedIds.length})
                                </button>
                            )}
                        </div>
                        <div className="flex items-center gap-2">
                            <form method="POST" action="/gudang/antrean/batch-label-pdf" className="inline">
                                <input
                                    type="hidden"
                                    name="_token"
                                    value={document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''}
                                />
                                {selectedIds.map((id) => (
                                    <input key={id} type="hidden" name="order_ids[]" value={id} />
                                ))}
                                <Button type="submit" variant="outline" className="text-slate-900">
                                    Cetak Label PDF ({selectedIds.length})
                                </Button>
                            </form>
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={handleStartPacking}
                                disabled={processingStart}
                            >
                                Mulai Packing
                            </Button>
                            <Button type="button" onClick={openPickingList}>
                                Rincian Barang ({selectedIds.length})
                            </Button>
                            {selectedIds.length > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setSelectedIds([])}
                                    className="font-medium text-muted-foreground hover:text-foreground hover:underline"
                                >
                                    Bersihkan pilihan ({selectedIds.length})
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}

            <PickingListModal
                open={pickingOpen}
                onClose={() => setPickingOpen(false)}
                loading={pickingLoading}
                data={pickingData}
                onStartPacking={handleStartPacking}
                processingStart={processingStart}
            />
        </AppLayout>
    );
}
