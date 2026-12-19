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
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Plus, Printer } from 'lucide-react';
import { useState } from 'react';

interface PrintSettingRow {
    id: number;
    printer_name: string;
    document_type: string;
    document_label: string;
    paper_size: string;
    orientation: 'portrait' | 'landscape';
    station: string;
    status: 'connected' | 'offline';
    is_default: boolean;
    is_active: boolean;
}

interface PrintSettingsProps {
    printers: PrintSettingRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Pengaturan', href: '/pengaturan/biaya' },
    { title: 'Pengaturan Printer', href: '/pengaturan/printer' },
];

const DOCUMENT_OPTIONS = [
    { type: 'label_resi', label: 'Label resi' },
    { type: 'label_barcode', label: 'Label barcode produk' },
    { type: 'slip_packing', label: 'Slip Rincian Barang' },
    { type: 'rincian_barang', label: 'Rincian Barang (A4)' },
    { type: 'laporan_rekap', label: 'Laporan, rekap' },
];

const PAPER_SIZES = [
    '100 x 150 mm',
    '80 x 100 mm',
    '58 x 40 mm',
    '50 x 30 mm',
    '40 x 30 mm',
    '30 x 20 mm',
    '80 mm (roll)',
    '58 mm (roll)',
    'A4',
];

export default function PrintSettingsIndex({ printers }: PrintSettingsProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState<PrintSettingRow | null>(null);

    const form = useForm<{
        printer_name: string;
        document_type: string;
        document_label: string;
        paper_size: string;
        orientation: 'portrait' | 'landscape';
        station: string;
        status: 'connected' | 'offline';
        is_default: boolean;
    }>({
        printer_name: '',
        document_type: 'label_resi',
        document_label: 'Label resi',
        paper_size: '100 x 150 mm',
        orientation: 'portrait',
        station: 'Packing 1, 2, 3',
        status: 'connected',
        is_default: true,
    });

    const openCreate = () => {
        setEditing(null);
        form.clearErrors();
        form.setData({
            printer_name: '',
            document_type: 'label_resi',
            document_label: 'Label resi',
            paper_size: '100 x 150 mm',
            orientation: 'portrait',
            station: 'Packing 1, 2, 3',
            status: 'connected',
            is_default: true,
        });
        setModalOpen(true);
    };

    const openEdit = (row: PrintSettingRow) => {
        setEditing(row);
        form.clearErrors();
        form.setData({
            printer_name: row.printer_name,
            document_type: row.document_type,
            document_label: row.document_label,
            paper_size: row.paper_size,
            orientation: row.orientation,
            station: row.station,
            status: row.status,
            is_default: row.is_default,
        });
        setModalOpen(true);
    };

    const handleDocTypeChange = (docType: string) => {
        const found = DOCUMENT_OPTIONS.find((d) => d.type === docType);
        form.setData((prev) => ({
            ...prev,
            document_type: docType,
            document_label: found?.label ?? prev.document_label,
        }));
    };

    const handleSubmit = () => {
        if (editing) {
            form.put(`/pengaturan/printer/${editing.id}`, {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        } else {
            form.post('/pengaturan/printer', {
                preserveScroll: true,
                onSuccess: () => setModalOpen(false),
            });
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengaturan Printer dan Ukuran Cetak" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Pengaturan: Printer dan Ukuran Cetak
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Menentukan printer, ukuran kertas, dan stasiun gudang yang memakainya
                        </p>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <Plus className="mr-1.5 h-4 w-4" />
                        Tambah printer
                    </Button>
                </div>

                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}
                {props.flash?.error && (
                    <ErrorState pattern="validation" title="Printer Offline" message={props.flash.error} />
                )}

                {/* Table */}
                <Card>
                    <CardContent className="p-0">
                        {printers.length === 0 ? (
                            <div className="p-6">
                                <EmptyState
                                    variant="settings"
                                    title="Belum ada printer terkonfigurasi"
                                    description="Tambahkan pemetaan printer default per dokumen dan stasiun gudang."
                                    actionLabel="Tambah printer"
                                    onAction={openCreate}
                                />
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-3">Printer</th>
                                            <th className="px-4 py-3">Dokumen</th>
                                            <th className="px-4 py-3">Ukuran</th>
                                            <th className="px-4 py-3">Orientasi</th>
                                            <th className="px-4 py-3">Stasiun</th>
                                            <th className="px-4 py-3">Status</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {printers.map((row) => (
                                            <tr
                                                key={row.id}
                                                className={cn(
                                                    row.status === 'offline' && 'bg-amber-50/70',
                                                    !row.is_active && 'opacity-60',
                                                )}
                                            >
                                                <td className="px-4 py-3 font-medium">{row.printer_name}</td>
                                                <td className="px-4 py-3">{row.document_label}</td>
                                                <td className="px-4 py-3 font-mono text-xs">{row.paper_size}</td>
                                                <td className="px-4 py-3">
                                                    {row.orientation === 'landscape' ? 'Lanskap' : 'Potret'}
                                                </td>
                                                <td className="px-4 py-3">{row.station}</td>
                                                <td className="px-4 py-3">
                                                    {row.status === 'connected' ? (
                                                        <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                            Terhubung
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                            Offline
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex justify-end gap-1.5">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                router.post(
                                                                    `/pengaturan/printer/${row.id}/cetak-tes`,
                                                                    {},
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            Cetak tes
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() => openEdit(row)}
                                                        >
                                                            Ubah
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Info Cards matching Wireframe 39 */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">
                                Cadangan bila printer offline
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-xs text-muted-foreground">
                                Unduh PDF dengan ukuran yang sama · atau AirPrint dari HP (catatan layar 31).
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-semibold">Aturan</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-xs text-muted-foreground">
                                1 dokumen punya 1 printer default per stasiun. Ukuran lain hanya lewat Pratinjau Cetak.
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Modal: Tambah / Ubah Printer */}
            <AppModal
                open={modalOpen}
                onOpenChange={setModalOpen}
                title={editing ? `Ubah Printer: ${editing.printer_name}` : 'Tambah Pengaturan Printer'}
                subtitle="Atur ukuran kertas dan stasiun gudang yang memakai printer ini."
                footer={
                    <Button type="button" onClick={handleSubmit} disabled={form.processing}>
                        <Printer className="mr-1.5 h-4 w-4" />
                        Simpan pengaturan
                    </Button>
                }
            >
                <div className="space-y-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="printer_name">Nama Printer</Label>
                            <Input
                                id="printer_name"
                                value={form.data.printer_name}
                                onChange={(e) => form.setData('printer_name', e.target.value)}
                                placeholder="Contoh: Zebra ZD220 (label)"
                            />
                            {form.errors.printer_name && (
                                <p className="text-xs text-red-600">{form.errors.printer_name}</p>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            <Label>Dokumen</Label>
                            <Select value={form.data.document_type} onValueChange={handleDocTypeChange}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {DOCUMENT_OPTIONS.map((d) => (
                                        <SelectItem key={d.type} value={d.type}>
                                            {d.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label>Ukuran Kertas</Label>
                            <Select
                                value={form.data.paper_size}
                                onValueChange={(val) => form.setData('paper_size', val)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {PAPER_SIZES.map((size) => (
                                        <SelectItem key={size} value={size}>
                                            {size}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1.5">
                            <Label>Orientasi</Label>
                            <Select
                                value={form.data.orientation}
                                onValueChange={(val) =>
                                    form.setData('orientation', val as 'portrait' | 'landscape')
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="portrait">Potret</SelectItem>
                                    <SelectItem value="landscape">Lanskap</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="station">Stasiun Gudang</Label>
                            <Input
                                id="station"
                                value={form.data.station}
                                onChange={(e) => form.setData('station', e.target.value)}
                                placeholder="Contoh: Packing 1, 2, 3"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label>Status Koneksi</Label>
                            <Select
                                value={form.data.status}
                                onValueChange={(val) =>
                                    form.setData('status', val as 'connected' | 'offline')
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="connected">Terhubung</SelectItem>
                                    <SelectItem value="offline">Offline</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_default}
                            onCheckedChange={(checked) => form.setData('is_default', Boolean(checked))}
                        />
                        <span>Jadikan printer default untuk dokumen &amp; stasiun ini</span>
                    </label>
                </div>
            </AppModal>
        </AppLayout>
    );
}
