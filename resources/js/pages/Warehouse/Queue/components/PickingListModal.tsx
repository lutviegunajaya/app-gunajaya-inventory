import { useState } from 'react';
import { Check, Copy, Printer } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { AppModal } from '@/components/app-modal';
import type { PickingListData } from '../types';

interface Props {
    open: boolean;
    onClose: () => void;
    loading: boolean;
    data: PickingListData | null;
    onStartPacking: () => void;
    processingStart: boolean;
}

export default function PickingListModal({
    open,
    onClose,
    loading,
    data,
    onStartPacking,
    processingStart,
}: Props) {
    const [activeTab, setActiveTab] = useState<'akumulasi' | 'per_pesanan'>('akumulasi');
    const [pickedIds, setPickedIds] = useState<number[]>([]);
    const [copied, setCopied] = useState(false);

    const togglePicked = (productId: number) => {
        setPickedIds((prev) =>
            prev.includes(productId) ? prev.filter((id) => id !== productId) : [...prev, productId],
        );
    };

    const buildWhatsappText = (): string => {
        if (!data) return '';
        const today = new Intl.DateTimeFormat('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            timeZone: 'Asia/Jakarta',
        }).format(new Date());

        const lines: string[] = [
            '*RINCIAN BARANG PACKING*',
            `Tgl ${today} · ${data.summary.order_count} order`,
            '----------------',
        ];

        if (activeTab === 'akumulasi') {
            lines.push('*Akumulasi (urut rak)*');
            data.items.forEach((item, idx) => {
                lines.push(`${idx + 1}. ${item.rack_code} | ${item.name} (${item.sku}) → *${item.total_qty} pcs*`);
            });
        } else {
            lines.push('*Per Pesanan*');
            data.per_order.forEach((order, idx) => {
                lines.push(`${idx + 1}. *${order.no_pesanan}* (${order.store_name} · ${order.courier_name})`);
                order.items.forEach((it) => {
                    lines.push(`   - ${it.rack_code} | ${it.name} (${it.sku}) × ${it.qty}`);
                });
            });
        }

        lines.push('----------------');
        lines.push(
            `Total: ${data.summary.order_count} order · ${data.summary.unique_sku_count} jenis · ${data.summary.total_pcs} pcs`,
        );

        return lines.join('\n');
    };

    const handleCopyWhatsapp = async () => {
        const text = buildWhatsappText();
        if (!text) return;
        await navigator.clipboard.writeText(text);
        setCopied(true);
        setTimeout(() => setCopied(false), 2500);
    };

    return (
        <AppModal
            open={open}
            onClose={onClose}
            title="Rincian Barang"
            subtitle="Dihitung ulang saat dibuka. Order yang dibatalkan CS tidak ikut."
            maxWidth="max-w-4xl"
        >
            {loading || !data ? (
                <div className="py-12 text-center text-sm text-muted-foreground">
                    Menghitung ulang rincian barang...
                </div>
            ) : (
                <div className="space-y-4">
                    <div className="flex items-center gap-4 border-b">
                        <button
                            type="button"
                            onClick={() => setActiveTab('akumulasi')}
                            className={`border-b-2 pb-2 text-sm font-medium transition ${
                                activeTab === 'akumulasi'
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Akumulasi barang
                        </button>
                        <button
                            type="button"
                            onClick={() => setActiveTab('per_pesanan')}
                            className={`border-b-2 pb-2 text-sm font-medium transition ${
                                activeTab === 'per_pesanan'
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Per Pesanan
                        </button>
                    </div>

                    {activeTab === 'akumulasi' ? (
                        <div className="max-h-64 overflow-y-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2">Foto</th>
                                        <th className="px-3 py-2">Produk</th>
                                        <th className="px-3 py-2">SKU</th>
                                        <th className="px-3 py-2">Lokasi rak</th>
                                        <th className="px-3 py-2 text-right">Total qty</th>
                                        <th className="px-3 py-2 text-center">Ambil</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {data.items.map((item) => (
                                        <tr key={item.product_id} className="hover:bg-muted/30">
                                            <td className="px-3 py-2 text-xs text-muted-foreground">
                                                {item.photo_path ? (
                                                    <img
                                                        src={item.photo_path}
                                                        alt={item.name}
                                                        className="h-8 w-8 rounded object-cover"
                                                    />
                                                ) : (
                                                    '[foto]'
                                                )}
                                            </td>
                                            <td className="px-3 py-2 font-medium">{item.name}</td>
                                            <td className="px-3 py-2 font-mono text-xs">{item.sku}</td>
                                            <td className="px-3 py-2">
                                                <span className="rounded bg-blue-50 px-2 py-0.5 font-mono text-xs font-medium text-blue-700">
                                                    {item.rack_code}
                                                </span>
                                            </td>
                                            <td className="px-3 py-2 text-right font-semibold">{item.total_qty}</td>
                                            <td className="px-3 py-2 text-center">
                                                <Checkbox
                                                    checked={pickedIds.includes(item.product_id)}
                                                    onCheckedChange={() => togglePicked(item.product_id)}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <div className="max-h-64 space-y-2 overflow-y-auto">
                            {data.per_order.map((order) => (
                                <div key={order.id} className="rounded-lg border p-3 text-sm">
                                    <div className="mb-1 flex items-center justify-between font-medium">
                                        <span>{order.no_pesanan}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {order.store_name} · {order.courier_name}
                                        </span>
                                    </div>
                                    <ul className="space-y-1 text-xs text-muted-foreground">
                                        {order.items.map((it, idx) => (
                                            <li key={idx} className="flex justify-between">
                                                <span>
                                                    [{it.rack_code}] {it.sku} · {it.name}
                                                </span>
                                                <span className="font-semibold text-foreground">×{it.qty}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <div className="flex items-center justify-between text-xs">
                            <span className="font-medium text-foreground">
                                Pratinjau salinan WhatsApp{' '}
                                <span className="font-normal text-muted-foreground">
                                    ikut tab aktif ({activeTab === 'akumulasi' ? 'Akumulasi' : 'Per Pesanan'})
                                </span>
                            </span>
                            {copied && (
                                <span className="inline-flex items-center gap-1 rounded bg-emerald-100 px-2 py-0.5 text-emerald-700">
                                    <Check className="h-3 w-3" /> Tersalin ke clipboard
                                </span>
                            )}
                        </div>
                        <pre className="max-h-40 overflow-y-auto rounded-lg border border-emerald-200 bg-emerald-50/70 p-3 font-mono text-xs text-emerald-950 whitespace-pre-wrap">
                            {buildWhatsappText()}
                        </pre>
                    </div>

                    <div className="flex items-center justify-between rounded-lg bg-muted/50 px-3 py-2 text-xs">
                        <div className="flex gap-4 font-medium">
                            <span>{data.summary.order_count} order</span>
                            <span>{data.summary.unique_sku_count} jenis barang</span>
                            <span>{data.summary.total_pcs} total pcs</span>
                        </div>
                        <span className="text-muted-foreground">Urut lokasi rak untuk rute ambil</span>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <div className="flex gap-2">
                            <Button type="button" variant="outline" onClick={handleCopyWhatsapp}>
                                <Copy className="mr-1.5 h-4 w-4" />
                                Salin untuk WhatsApp
                            </Button>
                            <Button type="button" variant="outline" onClick={() => window.print()}>
                                <Printer className="mr-1.5 h-4 w-4" />
                                Cetak / simpan PDF (A4)
                            </Button>
                        </div>
                        <Button
                            type="button"
                            onClick={onStartPacking}
                            disabled={processingStart || data.summary.order_count === 0}
                        >
                            Mulai Packing ({data.summary.order_count} order)
                        </Button>
                    </div>
                </div>
            )}
        </AppModal>
    );
}
