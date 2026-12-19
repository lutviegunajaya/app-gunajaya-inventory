import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface ReturnRow {
    id: number;
    order_id: number;
    no_pesanan: string;
    store_name: string;
    reason: string;
    shipping_bearer: 'marketplace' | 'seller';
    no_resi: string;
    age_days: number;
    condition: 'pending' | 'sellable' | 'unsellable' | 'lost';
    items_summary: string;
}

interface ReturnsProps {
    returns: {
        data: ReturnRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    counts: {
        pending: number;
        confirmed: number;
        lost: number;
    };
    tab: string;
}

const conditionLabels: Record<string, string> = {
    pending: 'belum dikonfirmasi',
    sellable: 'Layak jual',
    unsellable: 'Tidak layak jual',
    lost: 'Tidak sampai',
};

export default function WarehouseReturnsIndex({ returns, counts, tab }: ReturnsProps) {
    const [selectedReturn, setSelectedReturn] = useState<ReturnRow | null>(
        returns.data[0] ?? null
    );
    const [submitting, setSubmitting] = useState(false);

    const switchTab = (nextTab: string) => {
        router.get('/gudang/retur-masuk', { tab: nextTab }, { preserveState: true, replace: true });
    };

    const handleConfirm = (condition: 'sellable' | 'unsellable' | 'lost') => {
        if (!selectedReturn) return;
        setSubmitting(true);
        router.post(
            `/gudang/retur-masuk/${selectedReturn.id}/konfirmasi`,
            { condition },
            {
                preserveScroll: true,
                onSuccess: () => setSelectedReturn(null),
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const tabs = [
        { key: 'pending', label: `Menunggu konfirmasi ${counts.pending}` },
        { key: 'confirmed', label: `Dikonfirmasi ${counts.confirmed}` },
        { key: 'lost', label: `Tidak sampai ${counts.lost}` },
    ];

    return (
        <AppLayout>
            <Head title="Retur Masuk" />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Retur Masuk</h1>
                    <p className="text-sm text-muted-foreground">
                        Konfirmasi kondisi barang yang kembali. Barang belum kembali setelah 14 hari dianggap tidak sampai.
                    </p>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-4 border-b text-sm">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => switchTab(t.key)}
                            className={`pb-2 font-medium ${
                                tab === t.key
                                    ? 'border-b-2 border-primary text-primary'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                {/* Table */}
                {returns.data.length === 0 ? (
                    <EmptyState
                        title="Tidak ada data retur"
                        description="Belum ada order retur pada tab ini."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-md border bg-card">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2.5">No. pesanan</th>
                                    <th className="px-3 py-2.5">Toko</th>
                                    <th className="px-3 py-2.5">Alasan retur</th>
                                    <th className="px-3 py-2.5">Ongkir ditanggung</th>
                                    <th className="px-3 py-2.5">Resi retur</th>
                                    <th className="px-3 py-2.5">Umur</th>
                                    <th className="px-3 py-2.5">Kondisi barang</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {returns.data.map((row) => {
                                    const isSelected = selectedReturn?.id === row.id;
                                    const isNearLimit = row.age_days >= 13 && row.condition === 'pending';

                                    return (
                                        <tr
                                            key={row.id}
                                            onClick={() => setSelectedReturn(row)}
                                            className={`cursor-pointer hover:bg-muted/40 ${
                                                isSelected
                                                    ? 'bg-blue-50/80'
                                                    : isNearLimit
                                                      ? 'bg-amber-50/70'
                                                      : ''
                                            }`}
                                        >
                                            <td className="px-3 py-2.5 font-mono text-xs font-semibold">
                                                {row.no_pesanan}
                                            </td>
                                            <td className="px-3 py-2.5">{row.store_name}</td>
                                            <td className="px-3 py-2.5">{row.reason}</td>
                                            <td className="px-3 py-2.5">
                                                {row.shipping_bearer === 'seller' ? 'Penjual' : 'Marketplace'}
                                            </td>
                                            <td className="px-3 py-2.5 font-mono text-xs">{row.no_resi}</td>
                                            <td className="px-3 py-2.5">
                                                {isNearLimit ? (
                                                    <Badge className="bg-amber-100 text-amber-800">
                                                        {row.age_days} hari
                                                    </Badge>
                                                ) : (
                                                    `${row.age_days} hari`
                                                )}
                                            </td>
                                            <td className="px-3 py-2.5">
                                                {isSelected && row.condition === 'pending' ? (
                                                    <Badge variant="default">Dipilih</Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        {conditionLabels[row.condition] ?? row.condition}
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Panel Konfirmasi Order Terpilih */}
                {selectedReturn && selectedReturn.condition === 'pending' && (
                    <Card>
                        <CardContent className="space-y-4 p-4">
                            <div className="text-sm font-semibold">
                                Konfirmasi order {selectedReturn.no_pesanan} · {selectedReturn.items_summary}
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                    disabled={submitting}
                                    onClick={() => handleConfirm('sellable')}
                                >
                                    Kembali, layak jual
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={submitting}
                                    onClick={() => handleConfirm('unsellable')}
                                >
                                    Kembali, tidak layak jual
                                </Button>
                                <Button
                                    variant="outline"
                                    disabled={submitting}
                                    onClick={() => handleConfirm('lost')}
                                >
                                    Tidak sampai
                                </Button>
                                <Button
                                    variant="secondary"
                                    onClick={() => router.visit(route('warehouse.returns.inspect', selectedReturn.id))}
                                >
                                    Periksa Lengkap (Bukti & Per Item)
                                </Button>
                            </div>

                            <div className="divide-y rounded-md border text-xs text-muted-foreground">
                                <div className="flex justify-between px-3 py-2">
                                    <span className="font-medium text-foreground">Layak jual</span>
                                    <span>Stok fisik bertambah, pendapatan batal, kerugian hanya packing Rp600</span>
                                </div>
                                <div className="flex justify-between px-3 py-2">
                                    <span className="font-medium text-foreground">Tidak layak jual</span>
                                    <span>Dicatat barang rusak, kerugian HPP + packing Rp600</span>
                                </div>
                                <div className="flex justify-between px-3 py-2">
                                    <span className="font-medium text-foreground">Tidak sampai</span>
                                    <span>Tanpa stok kembali, kerugian HPP + packing Rp600</span>
                                </div>
                            </div>

                            <p className="text-xs text-muted-foreground">
                                Nominal ongkir retur diisi CS atau admin, bukan gudang. Harga jual dan laba tidak ditampilkan.
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
