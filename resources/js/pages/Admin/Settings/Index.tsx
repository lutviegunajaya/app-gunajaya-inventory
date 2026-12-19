import { AppModal } from '@/components/app-modal';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Copy, Settings2, Truck } from 'lucide-react';
import { useMemo, useState } from 'react';

interface StoreOption {
    id: number;
    name: string;
    platform: string;
    is_active: boolean;
}

interface FeeSettingData {
    id?: number;
    store_id: number | null;
    marketplace_fixed_fee: string | number;
    refund_fixed_fee_on_return: boolean;
    packing_fee: string | number;
    platform_fee_pct: string | number;
    ad_benchmark_pct: string | number;
    return_benchmark_pct: string | number;
    target_margin_pct: string | number;
    wholesale_hpp_limit: string | number;
    effective_from?: string;
}

type WholesaleTier = {
    tier: number;
    label: string;
    min_qty: number;
    max_qty: number | null;
    display_qty: string;
    divisor: number;
    rounding: 'nearest' | 'ceil';
    is_default: boolean;
};

type GlobalSettingsData = {
    wholesale_hpp_limit: number;
    wholesale_tiers: WholesaleTier[];
    monitor_days_limit: number;
    ready_before_minutes: number;
    return_lost_days: number;
    return_provisional_days: number;
    daily_return_alert_pct: number;
    cpc_spike_alert_pct: number;
    low_stock_days: number;
    warehouse_can_see_profit: boolean;
};

interface CourierSummary {
    id: number;
    official_name: string;
    pickup_sessions: string[];
    ready_before_minutes: number;
}

interface SettingsPageProps {
    stores: StoreOption[];
    selectedStoreId: number | null;
    activeFee: FeeSettingData;
    globalFee: FeeSettingData;
    globalSettings: GlobalSettingsData;
    divisor: number;
    thresholds: { before_ad_sync: number; after_ad_sync: number };
    couriers: CourierSummary[];
}

type TabKey = 'biaya' | 'tier' | 'kurir' | 'ambang' | 'retur';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Pengaturan', href: '/pengaturan/biaya' },
];

function platformLabel(platform: string): string {
    switch (platform) {
        case 'shopee':
            return 'Shopee';
        case 'tiktok_shop':
            return 'TikTok Shop';
        default:
            return 'Lainnya';
    }
}

function roundTo100(amount: number, mode: 'nearest' | 'ceil'): number {
    if (mode === 'ceil') {
        return Math.ceil(amount / 100) * 100;
    }
    return Math.round(amount / 100) * 100;
}

export default function SettingsIndex({
    stores,
    selectedStoreId,
    activeFee,
    globalSettings,
    couriers,
}: SettingsPageProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const [activeTab, setActiveTab] = useState<TabKey>('biaya');
    const [copyModalOpen, setCopyModalOpen] = useState(false);

    const feeForm = useForm({
        store_id: selectedStoreId,
        marketplace_fixed_fee: Number(activeFee.marketplace_fixed_fee ?? 1250),
        refund_fixed_fee_on_return: Boolean(activeFee.refund_fixed_fee_on_return ?? true),
        packing_fee: Number(activeFee.packing_fee ?? 600),
        platform_fee_pct: Number(activeFee.platform_fee_pct ?? 22.5),
        ad_benchmark_pct: Number(activeFee.ad_benchmark_pct ?? 11),
        return_benchmark_pct: Number(activeFee.return_benchmark_pct ?? 9),
        target_margin_pct: Number(activeFee.target_margin_pct ?? 13),
        wholesale_hpp_limit: Number(activeFee.wholesale_hpp_limit ?? 2000),
    });

    const globalForm = useForm<GlobalSettingsData>({
        wholesale_hpp_limit: Number(globalSettings.wholesale_hpp_limit ?? 2000),
        wholesale_tiers: globalSettings.wholesale_tiers ?? [],
        monitor_days_limit: Number(globalSettings.monitor_days_limit ?? 7),
        ready_before_minutes: Number(globalSettings.ready_before_minutes ?? 60),
        return_lost_days: Number(globalSettings.return_lost_days ?? 14),
        return_provisional_days: Number(globalSettings.return_provisional_days ?? 20),
        daily_return_alert_pct: Number(globalSettings.daily_return_alert_pct ?? 10),
        cpc_spike_alert_pct: Number(globalSettings.cpc_spike_alert_pct ?? 50),
        low_stock_days: Number(globalSettings.low_stock_days ?? 5),
        warehouse_can_see_profit: Boolean(globalSettings.warehouse_can_see_profit ?? false),
    });

    const copyForm = useForm<{ source_store_id: number | null; target_store_ids: number[] }>({
        source_store_id: selectedStoreId,
        target_store_ids: [],
    });

    const liveCalc = useMemo(() => {
        const totalPct =
            Number(feeForm.data.platform_fee_pct) +
            Number(feeForm.data.ad_benchmark_pct) +
            Number(feeForm.data.return_benchmark_pct) +
            Number(feeForm.data.target_margin_pct);
        const divisor = Math.max(0.001, Number((1 - totalPct / 100).toFixed(4)));
        const fixedTotal =
            Number(feeForm.data.marketplace_fixed_fee) + Number(feeForm.data.packing_fee);
        const beforeSync =
            Number(feeForm.data.target_margin_pct) +
            Number(feeForm.data.ad_benchmark_pct) +
            Number(feeForm.data.return_benchmark_pct);
        const afterSync =
            Number(feeForm.data.target_margin_pct) +
            Number(feeForm.data.return_benchmark_pct);

        return {
            totalPct,
            divisor,
            fixedTotal,
            beforeSync,
            afterSync,
            isInvalid: totalPct >= 100,
        };
    }, [feeForm.data]);

    const handleStoreChange = (storeIdStr: string) => {
        const id = Number(storeIdStr);
        router.get('/pengaturan/biaya', { store_id: id }, { preserveState: false });
    };

    const handlePrimarySave = () => {
        if (activeTab === 'biaya') {
            feeForm.post('/pengaturan/biaya', { preserveScroll: true });
        } else if (activeTab !== 'kurir') {
            globalForm.post('/pengaturan/biaya/global', { preserveScroll: true });
        }
    };

    const toggleCopyTarget = (id: number) => {
        const current = copyForm.data.target_store_ids;
        if (current.includes(id)) {
            copyForm.setData(
                'target_store_ids',
                current.filter((item) => item !== id),
            );
        } else {
            copyForm.setData('target_store_ids', [...current, id]);
        }
    };

    const handleCopySubmit = () => {
        copyForm.post('/pengaturan/biaya/salin', {
            preserveScroll: true,
            onSuccess: () => {
                setCopyModalOpen(false);
                copyForm.setData('target_store_ids', []);
            },
        });
    };

    const updateTierField = (index: number, field: keyof WholesaleTier, value: unknown) => {
        const updated = [...globalForm.data.wholesale_tiers];
        if (field === 'is_default' && value === true) {
            updated.forEach((t, idx) => {
                updated[idx] = { ...t, is_default: idx === index };
            });
        } else {
            updated[index] = { ...updated[index], [field]: value };
        }
        globalForm.setData('wholesale_tiers', updated);
    };

    const defaultTier = globalForm.data.wholesale_tiers.find((t) => t.is_default) ?? globalForm.data.wholesale_tiers[0];
    const otherStores = stores.filter((s) => s.id !== selectedStoreId);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Biaya & Parameter" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Pengaturan</h1>
                        <p className="text-sm text-muted-foreground">
                            Perubahan hanya memengaruhi order berikutnya. Order lama memakai snapshot saat dibuat.
                        </p>
                    </div>
                    {activeTab !== 'kurir' && (
                        <Button
                            type="button"
                            onClick={handlePrimarySave}
                            disabled={feeForm.processing || globalForm.processing || (activeTab === 'biaya' && liveCalc.isInvalid)}
                        >
                            Simpan perubahan
                        </Button>
                    )}
                </div>

                {/* Flash Messages */}
                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}
                {props.flash?.error && (
                    <ErrorState pattern="validation" title="Gagal menyimpan" message={props.flash.error} />
                )}

                {/* Tabs */}
                <div className="flex flex-wrap gap-1 border-b border-border">
                    {(
                        [
                            { key: 'biaya', label: 'Parameter biaya' },
                            { key: 'tier', label: 'Tier grosir' },
                            { key: 'kurir', label: 'Kurir dan jadwal' },
                            { key: 'ambang', label: 'Ambang peringatan' },
                            { key: 'retur', label: 'Aturan retur' },
                        ] as { key: TabKey; label: string }[]
                    ).map((tab) => (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => setActiveTab(tab.key)}
                            className={cn(
                                'border-b-2 px-4 py-2 text-sm font-medium transition-colors',
                                activeTab === tab.key
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>

                {/* Tab 1: Parameter biaya */}
                {activeTab === 'biaya' && (
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
                        {/* Column 1: Per toko */}
                        <Card>
                            <CardHeader className="pb-3">
                                <div className="flex items-center justify-between gap-2">
                                    <CardTitle className="text-base">Per toko</CardTitle>
                                    {stores.length > 0 && (
                                        <Select
                                            value={selectedStoreId ? String(selectedStoreId) : ''}
                                            onValueChange={handleStoreChange}
                                        >
                                            <SelectTrigger className="w-[210px]">
                                                <SelectValue placeholder="Pilih toko" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {stores.map((store) => (
                                                    <SelectItem key={store.id} value={String(store.id)}>
                                                        {store.name} · {platformLabel(store.platform)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    )}
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {liveCalc.isInvalid && (
                                    <ErrorState
                                        pattern="validation"
                                        title="Total persentase melebihi batas"
                                        message="Total potongan platform, patokan iklan, patokan retur, dan target margin harus kurang dari 100%."
                                    />
                                )}

                                <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                    <Label htmlFor="platform_fee_pct">Potongan platform (%)</Label>
                                    <Input
                                        id="platform_fee_pct"
                                        type="number"
                                        step="0.1"
                                        value={feeForm.data.platform_fee_pct}
                                        onChange={(e) => feeForm.setData('platform_fee_pct', Number(e.target.value))}
                                    />
                                </div>

                                <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                    <div>
                                        <Label htmlFor="return_benchmark_pct">Patokan retur (%)</Label>
                                        <p className="text-xs text-muted-foreground">
                                            Batas wajar untuk laporan, tidak dipotong dari order
                                        </p>
                                    </div>
                                    <Input
                                        id="return_benchmark_pct"
                                        type="number"
                                        step="0.1"
                                        value={feeForm.data.return_benchmark_pct}
                                        onChange={(e) => feeForm.setData('return_benchmark_pct', Number(e.target.value))}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                        <div>
                                            <Label htmlFor="marketplace_fixed_fee">
                                                Biaya tetap marketplace per pesanan (Rp)
                                            </Label>
                                            <p className="text-xs text-muted-foreground">
                                                {feeForm.data.refund_fixed_fee_on_return
                                                    ? 'Dikembalikan saat retur: Ya, tidak memotong laba order retur'
                                                    : 'Tidak dikembalikan saat retur'}
                                            </p>
                                        </div>
                                        <Input
                                            id="marketplace_fixed_fee"
                                            type="number"
                                            step="50"
                                            value={feeForm.data.marketplace_fixed_fee}
                                            onChange={(e) =>
                                                feeForm.setData('marketplace_fixed_fee', Number(e.target.value))
                                            }
                                        />
                                    </div>
                                    <label className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <Checkbox
                                            checked={feeForm.data.refund_fixed_fee_on_return}
                                            onCheckedChange={(checked) =>
                                                feeForm.setData('refund_fixed_fee_on_return', Boolean(checked))
                                            }
                                        />
                                        <span>Kembalikan biaya tetap marketplace saat order diretur</span>
                                    </label>
                                </div>

                                <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                    <div>
                                        <Label htmlFor="packing_fee">Biaya packing per pesanan (Rp)</Label>
                                        <p className="text-xs text-muted-foreground">
                                            Menjadi kerugian saat retur
                                        </p>
                                    </div>
                                    <Input
                                        id="packing_fee"
                                        type="number"
                                        step="50"
                                        value={feeForm.data.packing_fee}
                                        onChange={(e) => feeForm.setData('packing_fee', Number(e.target.value))}
                                    />
                                </div>

                                <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                    <div>
                                        <Label htmlFor="ad_benchmark_pct">Patokan iklan (%)</Label>
                                        <p className="text-xs text-muted-foreground">
                                            Batas wajar untuk laporan, tidak dipotong dari order
                                        </p>
                                    </div>
                                    <Input
                                        id="ad_benchmark_pct"
                                        type="number"
                                        step="0.1"
                                        value={feeForm.data.ad_benchmark_pct}
                                        onChange={(e) => feeForm.setData('ad_benchmark_pct', Number(e.target.value))}
                                    />
                                </div>

                                <div className="grid grid-cols-[1fr_140px] items-center gap-3">
                                    <Label>Biaya iklan per order</Label>
                                    <Badge variant="secondary" className="justify-center py-1 text-xs">
                                        Proporsional omzet
                                    </Badge>
                                </div>

                                <div className="grid grid-cols-[1fr_120px] items-center gap-3">
                                    <Label htmlFor="target_margin_pct">Target margin (%)</Label>
                                    <Input
                                        id="target_margin_pct"
                                        type="number"
                                        step="0.1"
                                        value={feeForm.data.target_margin_pct}
                                        onChange={(e) => feeForm.setData('target_margin_pct', Number(e.target.value))}
                                    />
                                </div>

                                {feeForm.errors.target_margin_pct && (
                                    <p className="text-xs text-red-600">{feeForm.errors.target_margin_pct}</p>
                                )}

                                <p className="border-t pt-3 text-xs text-muted-foreground">
                                    Berlaku dari tanggal tertentu · tersimpan di riwayat · semua persentase dan biaya
                                    dibaca dari sini, tidak ditulis mati.
                                </p>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    disabled={otherStores.length === 0}
                                    onClick={() => {
                                        copyForm.setData('source_store_id', selectedStoreId);
                                        setCopyModalOpen(true);
                                    }}
                                >
                                    <Copy className="mr-1.5 h-3.5 w-3.5" />
                                    Salin ke toko lain
                                </Button>
                            </CardContent>
                        </Card>

                        {/* Column 2: Global */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Global</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex items-center justify-between border-b pb-3 text-sm">
                                    <span className="text-muted-foreground">Batas HPP saran grosir</span>
                                    <span className="font-semibold">
                                        {formatRupiah(globalForm.data.wholesale_hpp_limit)}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between border-b pb-3 text-sm">
                                    <span className="text-muted-foreground">Tier saran default</span>
                                    <span className="font-semibold">
                                        {defaultTier
                                            ? `Tier ${defaultTier.tier}, min ${defaultTier.min_qty}`
                                            : 'Tier 2, min 3'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between border-b pb-3 text-sm">
                                    <span className="text-muted-foreground">Hari Perlu Dipantau</span>
                                    <span className="font-semibold">{globalForm.data.monitor_days_limit} hari</span>
                                </div>
                                <div className="flex items-center justify-between border-b pb-3 text-sm">
                                    <span className="text-muted-foreground">Paket siap sebelum sesi</span>
                                    <span className="font-semibold">
                                        {Math.round(globalForm.data.ready_before_minutes / 60)} jam (
                                        {globalForm.data.ready_before_minutes} menit)
                                    </span>
                                </div>
                                <div className="flex items-center justify-between border-b pb-3 text-sm">
                                    <span className="text-muted-foreground">Retur tidak sampai</span>
                                    <span className="font-semibold">{globalForm.data.return_lost_days} hari</span>
                                </div>
                                <div className="flex items-center justify-between text-sm">
                                    <span className="text-muted-foreground">Masa Sementara retur</span>
                                    <span className="font-semibold">{globalForm.data.return_provisional_days} hari</span>
                                </div>

                                <p className="pt-2 text-xs text-muted-foreground">
                                    Ubah nilai global di tab <strong>Tier grosir</strong>,{' '}
                                    <strong>Ambang peringatan</strong>, atau <strong>Aturan retur</strong>.
                                </p>
                            </CardContent>
                        </Card>

                        {/* Column 3: Tier grosir & Rumus */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Tier grosir</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-xs">
                                        <thead className="bg-muted/50 text-muted-foreground">
                                            <tr>
                                                <th className="px-2.5 py-2 font-medium">Tier</th>
                                                <th className="px-2.5 py-2 font-medium">Qty</th>
                                                <th className="px-2.5 py-2 font-medium">Pembagi</th>
                                                <th className="px-2.5 py-2 font-medium">Bulat</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {globalForm.data.wholesale_tiers.map((tier) => (
                                                <tr
                                                    key={tier.tier}
                                                    className={tier.is_default ? 'bg-blue-50/80 font-medium' : ''}
                                                >
                                                    <td className="px-2.5 py-2">
                                                        {tier.tier}
                                                        {tier.is_default && (
                                                            <span className="block text-[11px] text-blue-700">
                                                                (saran)
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-2.5 py-2">{tier.display_qty}</td>
                                                    <td className="px-2.5 py-2">{tier.divisor}</td>
                                                    <td className="px-2.5 py-2">
                                                        {tier.rounding === 'ceil' ? 'Ke atas' : 'Terdekat'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="space-y-1.5 text-xs text-muted-foreground">
                                    <p>
                                        Harga/pcs = (HPP + (biaya marketplace + packing) / pembagi) / (1 − platform −
                                        patokan iklan − patokan retur − target margin).
                                    </p>
                                    <p className="font-medium text-foreground">
                                        Dengan nilai sekarang: (HPP + {formatRupiah(liveCalc.fixedTotal)} / pembagi) /{' '}
                                        {liveCalc.divisor.toLocaleString('id-ID', {
                                            minimumFractionDigits: 3,
                                            maximumFractionDigits: 3,
                                        })}
                                    </p>
                                </div>

                                <div className="space-y-1 border-t pt-3">
                                    <h4 className="text-sm font-semibold">Ambang</h4>
                                    <p className="text-xs text-muted-foreground">
                                        Margin order:{' '}
                                        <strong className="text-foreground">
                                            {formatPercent(liveCalc.beforeSync, 0)}
                                        </strong>{' '}
                                        sebelum spend iklan diinput,{' '}
                                        <strong className="text-foreground">
                                            {formatPercent(liveCalc.afterSync, 0)}
                                        </strong>{' '}
                                        sesudahnya (target margin + patokan iklan + patokan retur) · retur harian{' '}
                                        {formatPercent(globalForm.data.daily_return_alert_pct, 0)} · lonjakan CPC{' '}
                                        {formatPercent(globalForm.data.cpc_spike_alert_pct, 0)} · stok kurang dari{' '}
                                        {globalForm.data.low_stock_days} hari · jadwal jemputan per kurir (12.00, 16.00)
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab 2: Tier grosir */}
                {activeTab === 'tier' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Pengaturan Tier Grosir &amp; Batas HPP</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="max-w-xs space-y-1.5">
                                <Label htmlFor="wholesale_hpp_limit">Batas HPP saran grosir (Rp)</Label>
                                <Input
                                    id="wholesale_hpp_limit"
                                    type="number"
                                    step="100"
                                    value={globalForm.data.wholesale_hpp_limit}
                                    onChange={(e) =>
                                        globalForm.setData('wholesale_hpp_limit', Number(e.target.value))
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Produk dengan HPP di bawah batas ini otomatis memakai saran harga Tier default.
                                </p>
                            </div>

                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-muted/50 text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2">Tier</th>
                                            <th className="px-3 py-2">Label</th>
                                            <th className="px-3 py-2">Rentang Qty Tampil</th>
                                            <th className="px-3 py-2">Min Order</th>
                                            <th className="px-3 py-2">Pembagi (n)</th>
                                            <th className="px-3 py-2">Pembulatan</th>
                                            <th className="px-3 py-2">Contoh HPP Rp1.000</th>
                                            <th className="px-3 py-2 text-center">Default</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {globalForm.data.wholesale_tiers.map((tier, idx) => {
                                            const samplePrice = roundTo100(
                                                (1000 + liveCalc.fixedTotal / Math.max(1, tier.divisor)) /
                                                    liveCalc.divisor,
                                                tier.rounding,
                                            );
                                            return (
                                                <tr key={tier.tier}>
                                                    <td className="px-3 py-2 font-medium">Tier {tier.tier}</td>
                                                    <td className="px-3 py-2">
                                                        <Input
                                                            value={tier.label}
                                                            onChange={(e) =>
                                                                updateTierField(idx, 'label', e.target.value)
                                                            }
                                                            className="h-8"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <Input
                                                            value={tier.display_qty}
                                                            onChange={(e) =>
                                                                updateTierField(idx, 'display_qty', e.target.value)
                                                            }
                                                            className="h-8"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2 w-24">
                                                        <Input
                                                            type="number"
                                                            min={1}
                                                            value={tier.min_qty}
                                                            onChange={(e) =>
                                                                updateTierField(idx, 'min_qty', Number(e.target.value))
                                                            }
                                                            className="h-8"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2 w-24">
                                                        <Input
                                                            type="number"
                                                            min={1}
                                                            value={tier.divisor}
                                                            onChange={(e) =>
                                                                updateTierField(idx, 'divisor', Number(e.target.value))
                                                            }
                                                            className="h-8"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2 w-36">
                                                        <Select
                                                            value={tier.rounding}
                                                            onValueChange={(val) =>
                                                                updateTierField(
                                                                    idx,
                                                                    'rounding',
                                                                    val as 'nearest' | 'ceil',
                                                                )
                                                            }
                                                        >
                                                            <SelectTrigger className="h-8">
                                                                <SelectValue />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                <SelectItem value="nearest">Terdekat</SelectItem>
                                                                <SelectItem value="ceil">Ke atas</SelectItem>
                                                            </SelectContent>
                                                        </Select>
                                                    </td>
                                                    <td className="px-3 py-2 font-mono text-xs font-semibold">
                                                        {formatRupiah(samplePrice)}
                                                    </td>
                                                    <td className="px-3 py-2 text-center">
                                                        <Checkbox
                                                            checked={tier.is_default}
                                                            onCheckedChange={(checked) =>
                                                                updateTierField(idx, 'is_default', Boolean(checked))
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Tab 3: Kurir dan jadwal */}
                {activeTab === 'kurir' && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-base">Ringkasan Kurir &amp; Jadwal Jemputan</CardTitle>
                                <p className="text-xs text-muted-foreground">
                                    Pengelolaan lengkap kurir dan alias nama CSV ada di halaman Kurir &amp; Alias.
                                </p>
                            </div>
                            <Button asChild size="sm">
                                <Link href="/pengaturan/kurir">
                                    <Truck className="mr-1.5 h-4 w-4" />
                                    Kelola Kurir &amp; Alias
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {couriers.length === 0 ? (
                                <EmptyState
                                    variant="settings"
                                    title="Belum ada kurir aktif"
                                    description="Tambahkan kurir mitra marketplace agar dapat dipilih saat input order."
                                    actionLabel="Buka Kurir & Alias"
                                    actionHref="/pengaturan/kurir"
                                />
                            ) : (
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-left text-sm">
                                        <thead className="bg-muted/50 text-xs text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2">Kurir</th>
                                                <th className="px-3 py-2">Jadwal Jemputan</th>
                                                <th className="px-3 py-2">Batas Paket Siap</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {couriers.map((c) => (
                                                <tr key={c.id}>
                                                    <td className="px-3 py-2 font-medium">{c.official_name}</td>
                                                    <td className="px-3 py-2">
                                                        {c.pickup_sessions.length > 0
                                                            ? c.pickup_sessions.join(' dan ')
                                                            : 'Sesuai permintaan'}
                                                    </td>
                                                    <td className="px-3 py-2">{c.ready_before_minutes} menit</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Tab 4: Ambang peringatan */}
                {activeTab === 'ambang' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Ambang Peringatan &amp; Akses Gudang</CardTitle>
                        </CardHeader>
                        <CardContent className="grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="monitor_days_limit">Hari Perlu Dipantau (hari)</Label>
                                <Input
                                    id="monitor_days_limit"
                                    type="number"
                                    min={1}
                                    value={globalForm.data.monitor_days_limit}
                                    onChange={(e) =>
                                        globalForm.setData('monitor_days_limit', Number(e.target.value))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="daily_return_alert_pct">Peringatan retur harian (%)</Label>
                                <Input
                                    id="daily_return_alert_pct"
                                    type="number"
                                    step="0.5"
                                    value={globalForm.data.daily_return_alert_pct}
                                    onChange={(e) =>
                                        globalForm.setData('daily_return_alert_pct', Number(e.target.value))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="cpc_spike_alert_pct">Peringatan lonjakan CPC (%)</Label>
                                <Input
                                    id="cpc_spike_alert_pct"
                                    type="number"
                                    step="1"
                                    value={globalForm.data.cpc_spike_alert_pct}
                                    onChange={(e) =>
                                        globalForm.setData('cpc_spike_alert_pct', Number(e.target.value))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="low_stock_days">Peringatan stok produk terlaris (hari)</Label>
                                <Input
                                    id="low_stock_days"
                                    type="number"
                                    min={1}
                                    value={globalForm.data.low_stock_days}
                                    onChange={(e) => globalForm.setData('low_stock_days', Number(e.target.value))}
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={globalForm.data.warehouse_can_see_profit}
                                        onCheckedChange={(checked) =>
                                            globalForm.setData('warehouse_can_see_profit', Boolean(checked))
                                        }
                                    />
                                    <span>Izinkan Tim Gudang melihat harga jual dan laba order (default: Tidak)</span>
                                </label>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Tab 5: Aturan retur */}
                {activeTab === 'retur' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Aturan Retur &amp; Batas Waktu</CardTitle>
                        </CardHeader>
                        <CardContent className="grid max-w-2xl grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="return_lost_days">Batas barang retur dianggap tidak sampai (hari)</Label>
                                <Input
                                    id="return_lost_days"
                                    type="number"
                                    min={1}
                                    value={globalForm.data.return_lost_days}
                                    onChange={(e) => globalForm.setData('return_lost_days', Number(e.target.value))}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="return_provisional_days">Masa Sementara retur (hari)</Label>
                                <Input
                                    id="return_provisional_days"
                                    type="number"
                                    min={1}
                                    value={globalForm.data.return_provisional_days}
                                    onChange={(e) =>
                                        globalForm.setData('return_provisional_days', Number(e.target.value))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="ready_before_minutes">
                                    Batas paket siap sebelum sesi jemputan (menit)
                                </Label>
                                <Input
                                    id="ready_before_minutes"
                                    type="number"
                                    min={5}
                                    value={globalForm.data.ready_before_minutes}
                                    onChange={(e) =>
                                        globalForm.setData('ready_before_minutes', Number(e.target.value))
                                    }
                                />
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Modal: Salin parameter biaya ke toko lain */}
            <AppModal
                open={copyModalOpen}
                onOpenChange={setCopyModalOpen}
                title="Salin Parameter Biaya ke Toko Lain"
                subtitle="Semua tarif persentase dan biaya tetap dari toko terpilih akan disalin ke toko tujuan."
                footer={
                    <Button
                        type="button"
                        onClick={handleCopySubmit}
                        disabled={copyForm.processing || copyForm.data.target_store_ids.length === 0}
                    >
                        <Settings2 className="mr-1.5 h-4 w-4" />
                        Salin ({copyForm.data.target_store_ids.length} toko)
                    </Button>
                }
            >
                <div className="space-y-2">
                    {otherStores.length === 0 ? (
                        <EmptyState
                            variant="settings"
                            title="Tidak ada toko tujuan"
                            description="Tambahkan toko lain di menu Pengguna & Toko terlebih dahulu."
                        />
                    ) : (
                        otherStores.map((store) => (
                            <label
                                key={store.id}
                                className="flex cursor-pointer items-center justify-between rounded-md border p-2.5 hover:bg-muted/50"
                            >
                                <div className="flex items-center gap-2.5">
                                    <Checkbox
                                        checked={copyForm.data.target_store_ids.includes(store.id)}
                                        onCheckedChange={() => toggleCopyTarget(store.id)}
                                    />
                                    <span className="text-sm font-medium">{store.name}</span>
                                </div>
                                <Badge variant="outline">{platformLabel(store.platform)}</Badge>
                            </label>
                        ))
                    )}
                </div>
            </AppModal>
        </AppLayout>
    );
}
