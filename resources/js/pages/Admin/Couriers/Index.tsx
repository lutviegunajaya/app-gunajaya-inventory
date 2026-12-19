import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Plus, X } from 'lucide-react';
import { type KeyboardEvent, useState } from 'react';

interface CourierRow {
    id: number;
    official_name: string;
    aliases: string[];
    pickup_sessions: string[];
    ready_before_minutes: number;
    is_active: boolean;
}

interface CouriersProps {
    couriers: CourierRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Pengaturan', href: '/pengaturan/biaya' },
    { title: 'Kurir dan Alias', href: '/pengaturan/kurir' },
];

function formatPickupSessions(sessions: string[]): string {
    if (!sessions || sessions.length === 0) {
        return 'Sesuai permintaan';
    }
    if (sessions.length === 1) {
        return `${sessions[0].replace(':', '.')} saja`;
    }
    return sessions.map((s) => s.replace(':', '.')).join(' dan ');
}

function formatReadyMinutes(minutes: number, sessions: string[]): string {
    if (!sessions || sessions.length === 0) {
        return 'Tidak berlaku';
    }
    if (minutes % 60 === 0 && minutes >= 60) {
        return `${minutes / 60} jam`;
    }
    return `${minutes} menit`;
}

export default function CouriersIndex({ couriers }: CouriersProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const [selectedCourier, setSelectedCourier] = useState<CourierRow | null>(
        couriers[0] ?? null,
    );
    const [isCreating, setIsCreating] = useState(couriers.length === 0);
    const [aliasInput, setAliasInput] = useState('');

    const form = useForm<{
        official_name: string;
        aliases: string[];
        pickup_sessions: string[];
        ready_before_minutes: number;
    }>({
        official_name: couriers[0]?.official_name ?? '',
        aliases: couriers[0]?.aliases ?? [],
        pickup_sessions: couriers[0]?.pickup_sessions ?? ['12:00', '16:00'],
        ready_before_minutes: couriers[0]?.ready_before_minutes ?? 60,
    });

    const selectForEdit = (courier: CourierRow) => {
        setIsCreating(false);
        setSelectedCourier(courier);
        setAliasInput('');
        form.clearErrors();
        form.setData({
            official_name: courier.official_name,
            aliases: [...courier.aliases],
            pickup_sessions: [...courier.pickup_sessions],
            ready_before_minutes: courier.ready_before_minutes,
        });
    };

    const startCreate = () => {
        setIsCreating(true);
        setSelectedCourier(null);
        setAliasInput('');
        form.clearErrors();
        form.setData({
            official_name: '',
            aliases: [],
            pickup_sessions: ['12:00', '16:00'],
            ready_before_minutes: 60,
        });
    };

    const addAlias = () => {
        const trimmed = aliasInput.trim();
        if (!trimmed) return;
        const exists = form.data.aliases.some(
            (a) => a.toLowerCase() === trimmed.toLowerCase(),
        );
        if (!exists) {
            form.setData('aliases', [...form.data.aliases, trimmed]);
        }
        setAliasInput('');
    };

    const handleAliasKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            addAlias();
        }
    };

    const removeAlias = (idx: number) => {
        form.setData(
            'aliases',
            form.data.aliases.filter((_, i) => i !== idx),
        );
    };

    const toggleSession = (session: string) => {
        const current = form.data.pickup_sessions;
        if (current.includes(session)) {
            form.setData(
                'pickup_sessions',
                current.filter((s) => s !== session),
            );
        } else {
            form.setData('pickup_sessions', [...current, session].sort());
        }
    };

    const handleSubmit = () => {
        if (isCreating) {
            form.post('/pengaturan/kurir', {
                preserveScroll: true,
                onSuccess: () => {
                    setIsCreating(false);
                },
            });
        } else if (selectedCourier) {
            form.put(`/pengaturan/kurir/${selectedCourier.id}`, {
                preserveScroll: true,
            });
        }
    };

    const activeCount = couriers.filter((c) => c.is_active).length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kurir dan Alias Nama" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Kurir dan Alias Nama</h1>
                        <p className="text-sm text-muted-foreground">
                            Daftar kurir mitra marketplace. Alias dipakai saat impor CSV (huruf besar kecil diabaikan).
                            Jadwal jemputan dipakai di Antrean dan Serah Terima.
                        </p>
                    </div>
                    <Button type="button" onClick={startCreate}>
                        <Plus className="mr-1.5 h-4 w-4" />
                        Tambah kurir
                    </Button>
                </div>

                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}

                <div className="grid grid-cols-1 gap-5 lg:grid-cols-[1fr_380px]">
                    {/* Left: Table */}
                    <Card>
                        <CardContent className="p-0">
                            {couriers.length === 0 ? (
                                <div className="p-6">
                                    <EmptyState
                                        variant="settings"
                                        title="Belum ada kurir"
                                        description="Tambahkan kurir mitra marketplace agar dapat digunakan pada order dan impor CSV."
                                        actionLabel="Tambah kurir"
                                        onAction={startCreate}
                                    />
                                </div>
                            ) : (
                                <>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                <tr>
                                                    <th className="px-4 py-3">Kurir</th>
                                                    <th className="px-4 py-3">Alias nama</th>
                                                    <th className="px-4 py-3">Jadwal jemputan</th>
                                                    <th className="px-4 py-3">Batas paket siap</th>
                                                    <th className="px-4 py-3">Status</th>
                                                    <th className="px-4 py-3 text-right">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {couriers.map((courier) => {
                                                    const isSelected =
                                                        !isCreating && selectedCourier?.id === courier.id;
                                                    return (
                                                        <tr
                                                            key={courier.id}
                                                            className={cn(
                                                                isSelected && 'bg-blue-50/70',
                                                                !courier.is_active && 'opacity-70',
                                                            )}
                                                        >
                                                            <td className="px-4 py-3 font-semibold">
                                                                {courier.official_name}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                <div className="flex flex-wrap gap-1">
                                                                    {courier.aliases.length > 0 ? (
                                                                        courier.aliases.map((alias) => (
                                                                            <Badge
                                                                                key={alias}
                                                                                variant="outline"
                                                                                className="rounded-full text-xs font-normal"
                                                                            >
                                                                                {alias}
                                                                            </Badge>
                                                                        ))
                                                                    ) : (
                                                                        <span className="text-xs text-muted-foreground">
                                                                            -
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </td>
                                                            <td className="px-4 py-3 text-xs">
                                                                {formatPickupSessions(courier.pickup_sessions)}
                                                            </td>
                                                            <td className="px-4 py-3 text-xs">
                                                                {formatReadyMinutes(
                                                                    courier.ready_before_minutes,
                                                                    courier.pickup_sessions,
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3">
                                                                {courier.is_active ? (
                                                                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                        Aktif
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge variant="secondary">Nonaktif</Badge>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-3 text-right">
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    onClick={() => selectForEdit(courier)}
                                                                >
                                                                    Ubah
                                                                </Button>
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                    <div className="border-t px-4 py-3 text-xs text-muted-foreground">
                                        {activeCount} dari {couriers.length} kurir aktif. Kurir tidak dihapus, hanya
                                        dinonaktifkan.
                                    </div>
                                </>
                            )}
                        </CardContent>
                    </Card>

                    {/* Right: Edit / Create Panel & Rules */}
                    <div className="space-y-4">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    {isCreating
                                        ? 'Tambah kurir baru'
                                        : `Ubah kurir: ${selectedCourier?.official_name ?? ''}`}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="official_name">Nama resmi</Label>
                                    <Input
                                        id="official_name"
                                        value={form.data.official_name}
                                        onChange={(e) => form.setData('official_name', e.target.value)}
                                        placeholder="Contoh: J&T"
                                    />
                                    {form.errors.official_name && (
                                        <p className="text-xs text-red-600">{form.errors.official_name}</p>
                                    )}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="alias_input">Alias nama (dipisah Enter)</Label>
                                    <div className="flex flex-wrap gap-1.5 rounded-md border p-2">
                                        {form.data.aliases.map((alias, idx) => (
                                            <Badge
                                                key={`${alias}-${idx}`}
                                                variant="secondary"
                                                className="gap-1 rounded-full pr-1.5 text-xs font-normal"
                                            >
                                                {alias}
                                                <button
                                                    type="button"
                                                    onClick={() => removeAlias(idx)}
                                                    className="rounded-full p-0.5 hover:bg-muted-foreground/20"
                                                    aria-label={`Hapus alias ${alias}`}
                                                >
                                                    <X className="h-3 w-3" />
                                                </button>
                                            </Badge>
                                        ))}
                                        <Input
                                            id="alias_input"
                                            value={aliasInput}
                                            onChange={(e) => setAliasInput(e.target.value)}
                                            onKeyDown={handleAliasKeyDown}
                                            onBlur={addAlias}
                                            placeholder="Ketik alias lalu Enter..."
                                            className="h-7 min-w-[140px] flex-1 border-0 p-0 shadow-none focus-visible:ring-0"
                                        />
                                    </div>

                                    {form.errors.aliases && (
                                        <ErrorState pattern="validation" message={form.errors.aliases} />
                                    )}
                                </div>

                                <div className="space-y-2">
                                    <Label>Jadwal jemputan</Label>
                                    <div className="flex items-center gap-4">
                                        {['12:00', '16:00'].map((session) => (
                                            <label key={session} className="flex items-center gap-2 text-sm">
                                                <Checkbox
                                                    checked={form.data.pickup_sessions.includes(session)}
                                                    onCheckedChange={() => toggleSession(session)}
                                                />
                                                <span>{session.replace(':', '.')}</span>
                                            </label>
                                        ))}
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ready_before_minutes">
                                        Batas paket siap sebelum sesi (menit)
                                    </Label>
                                    <Input
                                        id="ready_before_minutes"
                                        type="number"
                                        min={0}
                                        value={form.data.ready_before_minutes}
                                        onChange={(e) =>
                                            form.setData('ready_before_minutes', Number(e.target.value))
                                        }
                                    />
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            onClick={handleSubmit}
                                            disabled={form.processing}
                                        >
                                            Simpan
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                selectedCourier ? selectForEdit(selectedCourier) : startCreate()
                                            }
                                        >
                                            Batal
                                        </Button>
                                    </div>

                                    {!isCreating && selectedCourier && (
                                        <Button
                                            type="button"
                                            variant="link"
                                            size="sm"
                                            className="px-0 text-xs text-muted-foreground"
                                            onClick={() =>
                                                router.post(
                                                    `/pengaturan/kurir/${selectedCourier.id}/toggle`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            {selectedCourier.is_active
                                                ? 'Nonaktifkan kurir'
                                                : 'Aktifkan kurir'}
                                        </Button>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        <Alert className="border-amber-200 bg-amber-50 text-amber-900">
                            <AlertDescription className="text-xs leading-relaxed">
                                <strong className="block pb-1 text-sm">Aturan</strong>
                                Impor CSV dengan kurir yang tidak ada di nama atau alias gagal dengan alasan
                                &ldquo;kurir tidak dikenali&rdquo;. Perubahan alias tercatat di audit log dan tidak
                                mengubah order lama.
                            </AlertDescription>
                        </Alert>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
