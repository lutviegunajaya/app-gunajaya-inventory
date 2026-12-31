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
import { CheckCircle2, KeyRound, Plus, Store as StoreIcon, UserPlus } from 'lucide-react';
import { useState } from 'react';

interface StoreRef {
    id: number;
    name: string;
    platform: string;
    role_context?: string;
}

interface UserRow {
    id: number;
    name: string;
    username: string;
    role: 'admin' | 'cs' | 'gudang' | 'operator_iklan';
    role_label: string;
    is_active: boolean;
    must_change_password: boolean;
    locked_until: string | null;
    stores: StoreRef[];
}

interface StoreRow {
    id: number;
    name: string;
    platform: 'shopee' | 'tiktok' | 'tiktok_shop' | 'other';
    is_active: boolean;
    sync_mode: 'manual_only' | 'api_active' | 'hybrid_fallback';
    allow_api_arrange_shipment: boolean;
    allow_api_bulk_arrange_shipment: boolean;
    credentials_configured: boolean;
    oauth_connected: boolean;
    can_enable_api_arrange_shipment: boolean;
    auth_expire_at: string | null;
    auth_expire_days_left: number | null;
    is_auth_expiring_soon: boolean;
    has_access_token: boolean;
    access_token_expires_at: string | null;
    last_webhook_at: string | null;
    last_webhook_status: string | null;
    cs: { id: number; name: string } | null;
    operator: { id: number; name: string } | null;
}

interface FailedLogRow {
    id: number;
    store_name: string;
    provider: string;
    event_code: string;
    error_code: string;
    error_message: string;
    created_at: string | null;
}

interface ObservabilityData {
    failed_logs: FailedLogRow[];
    order_summary: {
        unpaid_count: number;
        cancelled_count: number;
        rts_followup_overdue_count: number;
    };
}

interface RoleOption {
    value: string;
    label: string;
}

interface UsersStoresProps {
    users: UserRow[];
    stores: StoreRow[];
    roles: RoleOption[];
    observability?: ObservabilityData;
}

type TabKey = 'users' | 'stores' | 'assignments';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Pengguna dan Toko', href: '/pengaturan/pengguna' },
];

function roleBadgeClass(role: string): string {
    switch (role) {
        case 'admin':
            return 'bg-slate-800 text-white';
        case 'cs':
            return 'bg-blue-100 text-blue-800';
        case 'operator_iklan':
            return 'bg-indigo-100 text-indigo-800';
        case 'gudang':
            return 'bg-amber-100 text-amber-800';
        default:
            return 'bg-muted text-foreground';
    }
}

function platformLabel(platform: string): string {
    switch (platform) {
        case 'shopee':
            return 'Shopee';
        case 'tiktok':
        case 'tiktok_shop':
            return 'TikTok Shop';
        default:
            return 'Lainnya';
    }
}

function formatUserStoresSummary(user: UserRow): string {
    if (user.role === 'admin') {
        return 'Semua (admin)';
    }
    if (user.role === 'gudang') {
        return 'Semua (gudang)';
    }
    if (user.stores.length === 0) {
        return 'Belum ada toko';
    }
    const names = user.stores.slice(0, 3).map((s) => s.name);
    const rest = user.stores.length - 3;
    const suffix = rest > 0 ? `, +${rest} toko lain` : '';
    return `${user.stores.length} toko: ${names.join(', ')}${suffix}`;
}

export default function UsersStoresIndex({ users, stores, roles, observability }: UsersStoresProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const [activeTab, setActiveTab] = useState<TabKey>('users');

    // User modal state
    const [userModalOpen, setUserModalOpen] = useState(false);
    const [editingUser, setEditingUser] = useState<UserRow | null>(null);
    const userForm = useForm<{
        name: string;
        username: string;
        role: string;
        temporary_password: string;
        store_ids: number[];
    }>({
        name: '',
        username: '',
        role: 'cs',
        temporary_password: '',
        store_ids: [],
    });

    // Reset password modal state
    const [resetModalOpen, setResetModalOpen] = useState(false);
    const [resetTarget, setResetTarget] = useState<UserRow | null>(null);
    const resetForm = useForm({ temporary_password: '' });

    // Store modal state
    const [storeModalOpen, setStoreModalOpen] = useState(false);
    const [editingStore, setEditingStore] = useState<StoreRow | null>(null);
    const storeForm = useForm<{
        name: string;
        platform: string;
        cs_id: string;
        operator_id: string;
    }>({
        name: '',
        platform: 'shopee',
        cs_id: '',
        operator_id: '',
    });

    // Reassignment state
    const [reassigningStoreId, setReassigningStoreId] = useState<number | null>(null);
    const [reassignCsId, setReassignCsId] = useState<string>('');
    const [reassignOpId, setReassignOpId] = useState<string>('');

    const csUsers = users.filter((u) => u.role === 'cs' && u.is_active);
    const operatorUsers = users.filter((u) => u.role === 'operator_iklan' && u.is_active);

    const openCreateUser = () => {
        setEditingUser(null);
        userForm.reset();
        userForm.clearErrors();
        userForm.setData({
            name: '',
            username: '',
            role: 'cs',
            temporary_password: '',
            store_ids: [],
        });
        setUserModalOpen(true);
    };

    const openEditUser = (user: UserRow) => {
        setEditingUser(user);
        userForm.clearErrors();
        userForm.setData({
            name: user.name,
            username: user.username,
            role: user.role,
            temporary_password: '',
            store_ids: user.stores.map((s) => s.id),
        });
        setUserModalOpen(true);
    };

    const submitUser = () => {
        if (editingUser) {
            userForm.put(`/pengaturan/pengguna/${editingUser.id}`, {
                preserveScroll: true,
                onSuccess: () => setUserModalOpen(false),
            });
        } else {
            userForm.post('/pengaturan/pengguna', {
                preserveScroll: true,
                onSuccess: () => setUserModalOpen(false),
            });
        }
    };

    const openResetPassword = (user: UserRow) => {
        setResetTarget(user);
        resetForm.reset();
        resetForm.clearErrors();
        setResetModalOpen(true);
    };

    const submitResetPassword = () => {
        if (!resetTarget) return;
        resetForm.post(`/pengaturan/pengguna/${resetTarget.id}/reset-password`, {
            preserveScroll: true,
            onSuccess: () => setResetModalOpen(false),
        });
    };

    const openCreateStore = () => {
        setEditingStore(null);
        storeForm.reset();
        storeForm.clearErrors();
        storeForm.setData({
            name: '',
            platform: 'shopee',
            cs_id: '',
            operator_id: '',
        });
        setStoreModalOpen(true);
    };

    const openEditStore = (store: StoreRow) => {
        setEditingStore(store);
        storeForm.clearErrors();
        storeForm.setData({
            name: store.name,
            platform: store.platform,
            cs_id: store.cs ? String(store.cs.id) : '',
            operator_id: store.operator ? String(store.operator.id) : '',
        });
        setStoreModalOpen(true);
    };

    const submitStore = () => {
        const payload = {
            name: storeForm.data.name,
            platform: storeForm.data.platform,
            cs_id: storeForm.data.cs_id ? Number(storeForm.data.cs_id) : null,
            operator_id: storeForm.data.operator_id ? Number(storeForm.data.operator_id) : null,
        };

        if (editingStore) {
            router.put(`/pengaturan/toko/${editingStore.id}`, payload, {
                preserveScroll: true,
                onSuccess: () => setStoreModalOpen(false),
                onError: (errors) => storeForm.setError(errors as Record<string, string>),
            });
        } else {
            router.post('/pengaturan/toko', payload, {
                preserveScroll: true,
                onSuccess: () => setStoreModalOpen(false),
                onError: (errors) => storeForm.setError(errors as Record<string, string>),
            });
        }
    };

    const startReassign = (store: StoreRow) => {
        setReassigningStoreId(store.id);
        setReassignCsId(store.cs ? String(store.cs.id) : '');
        setReassignOpId(store.operator ? String(store.operator.id) : '');
    };

    const saveReassign = (storeId: number) => {
        router.post(
            `/pengaturan/toko/${storeId}/penugasan`,
            {
                cs_id: reassignCsId ? Number(reassignCsId) : null,
                operator_id: reassignOpId ? Number(reassignOpId) : null,
            },
            {
                preserveScroll: true,
                onSuccess: () => setReassigningStoreId(null),
            },
        );
    };

    const toggleUserStore = (storeId: number) => {
        const current = userForm.data.store_ids;
        if (current.includes(storeId)) {
            userForm.setData(
                'store_ids',
                current.filter((id) => id !== storeId),
            );
        } else {
            userForm.setData('store_ids', [...current, storeId]);
        }
    };

    const needsStoreAssignment =
        userForm.data.role === 'cs' || userForm.data.role === 'operator_iklan';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengguna dan Toko" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Pengguna dan Toko</h1>
                        <p className="text-sm text-muted-foreground">
                            Satu toko hanya satu CS dan satu operator iklan. Data tidak dihapus, hanya dinonaktifkan.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" onClick={openCreateStore}>
                            <Plus className="mr-1.5 h-4 w-4" />
                            Tambah toko
                        </Button>
                        <Button type="button" onClick={openCreateUser}>
                            <UserPlus className="mr-1.5 h-4 w-4" />
                            Tambah pengguna
                        </Button>
                    </div>
                </div>

                {props.flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertDescription>{props.flash.success}</AlertDescription>
                    </Alert>
                )}
                {props.flash?.error && (
                    <ErrorState pattern="validation" title="Gagal" message={props.flash.error} />
                )}

                {/* Tabs */}
                <div className="flex flex-wrap gap-1 border-b border-border">
                    <button
                        type="button"
                        onClick={() => setActiveTab('users')}
                        className={cn(
                            'border-b-2 px-4 py-2 text-sm font-medium',
                            activeTab === 'users'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        Pengguna <Badge variant="secondary" className="ml-1.5">{users.length}</Badge>
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('stores')}
                        className={cn(
                            'border-b-2 px-4 py-2 text-sm font-medium',
                            activeTab === 'stores'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        Toko <Badge variant="secondary" className="ml-1.5">{stores.length}</Badge>
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('assignments')}
                        className={cn(
                            'border-b-2 px-4 py-2 text-sm font-medium',
                            activeTab === 'assignments'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        Penugasan toko
                    </button>
                </div>

                {/* Tab 1: Pengguna */}
                {activeTab === 'users' && (
                    <>
                        <Card>
                            <CardContent className="p-0">
                                {users.length === 0 ? (
                                    <div className="p-6">
                                        <EmptyState
                                            variant="default"
                                            title="Belum ada pengguna"
                                            description="Tambahkan pengguna untuk CS, Tim Gudang, atau Operator Iklan."
                                            actionLabel="Tambah pengguna"
                                            onAction={openCreateUser}
                                        />
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                <tr>
                                                    <th className="px-4 py-3">Nama</th>
                                                    <th className="px-4 py-3">Username</th>
                                                    <th className="px-4 py-3">Peran</th>
                                                    <th className="px-4 py-3">Toko yang dikelola</th>
                                                    <th className="px-4 py-3">Status</th>
                                                    <th className="px-4 py-3 text-right">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {users.map((user) => (
                                                    <tr
                                                        key={user.id}
                                                        className={!user.is_active ? 'bg-red-50/70' : ''}
                                                    >
                                                        <td className="px-4 py-3 font-medium">{user.name}</td>
                                                        <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                            {user.username}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <Badge className={cn('font-normal', roleBadgeClass(user.role))}>
                                                                {user.role_label}
                                                            </Badge>
                                                        </td>
                                                        <td className="px-4 py-3 text-muted-foreground">
                                                            {formatUserStoresSummary(user)}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {user.is_active ? (
                                                                <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                    Aktif
                                                                </Badge>
                                                            ) : (
                                                                <Badge className="bg-red-100 text-red-800 hover:bg-red-100">
                                                                    Nonaktif
                                                                </Badge>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-right">
                                                            <div className="flex justify-end gap-1.5">
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() => openEditUser(user)}
                                                                >
                                                                    Ubah
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() => openResetPassword(user)}
                                                                >
                                                                    Reset password
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant={user.is_active ? 'ghost' : 'outline'}
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        router.post(`/pengaturan/pengguna/${user.id}/toggle`, {}, { preserveScroll: true })
                                                                    }
                                                                >
                                                                    {user.is_active ? 'Nonaktifkan' : 'Aktifkan'}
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

                        {/* Aturan Penugasan Card (matching Wireframe 18) */}
                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm font-semibold">Aturan penugasan</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="list-inside list-decimal space-y-1 text-xs text-muted-foreground">
                                    <li>Satu toko hanya satu CS pengelola.</li>
                                    <li>Satu CS boleh mengelola banyak toko.</li>
                                    <li>Satu toko hanya satu operator iklan; satu operator boleh banyak toko.</li>
                                    <li>Tidak ada toko yang dipegang dua operator sekaligus. Sistem menolak penugasan ganda.</li>
                                    <li>Memindahkan toko tercatat di audit log; data lama tetap atas nama petugas saat itu.</li>
                                    <li>Performa CS dan operator ada di Dashboard Admin.</li>
                                </ol>
                            </CardContent>
                        </Card>
                    </>
                )}

                {/* Tab 2: Toko */}
                {activeTab === 'stores' && (
                    <div className="space-y-4">
                        <Card>
                            <CardContent className="p-0">
                                {stores.length === 0 ? (
                                    <div className="p-6">
                                        <EmptyState
                                            variant="default"
                                            title="Belum ada toko"
                                            description="Tambahkan toko Shopee atau TikTok Shop terlebih dahulu."
                                            actionLabel="Tambah toko"
                                            onAction={openCreateStore}
                                        />
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-left text-sm">
                                            <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                                <tr>
                                                    <th className="px-4 py-3">Nama Toko</th>
                                                    <th className="px-4 py-3">Platform</th>
                                                    <th className="px-4 py-3">Mode Sync</th>
                                                    <th className="px-4 py-3">Token &amp; Webhook</th>
                                                    <th className="px-4 py-3">CS Pengelola</th>
                                                    <th className="px-4 py-3">Operator Iklan</th>
                                                    <th className="px-4 py-3">Status</th>
                                                    <th className="px-4 py-3 text-right">Aksi</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {stores.map((store) => (
                                                    <tr
                                                        key={store.id}
                                                        className={!store.is_active ? 'bg-red-50/70' : ''}
                                                    >
                                                        <td className="px-4 py-3 font-medium">{store.name}</td>
                                                        <td className="px-4 py-3">
                                                            <Badge variant="outline">{platformLabel(store.platform)}</Badge>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <select
                                                                aria-label={`Mode sync ${store.name}`}
                                                                value={store.sync_mode}
                                                                onChange={(e) =>
                                                                    router.post(
                                                                        `/pengaturan/toko/${store.id}/sync-mode`,
                                                                        { sync_mode: e.target.value },
                                                                        { preserveScroll: true }
                                                                    )
                                                                }
                                                                className="rounded-md border border-input bg-background px-2 py-1 text-xs"
                                                            >
                                                                <option value="manual_only">manual_only</option>
                                                                <option value="api_active">api_active</option>
                                                                <option value="hybrid_fallback">hybrid_fallback</option>
                                                            </select>
                                                            {(store.platform === 'shopee' || store.platform === 'tiktok_shop' || (store.platform as string) === 'tiktok') &&
                                                                store.sync_mode !== 'manual_only' && (
                                                                    <div className="mt-2 flex flex-col gap-1">
                                                                        <label
                                                                            title={!store.can_enable_api_arrange_shipment ? 'Lengkapi kredensial .env & selesaikan OAuth toko terlebih dahulu' : undefined}
                                                                            className={`inline-flex items-center gap-1.5 text-[11px] font-medium ${store.can_enable_api_arrange_shipment || store.allow_api_arrange_shipment ? 'cursor-pointer text-slate-700' : 'cursor-not-allowed text-slate-400'}`}
                                                                        >
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={store.allow_api_arrange_shipment}
                                                                                disabled={!store.can_enable_api_arrange_shipment && !store.allow_api_arrange_shipment}
                                                                                onChange={(e) =>
                                                                                    router.post(
                                                                                        `/pengaturan/toko/${store.id}/arrange-shipment`,
                                                                                        { allow_api_arrange_shipment: e.target.checked },
                                                                                        { preserveScroll: true }
                                                                                    )
                                                                                }
                                                                                className="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50"
                                                                            />
                                                                            <span>Aktifkan Atur Pengiriman (API)</span>
                                                                        </label>
                                                                        <label
                                                                            title={(!store.allow_api_arrange_shipment || !store.can_enable_api_arrange_shipment) ? 'Lengkapi kredensial .env, selesaikan OAuth toko, dan aktifkan Atur Pengiriman (API) terlebih dahulu' : undefined}
                                                                            className={`inline-flex items-center gap-1.5 text-[11px] font-medium ${store.allow_api_arrange_shipment && store.can_enable_api_arrange_shipment ? 'cursor-pointer text-slate-700' : 'cursor-not-allowed text-slate-400'}`}
                                                                        >
                                                                            <input
                                                                                type="checkbox"
                                                                                checked={store.allow_api_bulk_arrange_shipment}
                                                                                disabled={!store.allow_api_arrange_shipment || !store.can_enable_api_arrange_shipment}
                                                                                onChange={(e) =>
                                                                                    router.post(
                                                                                        `/pengaturan/toko/${store.id}/bulk-arrange-shipment`,
                                                                                        { allow_api_bulk_arrange_shipment: e.target.checked },
                                                                                        { preserveScroll: true }
                                                                                    )
                                                                                }
                                                                                className="h-3.5 w-3.5 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 disabled:opacity-50"
                                                                            />
                                                                            <span>Aktifkan Bulk Atur Pengiriman (API)</span>
                                                                        </label>
                                                                        {!store.can_enable_api_arrange_shipment ? (
                                                                            <span className="text-[10px] text-amber-700">
                                                                                Lengkapi kredensial .env &amp; selesaikan OAuth toko terlebih dahulu.
                                                                            </span>
                                                                        ) : (store.is_auth_expiring_soon && (
                                                                            <span className="text-[10px] text-amber-700">
                                                                                Peringatan: izin API segera kedaluwarsa.
                                                                            </span>
                                                                        ))}
                                                                    </div>
                                                                )}
                                                        </td>
                                                        <td className="px-4 py-3 text-xs">
                                                            <div className="flex flex-col gap-1">
                                                                <div className="flex items-center gap-1.5">
                                                                    <Badge
                                                                        className={
                                                                            store.has_access_token
                                                                                ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-100'
                                                                                : 'bg-slate-100 text-slate-700 hover:bg-slate-100'
                                                                        }
                                                                    >
                                                                        {store.has_access_token ? 'Token Aktif' : 'Belum Terhubung'}
                                                                    </Badge>
                                                                    {store.last_webhook_status && (
                                                                        <Badge
                                                                            className={
                                                                                store.last_webhook_status === 'failed'
                                                                                    ? 'bg-red-100 text-red-800 hover:bg-red-100'
                                                                                    : 'bg-blue-100 text-blue-800 hover:bg-blue-100'
                                                                            }
                                                                        >
                                                                            WH: {store.last_webhook_status}
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                {store.is_auth_expiring_soon && (
                                                                    <Badge className="w-fit bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                                        {store.auth_expire_days_left !== null && store.auth_expire_days_left <= 0
                                                                            ? 'Otorisasi Kedaluwarsa'
                                                                            : `H-${store.auth_expire_days_left} Kedaluwarsa`}
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {store.cs ? store.cs.name : <span className="text-muted-foreground">-</span>}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {store.operator ? store.operator.name : <span className="text-muted-foreground">-</span>}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {store.is_active ? (
                                                                <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                    Aktif
                                                                </Badge>
                                                            ) : (
                                                                <Badge className="bg-red-100 text-red-800 hover:bg-red-100">
                                                                    Nonaktif
                                                                </Badge>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-right">
                                                            <div className="flex flex-wrap justify-end gap-1.5">
                                                                {(store.sync_mode === 'hybrid_fallback' || store.sync_mode === 'api_active') && (
                                                                    <>
                                                                        {(store.platform === 'shopee' || store.platform === 'tiktok' || store.platform === 'tiktok_shop') && (
                                                                            <Button
                                                                                type="button"
                                                                                variant="outline"
                                                                                size="sm"
                                                                                asChild
                                                                            >
                                                                                <a href={`/pengaturan/toko/${store.id}/oauth/authorize`}>
                                                                                    Otorisasi OAuth
                                                                                </a>
                                                                            </Button>
                                                                        )}
                                                                        <Button
                                                                            type="button"
                                                                            variant="outline"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                router.post(`/pengaturan/toko/${store.id}/reauthorize`, {}, { preserveScroll: true })
                                                                            }
                                                                        >
                                                                            Re-Authorize (Lokal)
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            variant="outline"
                                                                            size="sm"
                                                                            onClick={() =>
                                                                                router.post(`/pengaturan/toko/${store.id}/manual-sync`, {}, { preserveScroll: true })
                                                                            }
                                                                        >
                                                                            Sync Manual
                                                                        </Button>
                                                                    </>
                                                                )}
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() => openEditStore(store)}
                                                                >
                                                                    Ubah
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        router.post(`/pengaturan/toko/${store.id}/toggle`, {}, { preserveScroll: true })
                                                                    }
                                                                >
                                                                    {store.is_active ? 'Nonaktifkan' : 'Aktifkan'}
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

                        {observability && (
                            <div className="space-y-4">
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <Card>
                                        <CardContent className="p-4">
                                            <div className="text-xs text-muted-foreground">Arsip UNPAID</div>
                                            <div className="mt-1 text-2xl font-semibold">{observability.order_summary.unpaid_count}</div>
                                        </CardContent>
                                    </Card>
                                    <Card>
                                        <CardContent className="p-4">
                                            <div className="text-xs text-muted-foreground">Arsip CANCELLED</div>
                                            <div className="mt-1 text-2xl font-semibold">{observability.order_summary.cancelled_count}</div>
                                        </CardContent>
                                    </Card>
                                    <Card>
                                        <CardContent className="p-4">
                                            <div className="text-xs text-muted-foreground">RTS Follow-up Overdue (&gt;24j)</div>
                                            <div className="mt-1 text-2xl font-semibold text-amber-700">
                                                {observability.order_summary.rts_followup_overdue_count}
                                            </div>
                                        </CardContent>
                                    </Card>
                                </div>

                                <Card>
                                    <CardContent className="p-4">
                                        <h3 className="mb-3 text-sm font-semibold">Log Gagal Webhook / Token</h3>
                                        {observability.failed_logs.length === 0 ? (
                                            <p className="text-xs text-muted-foreground">Tidak ada log gagal webhook/token terbaru.</p>
                                        ) : (
                                            <div className="overflow-x-auto">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="border-b bg-muted/40 text-muted-foreground">
                                                        <tr>
                                                            <th className="px-3 py-2">Kode Error</th>
                                                            <th className="px-3 py-2">Toko</th>
                                                            <th className="px-3 py-2">Event</th>
                                                            <th className="px-3 py-2">Pesan</th>
                                                            <th className="px-3 py-2 text-right">Salin</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y">
                                                        {observability.failed_logs.map((log) => (
                                                            <tr key={log.id}>
                                                                <td className="px-3 py-2 font-mono font-medium">{log.error_code}</td>
                                                                <td className="px-3 py-2">{log.store_name}</td>
                                                                <td className="px-3 py-2">{log.event_code}</td>
                                                                <td className="px-3 py-2 text-red-700">{log.error_message}</td>
                                                                <td className="px-3 py-2 text-right">
                                                                    <Button
                                                                        type="button"
                                                                        variant="outline"
                                                                        size="sm"
                                                                        onClick={() => navigator.clipboard?.writeText(log.error_code)}
                                                                    >
                                                                        Salin Kode
                                                                    </Button>
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 3: Penugasan toko */}
                {activeTab === 'assignments' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Pemindahan Penugasan Toko (Tercatat di Audit Log)</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            {stores.length === 0 ? (
                                <div className="p-6">
                                    <EmptyState
                                        variant="settings"
                                        title="Belum ada toko untuk ditugaskan"
                                        description="Tambahkan toko terlebih dahulu."
                                    />
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b bg-muted/40 text-xs text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-3">Toko</th>
                                                <th className="px-4 py-3">CS Pengelola</th>
                                                <th className="px-4 py-3">Operator Iklan</th>
                                                <th className="px-4 py-3 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {stores.map((store) => {
                                                const isEditing = reassigningStoreId === store.id;
                                                return (
                                                    <tr key={store.id}>
                                                        <td className="px-4 py-3 font-medium">
                                                            {store.name}{' '}
                                                            <span className="text-xs text-muted-foreground">
                                                                ({platformLabel(store.platform)})
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {isEditing ? (
                                                                <Select value={reassignCsId || 'none'} onValueChange={(v) => setReassignCsId(v === 'none' ? '' : v)}>
                                                                    <SelectTrigger className="h-8 w-44">
                                                                        <SelectValue placeholder="Pilih CS" />
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        <SelectItem value="none">Tidak ada</SelectItem>
                                                                        {csUsers.map((u) => (
                                                                            <SelectItem key={u.id} value={String(u.id)}>
                                                                                {u.name}
                                                                            </SelectItem>
                                                                        ))}
                                                                    </SelectContent>
                                                                </Select>
                                                            ) : (
                                                                store.cs?.name ?? '-'
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            {isEditing ? (
                                                                <Select value={reassignOpId || 'none'} onValueChange={(v) => setReassignOpId(v === 'none' ? '' : v)}>
                                                                    <SelectTrigger className="h-8 w-44">
                                                                        <SelectValue placeholder="Pilih Operator" />
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        <SelectItem value="none">Tidak ada</SelectItem>
                                                                        {operatorUsers.map((u) => (
                                                                            <SelectItem key={u.id} value={String(u.id)}>
                                                                                {u.name}
                                                                            </SelectItem>
                                                                        ))}
                                                                    </SelectContent>
                                                                </Select>
                                                            ) : (
                                                                store.operator?.name ?? '-'
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-right">
                                                            {isEditing ? (
                                                                <div className="flex justify-end gap-1.5">
                                                                    <Button size="sm" onClick={() => saveReassign(store.id)}>
                                                                        Simpan
                                                                    </Button>
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() => setReassigningStoreId(null)}
                                                                    >
                                                                        Batal
                                                                    </Button>
                                                                </div>
                                                            ) : (
                                                                <Button
                                                                    size="sm"
                                                                    variant="outline"
                                                                    onClick={() => startReassign(store)}
                                                                >
                                                                    Pindahkan
                                                                </Button>
                                                            )}
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Modal: Tambah / Ubah Pengguna */}
            <AppModal
                open={userModalOpen}
                onOpenChange={setUserModalOpen}
                title={editingUser ? `Ubah Pengguna: ${editingUser.name}` : 'Tambah Pengguna Baru'}
                subtitle="Satu toko hanya dapat dikelola satu CS dan satu Operator Iklan."
                footer={
                    <Button type="button" onClick={submitUser} disabled={userForm.processing}>
                        Simpan pengguna
                    </Button>
                }
            >
                <div className="space-y-4">
                    {userForm.errors.store_ids && (
                        <ErrorState pattern="validation" message={userForm.errors.store_ids} />
                    )}

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="user_name">Nama</Label>
                            <Input
                                id="user_name"
                                value={userForm.data.name}
                                onChange={(e) => userForm.setData('name', e.target.value)}
                                placeholder="Contoh: Agung"
                            />
                            {userForm.errors.name && (
                                <p className="text-xs text-red-600">{userForm.errors.name}</p>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="user_username">Username</Label>
                            <Input
                                id="user_username"
                                value={userForm.data.username}
                                onChange={(e) => userForm.setData('username', e.target.value)}
                                placeholder="agung"
                            />
                            {userForm.errors.username && (
                                <p className="text-xs text-red-600">{userForm.errors.username}</p>
                            )}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label>Peran</Label>
                            <Select
                                value={userForm.data.role}
                                onValueChange={(val) => userForm.setData('role', val)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((r) => (
                                        <SelectItem key={r.value} value={r.value}>
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {!editingUser && (
                            <div className="space-y-1.5">
                                <Label htmlFor="temp_pass">Password sementara</Label>
                                <Input
                                    id="temp_pass"
                                    type="password"
                                    value={userForm.data.temporary_password}
                                    onChange={(e) => userForm.setData('temporary_password', e.target.value)}
                                    placeholder="Min. 8 karakter, huruf + angka"
                                />
                                {userForm.errors.temporary_password && (
                                    <p className="text-xs text-red-600">{userForm.errors.temporary_password}</p>
                                )}
                            </div>
                        )}
                    </div>

                    {needsStoreAssignment && (
                        <div className="space-y-2">
                            <Label>
                                Pilih toko yang dikelola (satu toko hanya satu{' '}
                                {userForm.data.role === 'cs' ? 'CS' : 'operator iklan'}):
                            </Label>
                            <div className="max-h-52 space-y-1.5 overflow-y-auto rounded-md border p-2.5">
                                {stores.map((store) => {
                                    const holder =
                                        userForm.data.role === 'cs' ? store.cs : store.operator;
                                    const lockedByOther =
                                        holder !== null && holder.id !== editingUser?.id;

                                    return (
                                        <label
                                            key={store.id}
                                            className={cn(
                                                'flex items-center justify-between rounded px-2 py-1.5 text-sm',
                                                lockedByOther
                                                    ? 'cursor-not-allowed bg-muted/40 text-muted-foreground'
                                                    : 'cursor-pointer hover:bg-muted/50',
                                            )}
                                        >
                                            <div className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={userForm.data.store_ids.includes(store.id)}
                                                    disabled={lockedByOther}
                                                    onCheckedChange={() => toggleUserStore(store.id)}
                                                />
                                                <span>{store.name}</span>
                                                {lockedByOther && holder && (
                                                    <span className="text-xs text-red-600">
                                                        (terkunci: dikelola {holder.name})
                                                    </span>
                                                )}
                                            </div>
                                            <Badge variant="outline" className="text-[11px]">
                                                {platformLabel(store.platform)}
                                            </Badge>
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </div>
            </AppModal>

            {/* Modal: Reset Password */}
            <AppModal
                open={resetModalOpen}
                onOpenChange={setResetModalOpen}
                title={`Reset Password: ${resetTarget?.name ?? ''}`}
                subtitle="Pengguna wajib mengganti password sementara ini saat login pertama kali."
                maxWidthClassName="sm:max-w-md"
                footer={
                    <Button type="button" onClick={submitResetPassword} disabled={resetForm.processing}>
                        <KeyRound className="mr-1.5 h-4 w-4" />
                        Reset password
                    </Button>
                }
            >
                <div className="space-y-2">
                    <Label htmlFor="reset_temp_pass">Password sementara baru</Label>
                    <Input
                        id="reset_temp_pass"
                        type="password"
                        value={resetForm.data.temporary_password}
                        onChange={(e) => resetForm.setData('temporary_password', e.target.value)}
                        placeholder="Minimal 8 karakter, huruf dan angka"
                    />
                    {resetForm.errors.temporary_password && (
                        <p className="text-xs text-red-600">{resetForm.errors.temporary_password}</p>
                    )}
                </div>
            </AppModal>

            {/* Modal: Tambah / Ubah Toko */}
            <AppModal
                open={storeModalOpen}
                onOpenChange={setStoreModalOpen}
                title={editingStore ? `Ubah Toko: ${editingStore.name}` : 'Tambah Toko Baru'}
                subtitle="CS dan operator iklan maksimal masing-masing satu orang per toko."
                maxWidthClassName="sm:max-w-lg"
                footer={
                    <Button type="button" onClick={submitStore}>
                        <StoreIcon className="mr-1.5 h-4 w-4" />
                        Simpan toko
                    </Button>
                }
            >
                <div className="space-y-4">
                    {(storeForm.errors as Record<string, string>).store_assignment && (
                        <ErrorState
                            pattern="validation"
                            message={(storeForm.errors as Record<string, string>).store_assignment}
                        />
                    )}
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="store_name">Nama toko</Label>
                            <Input
                                id="store_name"
                                value={storeForm.data.name}
                                onChange={(e) => storeForm.setData('name', e.target.value)}
                                placeholder="Contoh: Arshad Motor"
                            />
                            {storeForm.errors.name && (
                                <p className="text-xs text-red-600">{storeForm.errors.name}</p>
                            )}
                        </div>
                        <div className="space-y-1.5">
                            <Label>Platform</Label>
                            <Select
                                value={storeForm.data.platform}
                                onValueChange={(val) => storeForm.setData('platform', val)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="shopee">Shopee</SelectItem>
                                    <SelectItem value="tiktok_shop">TikTok Shop</SelectItem>
                                    <SelectItem value="other">Lainnya</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label>CS Pengelola</Label>
                            <Select
                                value={storeForm.data.cs_id || 'none'}
                                onValueChange={(val) => storeForm.setData('cs_id', val === 'none' ? '' : val)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih CS" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Belum ditentukan</SelectItem>
                                    {csUsers.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Operator Iklan</Label>
                            <Select
                                value={storeForm.data.operator_id || 'none'}
                                onValueChange={(val) =>
                                    storeForm.setData('operator_id', val === 'none' ? '' : val)
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Operator" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Belum ditentukan</SelectItem>
                                    {operatorUsers.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>
            </AppModal>
        </AppLayout>
    );
}
