import { ErrorState } from '@/components/error-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

import { formatDateWIB, formatRupiah } from '@/utils/format';
import { getOrderStatusLabel } from '../utils/orderStatusLabels';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export interface OrderDetailData {
    id: number;
    no_pesanan: string;
    store_name: string;
    store_sync_mode?: string;
    store_last_synced_at?: string | null;
    label_locked?: boolean;
    label_print_count?: number;
    label_last_printed_at?: string | null;
    platform: string;
    tanggal: string;
    cs_name: string;
    nama_penerima: string;
    courier_name: string;
    no_resi: string | null;
    status_gudang: string;
    status_pesanan: string;
    total_jual: number;
    total_hpp: number;
    platform_fee_pct_snapshot: number;
    platform_fee_amount: number;
    marketplace_fixed_fee_snapshot: number;
    packing_fee_snapshot: number;
    ad_cost_allocated: number;
    is_ad_synced: boolean;
    return_loss_total: number;
    net_profit: number;
    margin_pct: number;
    warning_type: 'none' | 'low_margin' | 'negative_profit';
    cs_warning_reason: string | null;
    is_reviewed_by_admin: boolean;
    admin_review_notes: string | null;
    items: Array<{
        id: number;
        product_name: string;
        sku: string;
        rack_code: string;
        qty: number;
        selling_price_per_pcs: number;
        hpp_snapshot: number;
        subtotal: number;
    }>;
    status_logs: Array<{
        id: number;
        track: string;
        old_status: string | null;
        new_status: string;
        user_name: string;
        reason: string | null;
        created_at: string;
    }>;
    order_return: {
        reason: string;
        shipping_bearer: 'marketplace' | 'seller';
        return_shipping_cost: number | null;
        is_shipping_cost_missing: boolean;
        condition: string;
    } | null;
}

interface OrderDetailModalProps {
    orderId: number | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    isAdmin: boolean;
    isSingleStoreFiltered?: boolean;
    onUpdated?: () => void;
}

const formatPercent = (val: number) => `${val.toFixed(1).replace('.', ',')}%`;

export function OrderDetailModal({
    orderId,
    open,
    onOpenChange,
    isAdmin,
    isSingleStoreFiltered = false,
    onUpdated,
}: OrderDetailModalProps) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [order, setOrder] = useState<OrderDetailData | null>(null);

    // Sub-modal states
    const [showStatusForm, setShowStatusForm] = useState(false);
    const [newStatus, setNewStatus] = useState('pesanan_selesai');
    const [statusReason, setStatusReason] = useState('');

    const [showReturnForm, setShowReturnForm] = useState(false);
    const [returnReason, setReturnReason] = useState('');
    const [hasMarketplaceTag, setHasMarketplaceTag] = useState(true);
    const [shippingBearer, setShippingBearer] = useState<'marketplace' | 'seller'>('marketplace');
    const [returnShippingCost, setReturnShippingCost] = useState('');

    const [reviewNotes, setReviewNotes] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [reprintConfirmOpen, setReprintConfirmOpen] = useState(false);

    useEffect(() => {
        if (!open || !orderId) return;
        setLoading(true);
        setError(null);
        setShowStatusForm(false);
        setShowReturnForm(false);

        fetch(`/penjualan/${orderId}/rincian`, {
            headers: { Accept: 'application/json' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Gagal memuat rincian order.');
                return res.json();
            })
            .then((data) => {
                setOrder(data.order);
                setReviewNotes(data.order.admin_review_notes ?? '');
                setShippingBearer(data.order.platform === 'shopee' ? 'marketplace' : 'seller');
            })
            .catch((err) => setError(err.message))
            .finally(() => setLoading(false));
    }, [open, orderId]);

    const handleUpdateStatus = () => {
        if (!order) return;
        setSubmitting(true);
        router.post(
            `/penjualan/${order.id}/status`,
            { status: newStatus, reason: statusReason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowStatusForm(false);
                    onOpenChange(false);
                    onUpdated?.();
                },
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const handleMarkReturn = () => {
        if (!order || !returnReason.trim()) return;
        setSubmitting(true);
        router.post(
            `/penjualan/${order.id}/retur`,
            {
                reason: returnReason,
                has_marketplace_tag: hasMarketplaceTag,
                shipping_bearer: shippingBearer,
                return_shipping_cost: shippingBearer === 'seller' && returnShippingCost !== '' ? returnShippingCost : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setShowReturnForm(false);
                    onOpenChange(false);
                    onUpdated?.();
                },
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const handleAdminReview = () => {
        if (!order) return;
        setSubmitting(true);
        router.post(
            `/order-peringatan/${order.id}/tinjau`,
            { admin_review_notes: reviewNotes },
            {
                preserveScroll: true,
                onSuccess: () => {
                    onOpenChange(false);
                    onUpdated?.();
                },
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const profitBeforeAds = order
        ? order.total_jual -
          order.total_hpp -
          order.platform_fee_amount -
          order.marketplace_fixed_fee_snapshot -
          order.packing_fee_snapshot
        : 0;
    const marginBeforeAds = order && order.total_jual > 0 ? (profitBeforeAds / order.total_jual) * 100 : 0;

    return (
        <>
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] max-w-4xl overflow-y-auto">
                {loading && <div className="py-10 text-center text-sm text-muted-foreground">Memuat rincian order...</div>}
                {error && <ErrorState title="Gagal Memuat Order" message={error} />}

                {!loading && !error && order && (
                    <div className="space-y-5">
                        <DialogHeader className="flex flex-row items-start justify-between gap-4 border-b pb-3">
                            <div>
                                <DialogTitle className="text-xl font-bold">Order {order.no_pesanan}</DialogTitle>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {order.store_name} · {order.platform} · {formatDateWIB(order.tanggal)} · CS {order.cs_name} · Penerima {order.nama_penerima}
                                    {order.no_resi ? ` · ${order.courier_name} ${order.no_resi}` : ''}
                                    {order.store_last_synced_at ? ` · Sync ${formatDateWIB(order.store_last_synced_at)}` : ''}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5">
                                {order.store_sync_mode && (
                                    <Badge variant="outline">
                                        {order.store_sync_mode === 'api_active'
                                            ? 'API'
                                            : order.store_sync_mode === 'hybrid_fallback'
                                              ? 'Hybrid'
                                              : 'Manual'}
                                    </Badge>
                                )}
                                <Badge variant="secondary">{getOrderStatusLabel(order.status_pesanan)}</Badge>
                                <Badge variant="outline">Gudang: {getOrderStatusLabel(order.status_gudang)}</Badge>
                                {order.label_locked && (
                                    <Badge variant="destructive">Label Terkunci (Batal)</Badge>
                                )}
                                {order.warning_type === 'negative_profit' && (
                                    <Badge variant="destructive">Laba negatif</Badge>
                                )}
                                <Badge className={order.is_ad_synced ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}>
                                    {order.is_ad_synced ? 'Laba tersinkron' : 'Laba estimasi'}
                                </Badge>
                            </div>
                        </DialogHeader>

                        {order.warning_type !== 'none' && (
                            <div className="rounded-md border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                                <strong>Kenapa ditandai:</strong>{' '}
                                {order.warning_type === 'negative_profit'
                                    ? `laba estimasi ${formatRupiah(order.net_profit)} (${formatPercent(order.margin_pct)}): negatif karena harga jual terlalu rendah.`
                                    : `margin ${formatPercent(order.margin_pct)} di bawah ambang peringatan.`}
                            </div>
                        )}

                        {/* Produk */}
                        <div>
                            <h4 className="mb-2 text-sm font-semibold">Produk</h4>
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2">Produk (SKU)</th>
                                            <th className="px-3 py-2 text-right">Qty</th>
                                            <th className="px-3 py-2 text-right">Harga/pcs</th>
                                            <th className="px-3 py-2 text-right">HPP/pcs</th>
                                            <th className="px-3 py-2 text-right">Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {order.items.map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-3 py-2">
                                                    {item.product_name} ({item.sku}) · rak {item.rack_code}
                                                </td>
                                                <td className="px-3 py-2 text-right">{item.qty}</td>
                                                <td className="px-3 py-2 text-right">{formatRupiah(item.selling_price_per_pcs)}</td>
                                                <td className="px-3 py-2 text-right">{formatRupiah(item.hpp_snapshot)}</td>
                                                <td className="px-3 py-2 text-right font-medium">{formatRupiah(item.subtotal)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Rincian Biaya & Riwayat */}
                        <div className="grid gap-5 md:grid-cols-2">
                            <div className="space-y-2 rounded-md border p-4 text-sm">
                                <h4 className="font-semibold">Rincian biaya dan laba</h4>
                                <div className="flex justify-between">
                                    <span>Total jual</span>
                                    <span>{formatRupiah(order.total_jual)}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>HPP (snapshot saat order)</span>
                                    <span>−{formatRupiah(order.total_hpp)}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Potongan platform {formatPercent(order.platform_fee_pct_snapshot)}</span>
                                    <span>−{formatRupiah(order.platform_fee_amount)}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Biaya tetap marketplace per pesanan</span>
                                    <span>−{formatRupiah(order.marketplace_fixed_fee_snapshot)}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Biaya packing per pesanan</span>
                                    <span>−{formatRupiah(order.packing_fee_snapshot)}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2 font-semibold">
                                    <span>Laba sebelum iklan</span>
                                    <span className={profitBeforeAds < 0 ? 'text-red-600' : ''}>{formatRupiah(profitBeforeAds)}</span>
                                </div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Persentase margin</span>
                                    <span>{formatPercent(marginBeforeAds)}</span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Potongan biaya iklan</span>
                                    <span>
                                        {order.is_ad_synced
                                            ? `−${formatRupiah(order.ad_cost_allocated)}`
                                            : 'Rp0 (menunggu input data iklan)'}
                                    </span>
                                </div>
                                <div className="flex justify-between text-muted-foreground">
                                    <span>Kerugian retur</span>
                                    <span>{order.return_loss_total > 0 ? `−${formatRupiah(order.return_loss_total)}` : 'Rp0'}</span>
                                </div>
                                <div className="flex justify-between border-t pt-2 text-base font-bold">
                                    <span>{order.is_ad_synced ? 'Laba tersinkron' : 'Laba estimasi'}</span>
                                    <span className={order.net_profit < 0 ? 'text-red-600' : 'text-emerald-700'}>
                                        {formatRupiah(order.net_profit)}
                                    </span>
                                </div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Persentase margin</span>
                                    <span>{formatPercent(order.margin_pct)}</span>
                                </div>
                            </div>

                            <div className="space-y-4">
                                {isAdmin ? (
                                    <div className="space-y-3 rounded-md border p-4 text-sm">
                                        <h4 className="font-semibold">Tindak lanjut admin</h4>
                                        {order.cs_warning_reason && (
                                            <p className="text-xs text-muted-foreground">
                                                <strong>Alasan CS ({order.cs_name}):</strong> {order.cs_warning_reason}
                                            </p>
                                        )}
                                        <div className="flex items-center gap-2">
                                            <Badge variant={order.is_reviewed_by_admin ? 'default' : 'secondary'}>
                                                {order.is_reviewed_by_admin ? 'Sudah ditinjau' : 'Belum ditinjau'}
                                            </Badge>
                                        </div>
                                        <textarea
                                            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                            placeholder="Catatan admin..."
                                            value={reviewNotes}
                                            onChange={(e) => setReviewNotes(e.target.value)}
                                            rows={2}
                                        />
                                    </div>
                                ) : (
                                    <div className="rounded-md border bg-muted/30 p-4 text-xs text-muted-foreground">
                                        <p className="font-semibold text-foreground">
                                            {order.is_ad_synced
                                                ? 'Biaya iklan: spend iklan tersinkron'
                                                : 'Biaya iklan: menunggu input data iklan'}
                                        </p>
                                        <p className="mt-1">
                                            {order.is_ad_synced
                                                ? 'Potongan biaya iklan dihitung proporsional omzet toko pada tanggal iklan.'
                                                : 'Spend iklan pada tanggal order belum diinput operator, jadi potongan biaya iklan order ini Rp0.'}
                                        </p>
                                    </div>
                                )}

                                <div className="rounded-md border p-4">
                                    <h4 className="mb-2 text-sm font-semibold">Riwayat pesanan</h4>
                                    <div className="space-y-2 text-xs">
                                        {order.status_logs.map((log) => (
                                            <div key={log.id} className="flex justify-between gap-2 border-b pb-1 last:border-0">
                                                <span className="text-muted-foreground">{log.created_at}</span>
                                                <span className="text-right">
                                                    {log.track === 'warehouse' ? 'Gudang: ' : 'Pesanan: '}
                                                    {getOrderStatusLabel(log.new_status)} ({log.user_name})
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Form Ubah Status Inline */}
                        {showStatusForm && (
                            <div className="space-y-3 rounded-md border bg-muted/20 p-4">
                                <h4 className="text-sm font-semibold">
                                    Ubah Status Pesanan
                                    {order.store_sync_mode === 'hybrid_fallback' && (
                                        <span className="ml-2 text-xs font-normal text-amber-700">
                                            (Mode Hybrid Fallback — perubahan manual dicatat ke audit log)
                                        </span>
                                    )}
                                    {order.store_sync_mode === 'api_active' && isAdmin && (
                                        <span className="ml-2 text-xs font-normal text-red-700">
                                            (Override Admin API Aktif — alasan wajib diisi)
                                        </span>
                                    )}
                                </h4>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div>
                                        <Label>Status Baru</Label>
                                        <Select value={newStatus} onValueChange={setNewStatus}>
                                            <SelectTrigger><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="perlu_diproses">Perlu Diproses</SelectItem>
                                                <SelectItem value="sedang_diproses">Sedang Diproses</SelectItem>
                                                <SelectItem value="pesanan_selesai">Pesanan Selesai</SelectItem>
                                                <SelectItem value="dibatalkan">Dibatalkan</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div>
                                        <Label>
                                            {order.store_sync_mode === 'api_active' && isAdmin
                                                ? 'Alasan Override (wajib)'
                                                : 'Alasan (opsional)'}
                                        </Label>
                                        <Input value={statusReason} onChange={(e) => setStatusReason(e.target.value)} placeholder="Catatan perubahan status" />
                                    </div>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        size="sm"
                                        onClick={handleUpdateStatus}
                                        disabled={
                                            submitting ||
                                            (order.store_sync_mode === 'api_active' && isAdmin && !statusReason.trim())
                                        }
                                    >
                                        Simpan Status
                                    </Button>
                                    <Button size="sm" variant="ghost" onClick={() => setShowStatusForm(false)}>Batal</Button>
                                </div>
                            </div>
                        )}

                        {/* Form Tandai Retur Inline (Layar 28) */}
                        {showReturnForm && (
                            <div className="space-y-3 rounded-md border bg-muted/20 p-4">
                                <h4 className="text-sm font-semibold">Tandai Retur (Layar 28)</h4>
                                <div className="grid gap-3 md:grid-cols-2">
                                    <div className="md:col-span-2">
                                        <Label>Alasan Retur *</Label>
                                        <Input value={returnReason} onChange={(e) => setReturnReason(e.target.value)} placeholder="Misal: Pembeli menolak COD / barang rusak" />
                                    </div>
                                    <div>
                                        <Label>Penanggung Ongkir Retur</Label>
                                        <Select value={shippingBearer} onValueChange={(v) => setShippingBearer(v as 'marketplace' | 'seller')}>
                                            <SelectTrigger><SelectValue /></SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="marketplace">Ditanggung Marketplace</SelectItem>
                                                <SelectItem value="seller">Ditanggung Penjual</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    {shippingBearer === 'seller' && (
                                        <div>
                                            <Label>Nominal Ongkir Retur (Rp, opsional)</Label>
                                            <Input type="number" value={returnShippingCost} onChange={(e) => setReturnShippingCost(e.target.value)} placeholder="Kosongkan jika belum tahu" />
                                        </div>
                                    )}
                                    <div className="flex items-center gap-2 md:col-span-2">
                                        <Checkbox checked={hasMarketplaceTag} onCheckedChange={(c) => setHasMarketplaceTag(Boolean(c))} id="mp-tag" />
                                        <Label htmlFor="mp-tag">Ada tag retur resmi dari marketplace</Label>
                                    </div>
                                </div>
                                <div className="flex gap-2">
                                    <Button size="sm" variant="destructive" onClick={handleMarkReturn} disabled={submitting || !returnReason.trim()}>Simpan Retur</Button>
                                    <Button size="sm" variant="ghost" onClick={() => setShowReturnForm(false)}>Batal</Button>
                                </div>
                            </div>
                        )}

                        {/* Footer Actions */}
                        <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                            <div className="flex flex-wrap gap-2">
                                {isAdmin ? (
                                    <>
                                        <Button onClick={handleAdminReview} disabled={submitting}>Tandai ditinjau</Button>
                                        <Button variant="outline" onClick={() => router.visit(`/koreksi-order/${order.id}`)}>
                                            Koreksi order
                                        </Button>
                                    </>
                                ) : (
                                    <>
                                        {order.store_sync_mode === 'api_active' && !isAdmin ? (
                                            <Button disabled title="Status mengikuti sinkronisasi API/webhook">
                                                Status mengikuti API
                                            </Button>
                                        ) : (
                                            <Button onClick={() => { setShowStatusForm(!showStatusForm); setShowReturnForm(false); }}>
                                                {order.store_sync_mode === 'api_active' && isAdmin
                                                    ? 'Override status (Admin)'
                                                    : 'Ubah status'}
                                            </Button>
                                        )}
                                        <Button variant="outline" onClick={() => { setShowReturnForm(!showReturnForm); setShowStatusForm(false); }}>
                                            Tandai retur
                                        </Button>
                                        {order.status_gudang === 'menunggu_packing' && (
                                            <Button variant="outline" onClick={() => router.visit(`/order/${order.id}/edit`)}>
                                                Edit order
                                            </Button>
                                        )}
                                    </>
                                )}
                                {order && !order.label_locked && order.status_pesanan !== 'dibatalkan' && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={!isSingleStoreFiltered}
                                        title={
                                            isSingleStoreFiltered
                                                ? 'Cetak resi satuan'
                                                : 'Filter per toko terlebih dahulu untuk mencetak resi'
                                        }
                                        onClick={() => {
                                            if ((order.label_print_count ?? 0) > 0) {
                                                setReprintConfirmOpen(true);
                                                return;
                                            }
                                            window.open(`/penjualan/orders/${order.id}/label-pdf`, '_blank', 'noopener');
                                            setTimeout(() => onUpdated?.(), 1200);
                                        }}
                                    >
                                        Cetak Resi
                                    </Button>
                                )}
                                {order && (
                                    <Badge
                                        variant={(order.label_print_count ?? 0) > 0 ? 'secondary' : 'outline'}
                                        className="text-xs"
                                        title={
                                            order.label_last_printed_at
                                                ? `Terakhir dicetak: ${new Date(order.label_last_printed_at).toLocaleString('id-ID')}`
                                                : undefined
                                        }
                                    >
                                        {(order.label_print_count ?? 0) > 0
                                            ? `Sudah Dicetak (${order.label_print_count}x)`
                                            : 'Belum Dicetak'}
                                    </Badge>
                                )}
                            </div>
                            <Button variant="ghost" onClick={() => onOpenChange(false)}>Tutup</Button>
                        </div>
                    </div>
                )}
            </DialogContent>
        </Dialog>

        {order && (
            <Dialog open={reprintConfirmOpen} onOpenChange={setReprintConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Cetak Ulang Resi</DialogTitle>
                    </DialogHeader>
                    <div className="space-y-2 rounded-md border p-3 text-sm">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">No. Pesanan</span>
                            <span className="font-mono font-medium">{order.no_pesanan}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Jumlah Cetakan</span>
                            <Badge variant="secondary">Sudah Dicetak ({order.label_print_count ?? 0}x)</Badge>
                        </div>
                        {order.label_last_printed_at && (
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Terakhir Dicetak</span>
                                <span>{new Date(order.label_last_printed_at).toLocaleString('id-ID')}</span>
                            </div>
                        )}
                    </div>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={() => setReprintConfirmOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            type="button"
                            onClick={() => {
                                setReprintConfirmOpen(false);
                                window.open(`/penjualan/orders/${order.id}/label-pdf`, '_blank', 'noopener');
                                setTimeout(() => onUpdated?.(), 1200);
                            }}
                        >
                            Lanjutkan Cetak Ulang
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        )}
        </>
    );
}
