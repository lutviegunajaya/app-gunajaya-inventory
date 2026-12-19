import React, { useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { formatRupiah } from '@/utils/format';
import { Camera, Upload, X, AlertCircle, CheckCircle2 } from 'lucide-react';

interface ReturnItemRow {
    order_item_id: number;
    product_id: number;
    product_name: string;
    sku: string;
    location_code: string;
    qty_order: number;
    qty_returned: number;
    condition: 'sellable' | 'unsellable';
    hpp_snapshot: number;
}

interface Props {
    orderReturn: {
        id: number;
        code: string;
        order_id: number;
        no_pesanan: string;
        store_name: string;
        reason: string;
        condition: string;
        shipping_bearer: string;
        return_shipping_cost: number;
        is_shipping_cost_missing: boolean;
        packing_fee_snapshot: number;
        evidence_paths: string[];
        notes: string;
        decision: 'partial' | 'sellable' | 'unsellable' | 'lost';
        items: ReturnItemRow[];
    };
}

export default function InspectReturn({ orderReturn }: Props) {
    const [decision, setDecision] = useState<'partial' | 'sellable' | 'unsellable' | 'lost'>(
        orderReturn.decision || 'partial'
    );
    const [items, setItems] = useState<ReturnItemRow[]>(orderReturn.items);
    const [notes, setNotes] = useState(orderReturn.notes || '');
    const [existingEvidences, setExistingEvidences] = useState<string[]>(orderReturn.evidence_paths || []);
    const [newFiles, setNewFiles] = useState<File[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const isConfirmed = orderReturn.condition !== 'pending';

    const handleDecisionChange = (next: 'partial' | 'sellable' | 'unsellable' | 'lost') => {
        setDecision(next);
        if (next === 'sellable') {
            setItems((prev) => prev.map((it) => ({ ...it, condition: 'sellable', qty_returned: it.qty_order })));
        } else if (next === 'unsellable') {
            setItems((prev) => prev.map((it) => ({ ...it, condition: 'unsellable', qty_returned: it.qty_order })));
        } else if (next === 'lost') {
            setItems((prev) => prev.map((it) => ({ ...it, condition: 'unsellable', qty_returned: 0 })));
        }
    };

    const updateItem = (orderItemId: number, patch: Partial<ReturnItemRow>) => {
        setItems((prev) =>
            prev.map((it) => (it.order_item_id === orderItemId ? { ...it, ...patch } : it))
        );
    };

    const handleFileAdd = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (!e.target.files) return;
        const selected = Array.from(e.target.files);
        setNewFiles((prev) => [...prev, ...selected]);
        e.target.value = '';
    };

    const removeNewFile = (idx: number) => {
        setNewFiles((prev) => prev.filter((_, i) => i !== idx));
    };

    const removeExistingEvidence = (path: string) => {
        setExistingEvidences((prev) => prev.filter((p) => p !== path));
    };

    const impact = useMemo(() => {
        const stockAdds: { sku: string; qty: number; rak: string }[] = [];
        let hppLoss = 0;

        items.forEach((it) => {
            if (decision === 'lost' || it.condition === 'unsellable') {
                hppLoss += it.hpp_snapshot * it.qty_order;
            } else {
                if (it.qty_returned > 0) {
                    stockAdds.push({ sku: it.sku, qty: it.qty_returned, rak: it.location_code });
                }
                const missing = Math.max(0, it.qty_order - it.qty_returned);
                if (missing > 0) {
                    hppLoss += it.hpp_snapshot * missing;
                }
            }
        });

        return {
            stockAdds,
            hppLoss,
            packingLoss: orderReturn.packing_fee_snapshot,
        };
    }, [items, decision, orderReturn.packing_fee_snapshot]);

    const submit = (action: 'confirm' | 'draft') => {
        setProcessing(true);
        setErrors({});

        const formData = new FormData();
        formData.append('decision', decision);
        formData.append('action', action);
        formData.append('notes', notes);

        items.forEach((it, idx) => {
            formData.append(`items[${idx}][order_item_id]`, String(it.order_item_id));
            formData.append(`items[${idx}][qty_returned]`, String(it.qty_returned));
            formData.append(`items[${idx}][condition]`, it.condition);
        });

        existingEvidences.forEach((path, idx) => {
            formData.append(`existing_evidences[${idx}]`, path);
        });

        newFiles.forEach((file, idx) => {
            formData.append(`evidences[${idx}]`, file);
        });

        router.post(route('warehouse.returns.store-inspection', orderReturn.id), formData, {
            forceFormData: true,
            onError: (err) => {
                setErrors(err);
                setProcessing(false);
            },
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Retur Masuk', href: route('warehouse.returns.index') },
                { title: 'Pemeriksaan Lengkap', href: '#' },
            ]}
        >
            <Head title={`Pemeriksaan Retur ${orderReturn.code}`} />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight text-slate-900">
                        Retur Masuk: Pemeriksaan Lengkap
                    </h1>
                    <p className="mt-1 text-sm text-slate-500">
                        {orderReturn.code} · order {orderReturn.no_pesanan} · alasan: {orderReturn.reason} · Fase 2
                    </p>
                </div>

                {Object.keys(errors).length > 0 && (
                    <div className="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                        <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                        <div>
                            {Object.values(errors).map((msg, i) => (
                                <p key={i}>{msg}</p>
                            ))}
                        </div>
                    </div>
                )}

                {isConfirmed && (
                    <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">
                        <CheckCircle2 className="h-4 w-4 shrink-0" />
                        <span>Retur ini sudah dikonfirmasi ({orderReturn.condition}). Data ditampilkan dalam mode baca-saja.</span>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Kolom Kiri (2/3): Barang retur & Bukti retur */}
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Barang retur</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-slate-500">
                                                <th className="pb-2 font-medium">Produk (SKU)</th>
                                                <th className="pb-2 font-medium">Qty order</th>
                                                <th className="pb-2 font-medium">Qty kembali</th>
                                                <th className="pb-2 font-medium">Kondisi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {items.map((item) => (
                                                <tr key={item.order_item_id}>
                                                    <td className="py-3 font-medium text-slate-800">
                                                        {item.product_name} ({item.sku})
                                                    </td>
                                                    <td className="py-3">{item.qty_order}</td>
                                                    <td className="py-3">
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            max={item.qty_order}
                                                            disabled={isConfirmed || decision === 'lost'}
                                                            value={item.qty_returned}
                                                            onChange={(e) =>
                                                                updateItem(item.order_item_id, {
                                                                    qty_returned: Math.max(
                                                                        0,
                                                                        Math.min(item.qty_order, Number(e.target.value) || 0)
                                                                    ),
                                                                })
                                                            }
                                                            className="h-8 w-20"
                                                        />
                                                    </td>
                                                    <td className="py-3">
                                                        <button
                                                            type="button"
                                                            disabled={isConfirmed || decision !== 'partial'}
                                                            onClick={() =>
                                                                updateItem(item.order_item_id, {
                                                                    condition:
                                                                        item.condition === 'sellable'
                                                                            ? 'unsellable'
                                                                            : 'sellable',
                                                                })
                                                            }
                                                            className="disabled:cursor-not-allowed"
                                                        >
                                                            {item.condition === 'sellable' ? (
                                                                <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-200">
                                                                    Layak jual
                                                                </Badge>
                                                            ) : (
                                                                <Badge className="bg-red-100 text-red-700 hover:bg-red-200">
                                                                    Tidak layak
                                                                </Badge>
                                                            )}
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <p className="mt-3 text-xs text-slate-500">
                                    Kembali ke stok rak asal hanya untuk Layak jual; Tidak layak dicatat kerugian HPP.
                                </p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Bukti retur (wajib untuk Tidak layak)</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <label className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 p-6 text-center text-xs text-slate-500 hover:border-slate-400">
                                        <Camera className="mb-1.5 h-5 w-5 text-slate-400" />
                                        <span>Foto paket dibuka</span>
                                        <input
                                            type="file"
                                            accept="image/*,video/*"
                                            multiple
                                            disabled={isConfirmed}
                                            onChange={handleFileAdd}
                                            className="hidden"
                                        />
                                    </label>
                                    <label className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 p-6 text-center text-xs text-slate-500 hover:border-slate-400">
                                        <Camera className="mb-1.5 h-5 w-5 text-slate-400" />
                                        <span>Foto kondisi barang</span>
                                        <input
                                            type="file"
                                            accept="image/*,video/*"
                                            multiple
                                            disabled={isConfirmed}
                                            onChange={handleFileAdd}
                                            className="hidden"
                                        />
                                    </label>
                                    <label className="flex cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 p-6 text-center text-xs text-slate-500 hover:border-slate-400">
                                        <Upload className="mb-1.5 h-5 w-5 text-slate-400" />
                                        <span>+ Tambah foto / video</span>
                                        <input
                                            type="file"
                                            accept="image/*,video/*"
                                            multiple
                                            disabled={isConfirmed}
                                            onChange={handleFileAdd}
                                            className="hidden"
                                        />
                                    </label>
                                </div>

                                {(existingEvidences.length > 0 || newFiles.length > 0) && (
                                    <div className="flex flex-wrap gap-2">
                                        {existingEvidences.map((path) => (
                                            <div
                                                key={path}
                                                className="flex items-center gap-1.5 rounded-md border bg-slate-50 px-2.5 py-1 text-xs text-slate-700"
                                            >
                                                <span className="max-w-[180px] truncate">{path.split('/').pop()}</span>
                                                {!isConfirmed && (
                                                    <button
                                                        type="button"
                                                        onClick={() => removeExistingEvidence(path)}
                                                        className="text-slate-400 hover:text-red-600"
                                                    >
                                                        <X className="h-3.5 w-3.5" />
                                                    </button>
                                                )}
                                            </div>
                                        ))}
                                        {newFiles.map((file, idx) => (
                                            <div
                                                key={`${file.name}-${idx}`}
                                                className="flex items-center gap-1.5 rounded-md border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs text-blue-700"
                                            >
                                                <span className="max-w-[180px] truncate">{file.name}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => removeNewFile(idx)}
                                                    className="text-blue-400 hover:text-red-600"
                                                >
                                                    <X className="h-3.5 w-3.5" />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                <div className="flex items-center gap-3">
                                    <span className="text-sm text-slate-600">Catatan:</span>
                                    <Input
                                        value={notes}
                                        disabled={isConfirmed}
                                        onChange={(e) => setNotes(e.target.value)}
                                        placeholder="Contoh: Segel rusak, busi retak di keramik"
                                        className="max-w-md"
                                    />
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Kolom Kanan (1/3): Keputusan, Dampak otomatis, Tombol */}
                    <div className="space-y-6">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Keputusan</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-sm">
                                {[
                                    { value: 'partial', label: 'Sebagian layak jual' },
                                    { value: 'sellable', label: 'Semua layak jual' },
                                    { value: 'unsellable', label: 'Semua tidak layak' },
                                    { value: 'lost', label: 'Tidak sampai' },
                                ].map((opt) => (
                                    <label key={opt.value} className="flex cursor-pointer items-center gap-2.5">
                                        <input
                                            type="radio"
                                            name="decision"
                                            value={opt.value}
                                            disabled={isConfirmed}
                                            checked={decision === opt.value}
                                            onChange={() => handleDecisionChange(opt.value as typeof decision)}
                                            className="h-4 w-4 text-slate-900"
                                        />
                                        <span>{opt.label}</span>
                                    </label>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Dampak otomatis</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-1.5 text-xs text-slate-600">
                                {impact.stockAdds.map((s) => (
                                    <p key={s.sku}>
                                        Stok {s.sku} +{s.qty} (rak {s.rak})
                                    </p>
                                ))}
                                <p>
                                    Kerugian HPP {formatRupiah(impact.hppLoss)} + packing{' '}
                                    {formatRupiah(impact.packingLoss)}
                                </p>
                                <p>
                                    Ongkir retur penjual:{' '}
                                    {orderReturn.shipping_bearer === 'seller'
                                        ? orderReturn.is_shipping_cost_missing
                                            ? 'sesuai penanda layar 28 (belum diisi)'
                                            : formatRupiah(orderReturn.return_shipping_cost)
                                        : 'ditanggung marketplace (Rp 0)'}
                                </p>
                                <p>Status order: Retur</p>
                            </CardContent>
                        </Card>

                        {!isConfirmed && (
                            <div className="flex items-center gap-3">
                                <Button
                                    type="button"
                                    disabled={processing}
                                    onClick={() => submit('confirm')}
                                    className="flex-1 bg-slate-900 hover:bg-slate-800"
                                >
                                    Konfirmasi retur
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => submit('draft')}
                                >
                                    Simpan draf
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
