import { BarcodeScanModal } from '@/components/barcode-scan-modal';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Camera,
    CheckCircle2,
    Download,
    Eye,
    Package,
    Plus,
    Printer,
    Search,
    Trash2,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface ProductTier {
    tier: number;
    label: string;
    min_qty: number;
    max_qty: number | null;
    price_per_pcs: number;
    is_default: boolean;
}

interface ProductRow {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    barcode: string | null;
    photo_url: string | null;
    location_code: string | null;
    stock_physical: number;
    stock_reserved: number;
    stock_available: number;
    stock_min: number;
    is_low_stock: boolean;
    is_out_of_stock: boolean;
    hpp: number;
    suggested_price: number;
    is_wholesale: boolean;
    default_min_qty: number;
    tiers: ProductTier[];
    pending_hpp_suggestion: {
        id: number;
        suggested_hpp: number;
        reference_note: string | null;
    } | null;
    unit: string;
    is_active: boolean;
}

interface PaginatedProducts {
    data: ProductRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}

interface CatalogProps {
    products: PaginatedProducts;
    filters: {
        search: string;
        category: string;
        rack: string;
        low_stock: boolean;
        status: string;
    };
    categories: string[];
    locations: Array<{ id: number; code: string }>;
    lowStockCount: number;
    totalProductCount: number;
    wholesaleHppLimit: number;
    canEdit: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Katalog Produk', href: '/produk' },
];

function formatNumber(value: number): string {
    return Math.round(value).toLocaleString('id-ID');
}

export default function ProductsIndex({
    products,
    filters,
    categories,
    locations,
    lowStockCount,
    totalProductCount,
    canEdit,
}: CatalogProps) {
    const { props } = usePage<SharedData>();
    const [search, setSearch] = useState(filters.search ?? '');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [selectAllFiltered, setSelectAllFiltered] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [scanModalOpen, setScanModalOpen] = useState(false);

    useEffect(() => {
        setSearch(filters.search ?? '');
    }, [filters.search]);

    const applyFilters = (next: Partial<CatalogProps['filters']>) => {
        const merged = { ...filters, ...next };
        router.get(
            '/produk',
            {
                search: merged.search || undefined,
                category: merged.category || undefined,
                rack: merged.rack || undefined,
                low_stock: merged.low_stock ? 1 : undefined,
                status: merged.status && merged.status !== 'all' ? merged.status : undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const resetFilters = () => {
        setSearch('');
        setSelectedIds([]);
        setSelectAllFiltered(false);
        router.get('/produk', {}, { preserveState: true, replace: true });
    };

    const pageIds = products.data.map((p) => p.id);
    const allPageSelected =
        pageIds.length > 0 && pageIds.every((id) => selectedIds.includes(id));

    const toggleSelectAllPage = (checked: boolean) => {
        setSelectAllFiltered(false);
        if (checked) {
            setSelectedIds(Array.from(new Set([...selectedIds, ...pageIds])));
        } else {
            setSelectedIds(selectedIds.filter((id) => !pageIds.includes(id)));
        }
    };

    const toggleRow = (id: number, checked: boolean) => {
        setSelectAllFiltered(false);
        if (checked) {
            setSelectedIds((prev) => (prev.includes(id) ? prev : [...prev, id]));
        } else {
            setSelectedIds((prev) => prev.filter((item) => item !== id));
        }
    };

    const handleBulkPreview = () => {
        if (selectedIds.length === 0) return;
        router.visit(`/produk/${selectedIds[0]}`);
    };

    const handlePrintLabels = (ids?: number[]) => {
        const targetIds = ids && ids.length > 0 ? ids : selectedIds;
        const query = targetIds.length > 0 ? `?ids=${targetIds.join(',')}` : '';
        window.open(`/produk/cetak-label${query}`, '_blank', 'noopener,noreferrer');
    };

    const handleExport = () => {
        const params = new URLSearchParams();
        if (!selectAllFiltered && selectedIds.length > 0) {
            params.set('ids', selectedIds.join(','));
        } else {
            if (filters.search) params.set('search', filters.search);
            if (filters.category) params.set('category', filters.category);
            if (filters.rack) params.set('rack', filters.rack);
            if (filters.low_stock) params.set('low_stock', '1');
            if (filters.status && filters.status !== 'all') params.set('status', filters.status);
        }
        window.location.href = `/produk/ekspor?${params.toString()}`;
    };

    const hasActiveFilters = Boolean(
        filters.search || filters.category || filters.rack || filters.low_stock || (filters.status && filters.status !== 'all'),
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Katalog Produk" />

            <div className="space-y-4 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Katalog Produk
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            HPP hanya diubah admin dan setiap perubahan tercatat. CS dan gudang hanya melihat.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handlePrintLabels()}
                        >
                            <Printer className="mr-1.5 h-4 w-4" />
                            Cetak label barcode
                        </Button>
                        {canEdit && (
                            <Button asChild>
                                <Link href="/produk/tambah">
                                    <Plus className="mr-1.5 h-4 w-4" />
                                    Tambah produk
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}

                {props.flash?.error && (
                    <ErrorState pattern="validation" message={props.flash.error} />
                )}

                {/* Filter bar */}
                <div className="flex flex-wrap items-center gap-2">
                    <form onSubmit={handleSearchSubmit} className="relative min-w-[240px] flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama, SKU, atau barcode"
                            className="pl-9"
                        />
                    </form>

                    <Button
                        type="button"
                        className="bg-blue-600 text-white hover:bg-blue-700"
                        onClick={() => setScanModalOpen(true)}
                    >
                        <Camera className="mr-1.5 h-4 w-4" />
                        Scan kamera HP
                    </Button>

                    <Select
                        value={filters.category || '__all__'}
                        onValueChange={(val) =>
                            applyFilters({ category: val === '__all__' ? '' : val })
                        }
                    >
                        <SelectTrigger className="w-[175px]">
                            <SelectValue placeholder="Kategori: semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all__">Kategori: semua</SelectItem>
                            {categories.map((cat) => (
                                <SelectItem key={cat} value={cat}>
                                    {cat}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.rack || '__all__'}
                        onValueChange={(val) =>
                            applyFilters({ rack: val === '__all__' ? '' : val })
                        }
                    >
                        <SelectTrigger className="w-[155px]">
                            <SelectValue placeholder="Rak: semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__all__">Rak: semua</SelectItem>
                            {locations.map((loc) => (
                                <SelectItem key={loc.id} value={loc.code}>
                                    {loc.code}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        variant="outline"
                        className={cn(
                            'border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100',
                            filters.low_stock && 'border-amber-600 bg-amber-200 font-semibold',
                        )}
                        onClick={() => applyFilters({ low_stock: !filters.low_stock })}
                    >
                        Stok menipis ({lowStockCount})
                    </Button>
                </div>

                {/* Bulk Selection Bar */}
                {selectedIds.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-900 px-4 py-2.5 text-white">
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <span className="font-semibold">
                                {selectAllFiltered
                                    ? `Semua ${products.total} hasil filter dipilih`
                                    : `${selectedIds.length} produk dipilih`}
                            </span>
                            <button
                                type="button"
                                className="text-xs text-slate-300 underline-offset-2 hover:text-white hover:underline"
                                onClick={() => toggleSelectAllPage(true)}
                            >
                                Pilih semua halaman
                            </button>
                            <span className="text-slate-500">·</span>
                            <button
                                type="button"
                                className="text-xs text-slate-300 underline-offset-2 hover:text-white hover:underline"
                                onClick={() => {
                                    setSelectAllFiltered(true);
                                    setSelectedIds(pageIds);
                                }}
                            >
                                Pilih semua hasil filter
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={handleBulkPreview}
                            >
                                <Eye className="mr-1 h-3.5 w-3.5" />
                                Preview
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                className="bg-blue-600 text-white hover:bg-blue-700"
                                onClick={() => handlePrintLabels(selectedIds)}
                            >
                                <Printer className="mr-1 h-3.5 w-3.5" />
                                Cetak label barcode
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={handleExport}
                            >
                                <Download className="mr-1 h-3.5 w-3.5" />
                                Ekspor
                            </Button>
                            {canEdit && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="destructive"
                                    onClick={() => setDeleteDialogOpen(true)}
                                >
                                    <Trash2 className="mr-1 h-3.5 w-3.5" />
                                    Hapus Terpilih ({selectedIds.length})
                                </Button>
                            )}
                        </div>
                    </div>
                )}

                <p className="text-xs text-muted-foreground">
                    Preview: foto besar, tier grosir, riwayat HPP, kartu stok. Admin: ubah HPP, tier grosir, data produk · riwayat HPP · kemasan: harga beli lusin/dus dibagi isi = HPP per pcs.
                </p>

                {/* Table or Empty State */}
                {products.data.length === 0 ? (
                    totalProductCount === 0 ? (
                        <EmptyState
                            variant="default"
                            icon={Package}
                            title="Katalog produk masih kosong"
                            description="Belum ada produk terdaftar. Tambahkan produk pertama untuk mulai mencatat stok dan order."
                            actionLabel={canEdit ? 'Tambah produk' : undefined}
                            actionHref={canEdit ? '/produk/tambah' : undefined}
                        />
                    ) : (
                        <EmptyState
                            variant={filters.search ? 'search' : 'filter'}
                            title={
                                filters.search
                                    ? `Tidak ada produk untuk "${filters.search}"`
                                    : 'Tidak ada produk yang cocok dengan filter'
                            }
                            description="Ubah kata kunci pencarian, kategori, atau rak untuk melihat produk lainnya."
                            actionLabel="Reset filter"
                            onAction={resetFilters}
                        />
                    )
                ) : (
                    <div className="overflow-x-auto rounded-lg border bg-card">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                                <tr>
                                    <th className="w-10 px-3 py-3">
                                        <Checkbox
                                            checked={allPageSelected}
                                            onCheckedChange={(checked) =>
                                                toggleSelectAllPage(Boolean(checked))
                                            }
                                            aria-label="Pilih semua di halaman ini"
                                        />
                                    </th>
                                    <th className="px-3 py-3">Foto</th>
                                    <th className="px-3 py-3">Produk</th>
                                    <th className="px-3 py-3">Rak</th>
                                    <th className="px-3 py-3 text-right">Fisik</th>
                                    <th className="px-3 py-3 text-right">Dipesan</th>
                                    <th className="px-3 py-3">Tersedia</th>
                                    <th className="px-3 py-3">HPP</th>
                                    <th className="px-3 py-3">Harga saran</th>
                                    <th className="px-3 py-3">Status</th>
                                    <th className="px-3 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {products.data.map((product) => {
                                    const otherTiers = product.tiers.filter((t) => !t.is_default);
                                    const isChecked = selectedIds.includes(product.id);

                                    return (
                                        <tr
                                            key={product.id}
                                            className={cn(
                                                'transition-colors hover:bg-muted/30',
                                                product.is_out_of_stock && 'bg-red-50/70 hover:bg-red-50',
                                                !product.is_out_of_stock &&
                                                    product.pending_hpp_suggestion &&
                                                    'bg-amber-50/70 hover:bg-amber-50',
                                            )}
                                        >
                                            <td className="px-3 py-3 align-middle">
                                                <Checkbox
                                                    checked={isChecked}
                                                    onCheckedChange={(checked) =>
                                                        toggleRow(product.id, Boolean(checked))
                                                    }
                                                    aria-label={`Pilih ${product.name}`}
                                                />
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                {product.photo_url ? (
                                                    <img
                                                        src={product.photo_url}
                                                        alt={product.name}
                                                        className="h-10 w-10 rounded border object-cover"
                                                    />
                                                ) : (
                                                    <div className="flex h-10 w-10 items-center justify-center rounded border bg-muted text-[10px] text-muted-foreground">
                                                        [foto]
                                                    </div>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                <Link
                                                    href={`/produk/${product.id}`}
                                                    className="font-medium text-foreground hover:underline"
                                                >
                                                    {product.name}
                                                </Link>
                                                <div className="font-mono text-xs text-muted-foreground">
                                                    {product.sku}
                                                    {product.barcode ? ` · ${product.barcode}` : ''}
                                                </div>
                                            </td>
                                            <td className="px-3 py-3 align-middle font-mono text-xs">
                                                {product.location_code ?? '-'}
                                            </td>
                                            <td className="px-3 py-3 text-right align-middle tabular-nums">
                                                {formatNumber(product.stock_physical)}
                                            </td>
                                            <td className="px-3 py-3 text-right align-middle tabular-nums">
                                                {formatNumber(product.stock_reserved)}
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                <div className="flex items-center gap-1.5">
                                                    {product.is_out_of_stock ? (
                                                        <span className="font-semibold text-red-600">
                                                            Habis
                                                        </span>
                                                    ) : (
                                                        <>
                                                            <span className="font-semibold tabular-nums">
                                                                {formatNumber(product.stock_available)}
                                                            </span>
                                                            {product.is_low_stock && (
                                                                <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                                    Menipis
                                                                </Badge>
                                                            )}
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    <span className="tabular-nums">
                                                        {formatNumber(product.hpp)}
                                                    </span>
                                                    {product.pending_hpp_suggestion && (
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                            Saran{' '}
                                                            {formatNumber(
                                                                product.pending_hpp_suggestion
                                                                    .suggested_hpp,
                                                            )}
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                {product.is_wholesale ? (
                                                    <div>
                                                        <div className="font-semibold tabular-nums">
                                                            Tier 2: {formatNumber(product.suggested_price)}{' '}
                                                            <span className="font-normal text-muted-foreground">
                                                                (min {product.default_min_qty} pcs)
                                                            </span>
                                                        </div>
                                                        <div className="text-[11px] text-muted-foreground tabular-nums">
                                                            {otherTiers
                                                                .map(
                                                                    (t) =>
                                                                        `T${t.tier} ${formatNumber(t.price_per_pcs)}`,
                                                                )
                                                                .join(' · ')}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <span className="tabular-nums">
                                                        {formatNumber(product.suggested_price)}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 align-middle">
                                                {!product.is_active ? (
                                                    <Badge variant="secondary">Nonaktif</Badge>
                                                ) : product.is_out_of_stock ? (
                                                    <Badge className="bg-slate-200 text-slate-700 hover:bg-slate-200">
                                                        Tidak bisa dipilih
                                                    </Badge>
                                                ) : (
                                                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                        Aktif
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-3 py-3 text-right align-middle">
                                                <Button asChild size="sm" variant="outline">
                                                    <Link href={`/produk/${product.id}`}>Preview</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>

                        {/* Pagination */}
                        {products.last_page > 1 && (
                            <div className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-xs text-muted-foreground">
                                <span>
                                    Menampilkan {products.data.length} dari {products.total} produk (Halaman{' '}
                                    {products.current_page} / {products.last_page})
                                </span>
                                <div className="flex flex-wrap gap-1">
                                    {products.links.map((link, idx) => (
                                        <Button
                                            key={idx}
                                            type="button"
                                            size="sm"
                                            variant={link.active ? 'default' : 'outline'}
                                            disabled={!link.url}
                                            onClick={() => link.url && router.visit(link.url)}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                        />
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}
            </div>

            <BarcodeScanModal
                open={scanModalOpen}
                onOpenChange={setScanModalOpen}
                onDetected={(code) => {
                    setSearch(code);
                    applyFilters({ search: code });
                }}
            />

            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Hapus Produk Terpilih</DialogTitle>
                        <DialogDescription>
                            Anda akan menghapus <strong>{selectedIds.length}</strong> produk terpilih. Produk yang masih terikat pada pesanan aktif akan dilewati otomatis, sedangkan riwayat transaksi lama tetap aman.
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
                                    '/produk/hapus-massal',
                                    { product_ids: selectedIds },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setSelectedIds([]);
                                            setSelectAllFiltered(false);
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
