import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

import AppLayout from '@/layouts/app-layout';
import { formatRupiah } from '@/utils/format';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';

interface CorrectionOrder {
    id: number;
    no_pesanan: string;
    store_name: string;
    platform: string;
    cs_name: string;
    status_gudang: string;
    status_pesanan: string;
    total_jual: number;
    items: Array<{
        product_id: number;
        product_name: string;
        sku: string;
        qty: number;
        selling_price_per_pcs: number;
        hpp_snapshot: number;
    }>;
    order_return: {
        shipping_bearer: 'marketplace' | 'seller';
        return_shipping_cost: number | null;
    } | null;
}

export default function OrderCorrectionShow({
    order,
    products,
}: {
    order: CorrectionOrder;
    products: Array<{ id: number; name: string; sku: string; hpp: number }>;
}) {
    const [correctionType, setCorrectionType] = useState<
        'unlock_completed' | 'fix_shipping_status' | 'edit_items' | 'fix_return_shipping'
    >('unlock_completed');
    const [newStatus, setNewStatus] = useState('sedang_dikirim');
    const [items, setItems] = useState(order.items);
    const [shippingBearer, setShippingBearer] = useState<'marketplace' | 'seller'>(
        order.order_return?.shipping_bearer ?? 'seller'
    );
    const [returnShippingCost, setReturnShippingCost] = useState(
        order.order_return?.return_shipping_cost !== null && order.order_return?.return_shipping_cost !== undefined
            ? String(order.order_return.return_shipping_cost)
            : ''
    );
    const [reason, setReason] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleSubmit = () => {
        if (!reason.trim()) return;
        setSubmitting(true);
        router.post(
            `/koreksi-order/${order.id}`,
            {
                correction_type: correctionType,
                reason,
                new_status: newStatus,
                items: correctionType === 'edit_items' ? items : undefined,
                shipping_bearer: correctionType === 'fix_return_shipping' ? shippingBearer : undefined,
                return_shipping_cost:
                    correctionType === 'fix_return_shipping' && shippingBearer === 'seller' && returnShippingCost !== ''
                        ? returnShippingCost
                        : undefined,
            },
            {
                onFinish: () => setSubmitting(false),
            }
        );
    };

    return (
        <AppLayout>
            <Head title={`Koreksi Order ${order.no_pesanan}`} />

            <div className="space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="text-xs text-muted-foreground">
                            Penjualan &gt; Koreksi Order {order.no_pesanan}
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight">Koreksi Order</h1>
                        <p className="text-sm text-muted-foreground">
                            Hanya admin. Setiap koreksi wajib beralasan dan masuk audit log dengan nilai sebelum dan sesudah.
                        </p>
                    </div>
                    <Button variant="outline" onClick={() => router.visit('/penjualan')}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        Kembali ke Penjualan
                    </Button>
                </div>

                <div className="grid gap-5 lg:grid-cols-3">
                    <div className="space-y-5 lg:col-span-2">
                        {/* Order Info */}
                        <Card>
                            <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
                                <div className="flex items-center gap-2">
                                    <span className="font-mono font-bold">{order.no_pesanan}</span>
                                    <Badge variant="secondary">{order.status_pesanan}</Badge>
                                    <Badge variant="outline">Gudang: {order.status_gudang}</Badge>
                                </div>
                                <div className="text-xs text-muted-foreground">
                                    {order.store_name} · {order.platform} · CS {order.cs_name} · Total jual {formatRupiah(order.total_jual)}
                                </div>
                            </CardContent>
                        </Card>

                        {/* 1. Jenis koreksi */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">1 · Jenis koreksi</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {[
                                    { id: 'unlock_completed', label: 'Buka kunci Pesanan Selesai' },
                                    { id: 'fix_shipping_status', label: 'Koreksi status Sedang Dikirim (isi otomatis dari gudang)' },
                                    { id: 'edit_items', label: 'Ubah item, qty, atau harga order yang sudah dipacking' },
                                    { id: 'fix_return_shipping', label: 'Ubah penanggung atau nominal ongkir retur' },
                                ].map((opt) => (
                                    <label key={opt.id} className="flex cursor-pointer items-center gap-2.5 rounded-md border p-2.5 hover:bg-muted/40">
                                        <input
                                            type="radio"
                                            name="correction_type"
                                            checked={correctionType === opt.id}
                                            onChange={() => setCorrectionType(opt.id as typeof correctionType)}
                                        />
                                        <span>{opt.label}</span>
                                    </label>
                                ))}
                            </CardContent>
                        </Card>

                        {/* 2. Nilai sebelum dan sesudah */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">2 · Nilai sebelum dan sesudah</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                {(correctionType === 'unlock_completed' || correctionType === 'fix_shipping_status') && (
                                    <div className="grid gap-3 md:grid-cols-2">
                                        <div>
                                            <Label>Status Sebelum</Label>
                                            <Input value={order.status_pesanan} disabled />
                                        </div>
                                        <div>
                                            <Label>Status Sesudah</Label>
                                            <Select value={newStatus} onValueChange={setNewStatus}>
                                                <SelectTrigger><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="sedang_dikirim">Sedang Dikirim</SelectItem>
                                                    <SelectItem value="sedang_diproses">Sedang Diproses</SelectItem>
                                                    <SelectItem value="pesanan_selesai">Pesanan Selesai</SelectItem>
                                                    <SelectItem value="retur">Retur</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>
                                )}

                                {correctionType === 'edit_items' && (
                                    <div className="space-y-2">
                                        {items.map((item, idx) => (
                                            <div key={idx} className="grid gap-2 md:grid-cols-3">
                                                <Select
                                                    value={String(item.product_id)}
                                                    onValueChange={(v) => {
                                                        const next = [...items];
                                                        next[idx].product_id = Number(v);
                                                        setItems(next);
                                                    }}
                                                >
                                                    <SelectTrigger><SelectValue /></SelectTrigger>
                                                    <SelectContent>
                                                        {products.map((p) => (
                                                            <SelectItem key={p.id} value={String(p.id)}>
                                                                {p.name} ({p.sku})
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                                <Input
                                                    type="number"
                                                    min={1}
                                                    value={item.qty}
                                                    onChange={(e) => {
                                                        const next = [...items];
                                                        next[idx].qty = Number(e.target.value);
                                                        setItems(next);
                                                    }}
                                                />
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    value={item.selling_price_per_pcs}
                                                    onChange={(e) => {
                                                        const next = [...items];
                                                        next[idx].selling_price_per_pcs = Number(e.target.value);
                                                        setItems(next);
                                                    }}
                                                />
                                            </div>
                                        ))}
                                    </div>
                                )}

                                {correctionType === 'fix_return_shipping' && (
                                    <div className="grid gap-3 md:grid-cols-2">
                                        <div>
                                            <Label>Penanggung Ongkir Retur</Label>
                                            <Select value={shippingBearer} onValueChange={(v) => setShippingBearer(v as 'marketplace' | 'seller')}>
                                                <SelectTrigger><SelectValue /></SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="marketplace">Marketplace</SelectItem>
                                                    <SelectItem value="seller">Penjual</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        {shippingBearer === 'seller' && (
                                            <div>
                                                <Label>Nominal Ongkir Retur (Rp)</Label>
                                                <Input type="number" value={returnShippingCost} onChange={(e) => setReturnShippingCost(e.target.value)} />
                                            </div>
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* 3. Alasan koreksi */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">3 · Alasan koreksi *</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <textarea
                                    className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                    placeholder="Wajib diisi. Misal: Pembeli menekan Selesai terlalu cepat, retur diajukan di marketplace"
                                    rows={3}
                                />
                                <div className="flex gap-2">
                                    <Button disabled={!reason.trim() || submitting} onClick={handleSubmit}>
                                        Simpan koreksi
                                    </Button>
                                    <Button variant="outline" onClick={() => router.visit('/penjualan')}>
                                        Batal
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right Sidebar: Audit Log Preview & Rules */}
                    <div className="space-y-4">
                        <Card className="bg-slate-950 text-slate-100">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm">Entri audit log (pratinjau)</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-1 font-mono text-xs text-slate-300">
                                <div>aksi: koreksi_order · tabel: orders</div>
                                <div>order: {order.no_pesanan} · {order.store_name}</div>
                                <div>jenis: {correctionType}</div>
                                <div className="text-emerald-400">alasan: {reason || '(belum diisi)'}</div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm">Aturan terkait</CardTitle>
                            </CardHeader>
                            <CardContent className="text-xs text-muted-foreground">
                                Pesanan Selesai terkunci, hanya admin yang bisa membuka. Order yang sudah Diterima Kurir tidak bisa dibatalkan, hanya diretur. HPP item lama tidak dihitung ulang (tetap snapshot); item baru memakai HPP aktif saat koreksi.
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
