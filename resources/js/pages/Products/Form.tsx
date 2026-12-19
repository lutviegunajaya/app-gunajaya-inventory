import { AppModal } from '@/components/app-modal';
import { ErrorState } from '@/components/error-state';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { formatDateWIB, formatRupiah } from '@/utils/format';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, History, Printer, Sparkles, Trash2, Upload } from 'lucide-react';
import { type ChangeEvent, type FormEvent, useMemo, useState } from 'react';

interface PricingTierConfig {
    tier: number;
    label: string;
    min_qty: number;
    max_qty: number | null;
    display_qty: string;
    divisor: number;
    rounding: 'nearest' | 'ceil' | string;
    is_default: boolean;
}

interface PricingConfig {
    divisor: number;
    fixed_total: number;
    wholesale_hpp_limit: number;
    tiers: PricingTierConfig[];
}

interface ProductData {
    id: number;
    sku: string;
    name: string;
    category: string;
    barcode: string;
    photo_url: string | null;
    location_code: string;
    stock_physical: number;
    stock_reserved: number;
    stock_available: number;
    stock_min: number;
    unit: string;
    weight_g: number | null;
    dimensions_cm: string;
    packing_notes: string;
    hpp: number;
    is_active: boolean;
}

interface PendingSuggestion {
    id: number;
    suggested_hpp: number;
    reference_note: string | null;
    supplier: string | null;
    recorded_at: string | null;
    recorded_by_name: string;
    recorded_by_role: string;
    current_suggested_price: number;
    new_suggested_price: number;
    is_wholesale: boolean;
    inventory_value_diff: number;
}

interface HppHistoryRow {
    id: number;
    date: string | null;
    source_label: string;
    old_hpp: number;
    new_hpp: number;
    status: string;
    reference_note: string | null;
    applied_by_name: string;
}

interface FormProps {
    product: ProductData | null;
    pendingSuggestion: PendingSuggestion | null;
    hppHistories: HppHistoryRow[];
    locations: string[];
    categories: string[];
    pricingConfig: PricingConfig;
}

function roundTo100(amount: number, mode: string): number {
    if (mode === 'ceil') {
        return Math.ceil(amount / 100) * 100;
    }
    return Math.round(amount / 100) * 100;
}

function formatNumber(value: number): string {
    return Math.round(value).toLocaleString('id-ID');
}

export default function ProductForm({
    product,
    pendingSuggestion,
    hppHistories,
    locations,
    categories,
    pricingConfig,
}: FormProps) {
    const isEdit = product !== null;
    const { props } = usePage<SharedData>();

    const [packPrice, setPackPrice] = useState<string>(
        product ? String(Math.round(product.hpp)) : '',
    );
    const [packQty, setPackQty] = useState<string>('1');
    const [photoPreview, setPhotoPreview] = useState<string | null>(product?.photo_url ?? null);
    const [generatingBarcode, setGeneratingBarcode] = useState(false);
    const [barcodeError, setBarcodeError] = useState<string | null>(null);
    const [historyModalOpen, setHistoryModalOpen] = useState(false);

    const form = useForm<{
        sku: string;
        name: string;
        category: string;
        barcode: string;
        hpp: string;
        stock_physical: string;
        stock_min: string;
        location_code: string;
        unit: string;
        weight_g: string;
        dimensions_cm: string;
        packing_notes: string;
        photo: File | null;
        remove_photo: boolean;
        is_active: boolean;
    }>({
        sku: product?.sku ?? '',
        name: product?.name ?? '',
        category: product?.category ?? '',
        barcode: product?.barcode ?? '',
        hpp: product ? String(Math.round(product.hpp)) : '0',
        stock_physical: product ? String(product.stock_physical) : '0',
        stock_min: product ? String(product.stock_min) : '0',
        location_code: product?.location_code ?? '',
        unit: product?.unit ?? 'pcs',
        weight_g: product?.weight_g !== null && product?.weight_g !== undefined ? String(product.weight_g) : '',
        dimensions_cm: product?.dimensions_cm ?? '',
        packing_notes: product?.packing_notes ?? '',
        photo: null,
        remove_photo: false,
        is_active: product?.is_active ?? true,
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Katalog Produk', href: '/produk' },
        {
            title: isEdit ? product.name : 'Tambah Produk',
            href: isEdit ? `/produk/${product.id}/ubah` : '/produk/tambah',
        },
    ];

    const numericHpp = Math.max(0, Number(form.data.hpp) || 0);

    const livePricing = useMemo(() => {
        const { divisor, fixed_total, wholesale_hpp_limit, tiers } = pricingConfig;
        if (numericHpp < wholesale_hpp_limit) {
            return {
                isWholesale: true,
                suggestedPrice: 0,
                tiers: tiers.map((t) => ({
                    ...t,
                    pricePerPcs: roundTo100(
                        (numericHpp + fixed_total / Math.max(1, t.divisor)) / divisor,
                        t.rounding,
                    ),
                })),
            };
        }

        return {
            isWholesale: false,
            suggestedPrice: roundTo100((numericHpp + fixed_total) / divisor, 'nearest'),
            tiers: [],
        };
    }, [numericHpp, pricingConfig]);

    const handlePackChange = (nextPrice: string, nextQty: string) => {
        setPackPrice(nextPrice);
        setPackQty(nextQty);
        const p = Number(nextPrice);
        const q = Number(nextQty);
        if (p >= 0 && q > 0) {
            form.setData('hpp', String(Math.round(p / q)));
        }
    };

    const handlePhotoChange = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0] ?? null;
        if (!file) return;
        form.setData((prev) => ({ ...prev, photo: file, remove_photo: false }));
        setPhotoPreview(URL.createObjectURL(file));
    };

    const handleRemovePhoto = () => {
        form.setData((prev) => ({ ...prev, photo: null, remove_photo: true }));
        setPhotoPreview(null);
    };

    const handleGenerateBarcode = async () => {
        setGeneratingBarcode(true);
        setBarcodeError(null);
        try {
            const csrf =
                document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch('/produk/barcode-otomatis', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });
            if (!res.ok) {
                throw new Error('Gagal membuat barcode otomatis.');
            }
            const json = (await res.json()) as { barcode: string };
            form.setData('barcode', json.barcode);
        } catch {
            setBarcodeError('Gagal membuat barcode otomatis. Silakan coba lagi atau ketik manual.');
        } finally {
            setGeneratingBarcode(false);
        }
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            form.transform((data) => ({
                ...data,
                _method: 'PUT',
            }));
            form.post(`/produk/${product.id}`, {
                forceFormData: true,
                preserveScroll: true,
            });
        } else {
            form.post('/produk', {
                forceFormData: true,
            });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? `Ubah Produk — ${product.name}` : 'Tambah Produk'} />

            <form onSubmit={handleSubmit} className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            {isEdit ? 'Ubah Produk' : 'Tambah Produk'}
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Hanya admin yang boleh mengubah HPP, tier grosir, dan data produk.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button asChild type="button" variant="outline">
                            <Link href={isEdit ? `/produk/${product.id}` : '/produk'}>Batal</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Menyimpan...'
                                : isEdit
                                  ? 'Simpan perubahan'
                                  : 'Simpan produk'}
                        </Button>
                    </div>
                </div>

                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}

                {Object.keys(form.errors).length > 0 && (
                    <ErrorState
                        pattern="validation"
                        message="Beberapa isian produk belum valid. Periksa kolom yang ditandai merah."
                    />
                )}

                {barcodeError && <ErrorState pattern="server" message={barcodeError} />}

                {/* Main 2-column grid */}
                <div className="grid gap-5 lg:grid-cols-[1fr_360px]">
                    {/* Left Column */}
                    <div className="space-y-5">
                        {/* Identitas Produk */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Identitas produk</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="sku">SKU (unik, wajib)</Label>
                                        <Input
                                            id="sku"
                                            value={form.data.sku}
                                            onChange={(e) => form.setData('sku', e.target.value)}
                                            placeholder="SKU-001"
                                        />
                                        <InputError message={form.errors.sku} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="name">Nama produk</Label>
                                        <Input
                                            id="name"
                                            value={form.data.name}
                                            onChange={(e) => form.setData('name', e.target.value)}
                                            placeholder="Contoh: Baut M6"
                                        />
                                        <InputError message={form.errors.name} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="category">Kategori</Label>
                                        <Input
                                            id="category"
                                            list="category-options"
                                            value={form.data.category}
                                            onChange={(e) => form.setData('category', e.target.value)}
                                            placeholder="Contoh: Otomotif"
                                        />
                                        <datalist id="category-options">
                                            {categories.map((c) => (
                                                <option key={c} value={c} />
                                            ))}
                                        </datalist>
                                        <InputError message={form.errors.category} />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="barcode">
                                        Barcode (pabrik atau otomatis Code 128)
                                    </Label>
                                    <div className="flex flex-wrap gap-2">
                                        <Input
                                            id="barcode"
                                            className="min-w-[200px] flex-1 font-mono"
                                            value={form.data.barcode}
                                            onChange={(e) => form.setData('barcode', e.target.value)}
                                            placeholder="8991234500317"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={generatingBarcode}
                                            onClick={handleGenerateBarcode}
                                        >
                                            <Sparkles className="mr-1.5 h-4 w-4" />
                                            {generatingBarcode ? 'Membuat...' : 'Buat otomatis'}
                                        </Button>
                                        {isEdit && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    window.open(
                                                        `/produk/cetak-label?ids=${product.id}`,
                                                        '_blank',
                                                        'noopener,noreferrer',
                                                    )
                                                }
                                            >
                                                <Printer className="mr-1.5 h-4 w-4" />
                                                Cetak label
                                            </Button>
                                        )}
                                    </div>
                                    <InputError message={form.errors.barcode} />
                                </div>
                            </CardContent>
                        </Card>

                        {/* HPP */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">HPP</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="pack_price">
                                            Harga beli per kemasan (Rp)
                                        </Label>
                                        <Input
                                            id="pack_price"
                                            type="number"
                                            min={0}
                                            value={packPrice}
                                            onChange={(e) =>
                                                handlePackChange(e.target.value, packQty)
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="pack_qty">Isi per kemasan (pcs)</Label>
                                        <Input
                                            id="pack_qty"
                                            type="number"
                                            min={1}
                                            value={packQty}
                                            onChange={(e) =>
                                                handlePackChange(packPrice, e.target.value)
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="hpp">HPP per pcs (dihitung)</Label>
                                        <Input
                                            id="hpp"
                                            type="number"
                                            min={0}
                                            className="bg-muted/50 text-lg font-bold tabular-nums"
                                            value={form.data.hpp}
                                            onChange={(e) => {
                                                form.setData('hpp', e.target.value);
                                                setPackPrice(e.target.value);
                                                setPackQty('1');
                                            }}
                                        />
                                        <InputError message={form.errors.hpp} />
                                    </div>
                                    {isEdit && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setHistoryModalOpen(true)}
                                        >
                                            <History className="mr-1.5 h-4 w-4" />
                                            Riwayat HPP
                                        </Button>
                                    )}
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    Semua HPP, stok, dan harga memakai satuan pcs. Perubahan HPP tercatat di riwayat dan audit log. Order lama tidak berubah karena menyimpan snapshot HPP.
                                </p>

                                {isEdit && pendingSuggestion && (
                                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-4">
                                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="space-y-1 text-sm text-amber-950">
                                                <div className="font-semibold">
                                                    Saran HPP dari barang masuk (harga terakhir)
                                                </div>
                                                <p className="text-xs leading-relaxed">
                                                    <strong>
                                                        {formatRupiah(
                                                            pendingSuggestion.suggested_hpp,
                                                        )}{' '}
                                                        per pcs
                                                    </strong>{' '}
                                                    · nota{' '}
                                                    {pendingSuggestion.reference_note || '-'} ·{' '}
                                                    {pendingSuggestion.recorded_at
                                                        ? formatDateWIB(
                                                              pendingSuggestion.recorded_at,
                                                          )
                                                        : '-'}{' '}
                                                    · dicatat {pendingSuggestion.recorded_by_name} (
                                                    {pendingSuggestion.recorded_by_role}). HPP aktif
                                                    tetap {formatRupiah(product.hpp)} sampai
                                                    diterapkan.
                                                </p>
                                                <p className="text-xs text-amber-900">
                                                    Dampak jika diterapkan: Harga saran{' '}
                                                    {formatRupiah(
                                                        pendingSuggestion.current_suggested_price,
                                                    )}{' '}
                                                    →{' '}
                                                    {formatRupiah(
                                                        pendingSuggestion.new_suggested_price,
                                                    )}{' '}
                                                    · nilai persediaan{' '}
                                                    {pendingSuggestion.inventory_value_diff >= 0
                                                        ? 'naik'
                                                        : 'turun'}{' '}
                                                    {formatRupiah(
                                                        Math.abs(
                                                            pendingSuggestion.inventory_value_diff,
                                                        ),
                                                    )}{' '}
                                                    · order lama tidak berubah.
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.post(
                                                            `/produk/${product.id}/saran-hpp/${pendingSuggestion.id}/terapkan`,
                                                            {},
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Terapkan
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.post(
                                                            `/produk/${product.id}/saran-hpp/${pendingSuggestion.id}/abaikan`,
                                                            {},
                                                            { preserveScroll: true },
                                                        )
                                                    }
                                                >
                                                    Abaikan
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Harga saran dan tier grosir */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    Harga saran dan tier grosir
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {livePricing.isWholesale ? (
                                    <>
                                        <p className="text-xs text-muted-foreground">
                                            HPP {formatRupiah(numericHpp)} di bawah batas grosir{' '}
                                            {formatRupiah(pricingConfig.wholesale_hpp_limit)}, jadi
                                            katalog menampilkan harga Tier 2 sebagai harga utama dan
                                            Tier 1 sebagai pembanding. Pembagi dan pembulatan diatur
                                            di Pengaturan.
                                        </p>
                                        <div className="overflow-x-auto rounded-lg border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                                                    <tr>
                                                        <th className="px-4 py-2.5">Tier</th>
                                                        <th className="px-4 py-2.5">Rentang qty</th>
                                                        <th className="px-4 py-2.5 text-right">
                                                            Pembagi n
                                                        </th>
                                                        <th className="px-4 py-2.5">Pembulatan</th>
                                                        <th className="px-4 py-2.5 text-right">
                                                            Harga per pcs
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {livePricing.tiers.map((tier) => (
                                                        <tr
                                                            key={tier.tier}
                                                            className={cn(
                                                                tier.is_default && 'bg-blue-50/80',
                                                            )}
                                                        >
                                                            <td className="px-4 py-2.5 font-medium">
                                                                <div className="flex items-center gap-2">
                                                                    <span>{tier.label}</span>
                                                                    {tier.is_default && (
                                                                        <Badge className="bg-blue-100 text-blue-800 hover:bg-blue-100">
                                                                            Disarankan
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-2.5 text-muted-foreground">
                                                                {tier.display_qty}
                                                            </td>
                                                            <td className="px-4 py-2.5 text-right tabular-nums">
                                                                {tier.divisor}
                                                            </td>
                                                            <td className="px-4 py-2.5">
                                                                {tier.rounding === 'ceil'
                                                                    ? 'Ke atas'
                                                                    : 'Terdekat'}
                                                            </td>
                                                            <td
                                                                className={cn(
                                                                    'px-4 py-2.5 text-right tabular-nums',
                                                                    tier.is_default && 'font-bold',
                                                                )}
                                                            >
                                                                {formatNumber(tier.pricePerPcs)}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    </>
                                ) : (
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/20 p-4">
                                        <div>
                                            <div className="text-sm font-medium">
                                                Harga jual saran (satuan)
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                HPP di atas atau sama dengan batas grosir{' '}
                                                {formatRupiah(pricingConfig.wholesale_hpp_limit)}.
                                                Dibulatkan ke Rp100 terdekat.
                                            </div>
                                        </div>
                                        <div className="text-xl font-bold tabular-nums">
                                            {formatRupiah(livePricing.suggestedPrice)}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right Column */}
                    <div className="space-y-5">
                        {/* Foto Produk */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Foto produk</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {photoPreview ? (
                                    <img
                                        src={photoPreview}
                                        alt="Preview foto produk"
                                        className="h-44 w-full rounded-lg border object-cover"
                                    />
                                ) : (
                                    <div className="flex h-36 w-full items-center justify-center rounded-lg border border-dashed bg-muted/40 text-xs text-muted-foreground">
                                        Foto produk
                                    </div>
                                )}
                                <div className="flex flex-wrap items-center gap-2">
                                    <Label
                                        htmlFor="photo-upload"
                                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-md border bg-background px-3 py-1.5 text-xs font-medium hover:bg-muted"
                                    >
                                        <Upload className="h-3.5 w-3.5" />
                                        Unggah foto
                                    </Label>
                                    <input
                                        id="photo-upload"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        className="hidden"
                                        onChange={handlePhotoChange}
                                    />
                                    {photoPreview && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-red-600 hover:text-red-700"
                                            onClick={handleRemovePhoto}
                                        >
                                            <Trash2 className="mr-1 h-3.5 w-3.5" />
                                            Hapus
                                        </Button>
                                    )}
                                </div>
                                <InputError message={form.errors.photo} />
                            </CardContent>
                        </Card>

                        {/* Stok dan Rak */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Stok dan rak</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {isEdit ? (
                                    <div className="grid grid-cols-3 gap-2 rounded-lg border bg-muted/20 p-3 text-center">
                                        <div>
                                            <div className="text-xs text-muted-foreground">
                                                Stok fisik
                                            </div>
                                            <div className="text-lg font-bold tabular-nums">
                                                {product.stock_physical}
                                            </div>
                                        </div>
                                        <div>
                                            <div className="text-xs text-muted-foreground">
                                                Dipesan
                                            </div>
                                            <div className="text-lg font-bold tabular-nums">
                                                {product.stock_reserved}
                                            </div>
                                        </div>
                                        <div>
                                            <div className="text-xs text-muted-foreground">
                                                Tersedia
                                            </div>
                                            <div className="text-lg font-bold tabular-nums">
                                                {product.stock_available}
                                            </div>
                                        </div>
                                    </div>
                                ) : (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="stock_physical">Stok fisik awal</Label>
                                        <Input
                                            id="stock_physical"
                                            type="number"
                                            min={0}
                                            value={form.data.stock_physical}
                                            onChange={(e) =>
                                                form.setData('stock_physical', e.target.value)
                                            }
                                        />
                                        <InputError message={form.errors.stock_physical} />
                                    </div>
                                )}

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="stock_min">Stok minimum</Label>
                                        <Input
                                            id="stock_min"
                                            type="number"
                                            min={0}
                                            value={form.data.stock_min}
                                            onChange={(e) =>
                                                form.setData('stock_min', e.target.value)
                                            }
                                        />
                                        <InputError message={form.errors.stock_min} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="location_code">
                                            Lokasi rak (zona-rak-level)
                                        </Label>
                                        <Input
                                            id="location_code"
                                            list="location-options"
                                            value={form.data.location_code}
                                            onChange={(e) =>
                                                form.setData('location_code', e.target.value)
                                            }
                                            placeholder="A-03-2"
                                        />
                                        <datalist id="location-options">
                                            {locations.map((loc) => (
                                                <option key={loc} value={loc} />
                                            ))}
                                        </datalist>
                                        <InputError message={form.errors.location_code} />
                                    </div>
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    Stok fisik hanya berubah lewat barang masuk, opname, atau penyesuaian di menu Stok.
                                </p>
                            </CardContent>
                        </Card>

                        {/* Satuan dan Packing */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Satuan dan packing</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <div className="grid grid-cols-3 gap-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="unit">Satuan</Label>
                                        <Input
                                            id="unit"
                                            value={form.data.unit}
                                            onChange={(e) => form.setData('unit', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="weight_g">Berat (g)</Label>
                                        <Input
                                            id="weight_g"
                                            type="number"
                                            min={0}
                                            value={form.data.weight_g}
                                            onChange={(e) =>
                                                form.setData('weight_g', e.target.value)
                                            }
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="dimensions_cm">Dimensi (cm)</Label>
                                        <Input
                                            id="dimensions_cm"
                                            value={form.data.dimensions_cm}
                                            onChange={(e) =>
                                                form.setData('dimensions_cm', e.target.value)
                                            }
                                            placeholder="12 x 8 x 4"
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="packing_notes">Catatan packing</Label>
                                    <Input
                                        id="packing_notes"
                                        value={form.data.packing_notes}
                                        onChange={(e) =>
                                            form.setData('packing_notes', e.target.value)
                                        }
                                        placeholder="Mis. Masukkan kantong plastik per 12 pcs"
                                    />
                                    <InputError message={form.errors.packing_notes} />
                                </div>
                            </CardContent>
                        </Card>

                        {/* Status */}
                        {isEdit && (
                            <Card>
                                <CardContent className="flex items-center justify-between p-4">
                                    <div>
                                        <div className="text-sm font-semibold">Status</div>
                                        <div className="text-xs text-muted-foreground">
                                            Produk nonaktif tidak bisa diorder
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {product.is_active ? (
                                            <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                Aktif
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">Nonaktif</Badge>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(
                                                    `/produk/${product.id}/toggle`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {product.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </form>

            {/* Modal Riwayat HPP */}
            {isEdit && (
                <AppModal
                    open={historyModalOpen}
                    onOpenChange={setHistoryModalOpen}
                    title={`Riwayat HPP — ${product.name}`}
                    subtitle={`SKU: ${product.sku} · HPP aktif: ${formatRupiah(product.hpp)}`}
                >
                    {hppHistories.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            Belum ada riwayat perubahan HPP.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2">Tanggal (WIB)</th>
                                        <th className="px-3 py-2">Sumber</th>
                                        <th className="px-3 py-2">HPP lama</th>
                                        <th className="px-3 py-2">HPP baru</th>
                                        <th className="px-3 py-2">Status</th>
                                        <th className="px-3 py-2">Oleh</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {hppHistories.map((h) => (
                                        <tr key={h.id}>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {h.date ? formatDateWIB(h.date) : '-'}
                                            </td>
                                            <td className="px-3 py-2">{h.source_label}</td>
                                            <td className="px-3 py-2 tabular-nums">
                                                {formatRupiah(h.old_hpp)}
                                            </td>
                                            <td className="px-3 py-2 font-semibold tabular-nums">
                                                {formatRupiah(h.new_hpp)}
                                            </td>
                                            <td className="px-3 py-2">
                                                {h.status === 'applied'
                                                    ? 'Diterapkan'
                                                    : h.status === 'pending'
                                                      ? 'Menunggu'
                                                      : 'Diabaikan'}
                                            </td>
                                            <td className="px-3 py-2">{h.applied_by_name}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </AppModal>
            )}
        </AppLayout>
    );
}
