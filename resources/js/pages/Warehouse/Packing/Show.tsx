import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Camera, CheckCircle2, Flashlight, Printer } from 'lucide-react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface PackingItem {
    id: number;
    product_id: number;
    qty: number;
    scanned_qty: number;
    product: {
        id: number;
        sku: string;
        name: string;
        barcode: string | null;
        photo_path: string | null;
        packing_notes: string | null;
        weight_g: number | null;
        rack_code: string;
    } | null;
}

interface Props {
    order: {
        id: number;
        no_pesanan: string;
        no_resi: string | null;
        nama_penerima: string | null;
        catatan: string | null;
        status_gudang: string;
        status_pesanan: string;
        pickup_session: string | null;
        created_at: string;
        store: { id: number; name: string; platform: string } | null;
        courier: { id: number; official_name: string } | null;
        items: PackingItem[];
    };
    nextOrder: { id: number; no_pesanan: string } | null;
}

function playBeep(type: 'success' | 'error') {
    try {
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = type === 'success' ? 'sine' : 'sawtooth';
        osc.frequency.value = type === 'success' ? 880 : 220;
        gain.gain.value = 0.12;
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + (type === 'success' ? 0.12 : 0.28));
    } catch {
        // Ignore audio errors if blocked by browser autoplay policy
    }
}

export default function PackingShow({ order: initialOrder, nextOrder }: Props) {
    const [items, setItems] = useState<PackingItem[]>(initialOrder.items);
    const [scanCode, setScanCode] = useState('');
    const [noResi, setNoResi] = useState(initialOrder.no_resi ?? '');
    const [feedback, setFeedback] = useState<{ type: 'success' | 'error'; message: string } | null>(null);
    const [torchOn, setTorchOn] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const scanInputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        scanInputRef.current?.focus();
    }, []);

    const totalQty = useMemo(() => items.reduce((sum, i) => sum + i.qty, 0), [items]);
    const totalScanned = useMemo(() => items.reduce((sum, i) => sum + i.scanned_qty, 0), [items]);
    const allMatched = items.length > 0 && items.every((i) => i.scanned_qty >= i.qty);

    const packingNotes = useMemo(() => {
        const notes = items
            .map((i) => i.product?.packing_notes)
            .filter((n): n is string => Boolean(n));
        if (initialOrder.catatan) notes.unshift(initialOrder.catatan);
        return Array.from(new Set(notes));
    }, [items, initialOrder.catatan]);

    const handleScanSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        const code = scanCode.trim();
        if (!code) return;

        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch(`/gudang/antrean/${initialOrder.id}/scan`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ code }),
        });

        const data = await res.json();
        setScanCode('');
        scanInputRef.current?.focus();

        if (!res.ok || !data.ok) {
            playBeep('error');
            setFeedback({ type: 'error', message: data.message ?? 'Salah barang.' });
            return;
        }

        playBeep('success');
        setFeedback({ type: 'success', message: data.message });
        setItems((prev) =>
            prev.map((item) =>
                item.id === data.item_id ? { ...item, scanned_qty: data.scanned_qty } : item,
            ),
        );
    };

    const handleSaveTracking = async () => {
        if (!noResi.trim()) return;
        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch(`/gudang/antrean/${initialOrder.id}/resi`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ no_resi: noResi.trim() }),
        });
        const data = await res.json();
        if (res.ok && data.ok) {
            setFeedback({ type: 'success', message: data.message });
        } else {
            setFeedback({
                type: 'error',
                message: data.errors?.no_resi?.[0] ?? data.message ?? 'Gagal menyimpan resi.',
            });
        }
    };

    const handleCompletePacking = (goNext = false) => {
        setSubmitting(true);
        router.post(
            `/gudang/antrean/${initialOrder.id}/selesai-packing`,
            { no_resi: noResi.trim() },
            {
                onSuccess: () => {
                    if (goNext && nextOrder) {
                        router.visit(`/gudang/antrean/${nextOrder.id}/packing`);
                    }
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const formatTimeWib = (iso: string) =>
        new Intl.DateTimeFormat('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'Asia/Jakarta',
        }).format(new Date(iso));

    return (
        <AppLayout>
            <Head title={`Packing ${initialOrder.no_pesanan}`} />

            <div className="space-y-5">
                {/* Breadcrumb (Layar 7 & 25) */}
                <nav className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Link href="/gudang/antrean" className="text-blue-600 hover:underline">
                        Antrean
                    </Link>
                    <span>›</span>
                    <span className="font-medium text-foreground">{initialOrder.no_pesanan}</span>
                </nav>

                <div className="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Packing pesanan {initialOrder.no_pesanan}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {initialOrder.store?.name ?? '-'} · {initialOrder.courier?.official_name ?? '-'} ·
                            Penerima {initialOrder.nama_penerima ?? '-'} · masuk {formatTimeWib(initialOrder.created_at)} ·{' '}
                            {items.length} item ({totalQty} pcs)
                        </p>
                    </div>
                    <span className="rounded-full bg-blue-100 px-3 py-1 text-xs font-medium text-blue-800">
                        {initialOrder.status_gudang === 'proses_packing'
                            ? 'Proses Packing'
                            : initialOrder.status_gudang}
                    </span>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Left Column: Scanner + Items */}
                    <div className="space-y-4 lg:col-span-2">
                        {/* Mobile Camera Preview Banner (visible on small screens) */}
                        <div className="flex flex-col items-center justify-center rounded-xl bg-slate-900 p-6 text-center text-white md:hidden">
                            <Camera className="mb-2 h-6 w-6 text-slate-300" />
                            <p className="text-xs text-slate-300">Arahkan kamera ke barcode barang</p>
                        </div>

                        <form onSubmit={handleScanSubmit} className="flex gap-2">
                            <Button
                                type="button"
                                variant={torchOn ? 'default' : 'outline'}
                                onClick={() => setTorchOn((v) => !v)}
                                className="md:hidden"
                            >
                                <Flashlight className="mr-1 h-4 w-4" />
                                Senter
                            </Button>
                            <Input
                                ref={scanInputRef}
                                value={scanCode}
                                onChange={(e) => setScanCode(e.target.value)}
                                placeholder="Scan barcode barang (kolom siap scanner)"
                                className="h-12 border-2 border-blue-500 text-base"
                            />
                            <Button type="submit" className="h-12 px-5">
                                Scan
                            </Button>
                        </form>

                        {feedback && (
                            <div
                                className={`rounded-xl border px-4 py-3 text-sm font-medium ${
                                    feedback.type === 'error'
                                        ? 'border-red-300 bg-red-50 text-red-800'
                                        : 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                }`}
                            >
                                {feedback.message}
                            </div>
                        )}

                        {/* Items Table */}
                        <div className="overflow-hidden rounded-xl border bg-card">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/40 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2.5">Foto</th>
                                        <th className="px-3 py-2.5">Produk (ringkas)</th>
                                        <th className="px-3 py-2.5">Rak</th>
                                        <th className="px-3 py-2.5 text-center">Scan</th>
                                        <th className="px-3 py-2.5 text-right">Status</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {items.map((item) => {
                                        const matched = item.scanned_qty >= item.qty;
                                        return (
                                            <tr key={item.id}>
                                                <td className="px-3 py-3 text-xs text-muted-foreground">
                                                    {item.product?.photo_path ? (
                                                        <img
                                                            src={item.product.photo_path}
                                                            alt={item.product.name}
                                                            className="h-9 w-9 rounded object-cover"
                                                        />
                                                    ) : (
                                                        '[foto]'
                                                    )}
                                                </td>
                                                <td className="px-3 py-3">
                                                    <div className="font-medium">
                                                        <span className="font-mono text-xs text-muted-foreground">
                                                            {item.product?.sku}
                                                        </span>{' '}
                                                        · {item.product?.name}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground md:hidden">
                                                        Rak {item.product?.rack_code ?? '-'}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-3 font-mono text-xs">
                                                    {item.product?.rack_code ?? '-'}
                                                </td>
                                                <td className="px-3 py-3 text-center font-semibold">
                                                    {item.scanned_qty} / {item.qty}
                                                </td>
                                                <td className="px-3 py-3 text-right">
                                                    {matched ? (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800">
                                                            <CheckCircle2 className="h-3 w-3" /> Cocok
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                                                            Belum
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        {packingNotes.length > 0 && (
                            <div className="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                                <span className="font-semibold">Catatan packing:</span>{' '}
                                {packingNotes.join(' · ')}
                            </div>
                        )}
                    </div>

                    {/* Right Column: Progress, Tracking, Print, Complete */}
                    <div className="space-y-4">
                        <div className="rounded-xl border bg-card p-4">
                            <div className="text-xs font-medium text-muted-foreground">Progres</div>
                            <div className="mt-1 text-2xl font-bold">
                                {totalScanned} / {totalQty} pcs
                            </div>
                            <div className="mt-2 h-2.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full bg-blue-600 transition-all"
                                    style={{ width: `${totalQty > 0 ? (totalScanned / totalQty) * 100 : 0}%` }}
                                />
                            </div>
                        </div>

                        <div className="space-y-2 rounded-xl border bg-card p-4">
                            <div className="text-sm font-semibold">Nomor resi</div>
                            <div className="flex gap-2">
                                <Input
                                    value={noResi}
                                    onChange={(e) => setNoResi(e.target.value)}
                                    placeholder="Scan / isi resi (jika belum ada)"
                                />
                                <Button type="button" variant="outline" onClick={handleSaveTracking}>
                                    Simpan
                                </Button>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Tanpa resi, paket tidak bisa Diterima Kurir
                            </p>
                        </div>

                        <div className="rounded-xl border border-dashed bg-card p-4 text-xs text-muted-foreground">
                            <div className="mb-1 font-semibold text-foreground">Pratinjau label</div>
                            {initialOrder.store?.name} · {initialOrder.no_pesanan} · {totalQty} pcs ·{' '}
                            {initialOrder.nama_penerima ?? '-'} (80 mm / 100×150 mm)
                        </div>

                        <Link
                            href={`/gudang/antrean/${initialOrder.id}/cetak`}
                            className="inline-flex w-full items-center justify-center rounded-md border bg-background px-4 py-2.5 text-sm font-medium hover:bg-muted"
                        >
                            <Printer className="mr-2 h-4 w-4" />
                            Cetak label / slip packing
                        </Link>

                        <Button
                            type="button"
                            className="w-full"
                            disabled={!allMatched || !noResi.trim() || submitting}
                            onClick={() => handleCompletePacking(false)}
                        >
                            Selesai packing (aktif jika semua cocok)
                        </Button>

                        {nextOrder && (
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full"
                                disabled={!allMatched || !noResi.trim() || submitting}
                                onClick={() => handleCompletePacking(true)}
                            >
                                Simpan dan order berikutnya
                            </Button>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
