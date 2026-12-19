import { useMemo, useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface PrintOrderItem {
    id: number;
    qty: number;
    sku: string;
    name: string;
    barcode: string;
    weight_g: number;
    rack_code: string;
}

interface Props {
    order: {
        id: number;
        no_pesanan: string;
        no_resi: string | null;
        nama_penerima: string | null;
        pickup_session: string | null;
        store: { id: number; name: string; platform: string } | null;
        courier: { id: number; official_name: string } | null;
        items: PrintOrderItem[];
    };
    initialTab: string;
}

function BarcodeBars({ value }: { value: string }) {
    return (
        <div className="flex flex-col items-center py-2">
            <div className="flex h-12 items-end gap-[2px]">
                {Array.from({ length: 34 }).map((_, i) => (
                    <div
                        key={i}
                        className="bg-black"
                        style={{
                            width: i % 3 === 0 ? '3px' : '1.5px',
                            height: i % 5 === 0 ? '48px' : '42px',
                        }}
                    />
                ))}
            </div>
            <span className="mt-1 font-mono text-xs tracking-wider">{value}</span>
        </div>
    );
}

export default function PrintPreview({ order, initialTab }: Props) {
    const [tab, setTab] = useState(initialTab || 'label_resi');
    const [labelSize, setLabelSize] = useState('100 × 150 mm (A6)');
    const [slipSize, setSlipSize] = useState('Roll 80 mm');
    const [copies, setCopies] = useState(1);

    const totalPcs = useMemo(() => order.items.reduce((sum, i) => sum + i.qty, 0), [order.items]);
    const totalWeightKg = useMemo(() => {
        const g = order.items.reduce((sum, i) => sum + i.weight_g * i.qty, 0);
        return (g / 1000).toFixed(1).replace('.', ',');
    }, [order.items]);

    const nowWib = new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    }).format(new Date());

    return (
        <AppLayout>
            <Head title={`Pratinjau Cetak - ${order.no_pesanan}`} />

            <div className="space-y-5">
                <div className="print:hidden">
                    <nav className="mb-2 flex items-center gap-2 text-sm text-muted-foreground">
                        <Link href="/gudang/antrean" className="text-blue-600 hover:underline">
                            Antrean
                        </Link>
                        <span>›</span>
                        <Link
                            href={`/gudang/antrean/${order.id}/packing`}
                            className="text-blue-600 hover:underline"
                        >
                            {order.no_pesanan}
                        </Link>
                        <span>›</span>
                        <span className="font-medium text-foreground">Pratinjau Cetak</span>
                    </nav>
                    <h1 className="text-2xl font-bold tracking-tight">Pratinjau Cetak</h1>
                    <p className="text-sm text-muted-foreground">
                        Cetak lewat fitur cetak browser. Ukuran dipilih di Pengaturan, bisa diubah per cetak.
                    </p>
                </div>

                <div className="flex flex-wrap gap-6 border-b text-sm print:hidden">
                    {[
                        { key: 'label_resi', label: 'Label resi' },
                        { key: 'slip_packing', label: 'Slip packing' },
                        { key: 'label_produk', label: 'Label barcode produk' },
                        { key: 'rincian_barang', label: 'Rincian Barang (A4)' },
                    ].map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => setTab(t.key)}
                            className={`border-b-2 pb-2 font-medium transition ${
                                tab === t.key
                                    ? 'border-blue-600 text-blue-600'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Preview Canvas */}
                    <div className="flex flex-wrap items-start justify-center gap-6 rounded-xl border bg-muted/30 p-6 lg:col-span-2 print:border-0 print:bg-white print:p-0">
                        {(tab === 'label_resi' || tab === 'slip_packing') && (
                            <>
                                <div className="w-72 rounded-lg border border-dashed bg-white p-4 text-xs shadow-sm">
                                    <div className="mb-2 text-[10px] text-muted-foreground">
                                        Label resi {labelSize}
                                    </div>
                                    <div className="flex items-center justify-between font-bold">
                                        <span className="text-sm">{order.courier?.official_name ?? 'Kurir'}</span>
                                        <span className="rounded bg-blue-50 px-2 py-0.5 text-[10px] text-blue-700">
                                            Reguler
                                        </span>
                                    </div>
                                    <BarcodeBars value={order.no_resi ?? order.no_pesanan} />
                                    <div className="mt-2 border-t pt-2">
                                        <div className="font-semibold">
                                            Penerima: {order.nama_penerima ?? '-'}
                                        </div>
                                        <div className="text-muted-foreground">
                                            Alamat penerima dari label marketplace
                                        </div>
                                    </div>
                                    <div className="mt-2 border-t pt-2">
                                        <div className="font-semibold">
                                            Pengirim: {order.store?.name ?? '-'}
                                        </div>
                                        <div className="text-muted-foreground">No. pesanan {order.no_pesanan}</div>
                                    </div>
                                    <div className="mt-2 border-t pt-2">
                                        <div>
                                            {order.items.map((i) => `${i.name} ×${i.qty}`).join(', ')}
                                        </div>
                                        <div className="text-muted-foreground">
                                            Total {totalPcs} pcs · Berat {totalWeightKg} kg
                                        </div>
                                    </div>
                                </div>

                                <div className="w-64 rounded-lg border border-dashed bg-white p-4 text-xs shadow-sm">
                                    <div className="mb-2 text-[10px] text-muted-foreground">
                                        Slip packing {slipSize}
                                    </div>
                                    <div className="text-sm font-bold">SLIP PACKING</div>
                                    <div className="font-mono text-[11px]">{order.no_pesanan}</div>
                                    <div className="mt-1 text-muted-foreground">
                                        Toko: {order.store?.name ?? '-'}
                                        <br />
                                        Kurir: {order.courier?.official_name ?? '-'} · Penerima:{' '}
                                        {order.nama_penerima ?? '-'}
                                    </div>
                                    <table className="mt-3 w-full border-y py-1 text-[11px]">
                                        <thead>
                                            <tr className="border-b text-left">
                                                <th className="py-1">SKU</th>
                                                <th className="py-1">Barang</th>
                                                <th className="py-1 text-right">Qty</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {order.items.map((i) => (
                                                <tr key={i.id}>
                                                    <td className="py-1 font-mono">{i.sku}</td>
                                                    <td className="py-1">{i.name}</td>
                                                    <td className="py-1 text-right">{i.qty}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                    <div className="mt-2 text-[10px] text-muted-foreground">
                                        Dicetak: {nowWib} WIB
                                    </div>
                                    <BarcodeBars value={order.no_pesanan} />
                                </div>
                            </>
                        )}

                        {tab === 'label_produk' && (
                            <div className="grid w-full grid-cols-2 gap-4 sm:grid-cols-3">
                                {order.items.map((i) => (
                                    <div key={i.id} className="rounded-lg border border-dashed bg-white p-3 text-xs">
                                        <div className="font-semibold">{i.name}</div>
                                        <div className="text-[11px] text-muted-foreground">Rak {i.rack_code}</div>
                                        <BarcodeBars value={i.barcode || i.sku} />
                                    </div>
                                ))}
                            </div>
                        )}

                        {tab === 'rincian_barang' && (
                            <div className="w-full rounded-lg border bg-white p-6 text-xs">
                                <div className="mb-3 flex justify-between border-b pb-2">
                                    <div>
                                        <div className="text-base font-bold">RINCIAN BARANG (A4)</div>
                                        <div>No. Pesanan: {order.no_pesanan}</div>
                                    </div>
                                    <div className="text-right text-muted-foreground">{nowWib} WIB</div>
                                </div>
                                <table className="w-full text-left">
                                    <thead>
                                        <tr className="border-b">
                                            <th className="py-1.5">Rak</th>
                                            <th className="py-1.5">SKU</th>
                                            <th className="py-1.5">Nama Barang</th>
                                            <th className="py-1.5 text-right">Qty</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {order.items.map((i) => (
                                            <tr key={i.id} className="border-b">
                                                <td className="py-1.5 font-mono">{i.rack_code}</td>
                                                <td className="py-1.5 font-mono">{i.sku}</td>
                                                <td className="py-1.5">{i.name}</td>
                                                <td className="py-1.5 text-right font-semibold">{i.qty}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    {/* Right Settings Panel */}
                    <div className="space-y-4 print:hidden">
                        <div className="space-y-3 rounded-xl border bg-card p-4 text-sm">
                            <div className="font-semibold">Pengaturan cetak</div>
                            <div>
                                <label className="text-xs text-muted-foreground">Ukuran label resi</label>
                                <select
                                    value={labelSize}
                                    onChange={(e) => setLabelSize(e.target.value)}
                                    className="mt-1 h-9 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option>100 × 150 mm (A6)</option>
                                    <option>80 × 100 mm</option>
                                </select>
                            </div>
                            <div>
                                <label className="text-xs text-muted-foreground">Ukuran slip packing</label>
                                <select
                                    value={slipSize}
                                    onChange={(e) => setSlipSize(e.target.value)}
                                    className="mt-1 h-9 w-full rounded-md border bg-background px-3 text-sm"
                                >
                                    <option>Roll 80 mm</option>
                                    <option>Roll 58 mm</option>
                                </select>
                            </div>
                            <div>
                                <label className="text-xs text-muted-foreground">Jumlah salinan</label>
                                <Input
                                    type="number"
                                    min={1}
                                    max={10}
                                    value={copies}
                                    onChange={(e) => setCopies(Number(e.target.value) || 1)}
                                    className="mt-1"
                                />
                            </div>
                        </div>

                        <div className="rounded-xl border bg-card p-4 text-xs text-muted-foreground">
                            <div className="mb-1 font-semibold text-foreground">Ukuran lain yang disiapkan</div>
                            Label resi 80 × 100 mm untuk paket ringan. Slip roll 58 mm. Label produk 58 × 40,
                            40 × 30, dan 30 × 20 mm. Rincian Barang A4 PDF.
                        </div>

                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                            <div className="mb-1 font-semibold">Catatan iPhone</div>
                            Cetak dari iPhone hanya ke printer yang mendukung AirPrint. Sebaiknya cetak label dari
                            komputer di meja packing.
                        </div>

                        <div className="flex gap-2">
                            <Button type="button" className="flex-1" onClick={() => window.print()}>
                                <Printer className="mr-1.5 h-4 w-4" />
                                Cetak
                            </Button>
                            <Button type="button" variant="outline" className="flex-1" onClick={() => window.print()}>
                                Simpan PDF
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
