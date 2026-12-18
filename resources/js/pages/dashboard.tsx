import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { getNavigationForRole } from '@/config/navigation';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
];

export default function Dashboard() {
    const { auth } = usePage<SharedData>().props;
    const user = auth?.user;
    const navGroups = user ? getNavigationForRole(user.role) : [];
    const assignedStores = user?.assigned_stores ?? [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Selamat datang, {user?.name}
                        </h1>
                        {user?.role_label && (
                            <Badge variant="secondary">{user.role_label}</Badge>
                        )}
                    </div>
                    <p className="text-muted-foreground text-sm">
                        Sistem Inventory &amp; Keuangan Gunajaya — akses menu disesuaikan dengan peran Anda.
                    </p>
                </div>

                {(user?.role === 'cs' || user?.role === 'operator_iklan') && (
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Store className="h-4 w-4" />
                                Toko yang Ditugaskan
                            </CardTitle>
                            <CardDescription>
                                Data order, penjualan, dan iklan Anda dibatasi otomatis hanya untuk toko berikut.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {assignedStores.length > 0 ? (
                                <div className="flex flex-wrap gap-2">
                                    {assignedStores.map((store) => (
                                        <Badge key={store.id} variant="outline" className="px-3 py-1 text-sm">
                                            {store.name}
                                            <span className="text-muted-foreground ml-1.5 text-xs uppercase">
                                                ({store.platform.replace('_', ' ')})
                                            </span>
                                        </Badge>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-amber-600 dark:text-amber-400">
                                    Belum ada toko yang ditugaskan. Hubungi Admin untuk penugasan toko.
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {navGroups.flatMap((group) =>
                        group.items
                            .filter((item) => item.url !== '/dashboard')
                            .map((item) => (
                                <Link
                                    key={item.url}
                                    href={item.url}
                                    className="hover:border-primary/50 hover:bg-accent/40 flex items-center gap-3 rounded-xl border p-4 transition-colors"
                                >
                                    {item.icon && (
                                        <div className="bg-muted flex h-10 w-10 shrink-0 items-center justify-center rounded-lg">
                                            <item.icon className="h-5 w-5" />
                                        </div>
                                    )}
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">{item.title}</p>
                                        <p className="text-muted-foreground truncate text-xs">{group.title}</p>
                                    </div>
                                </Link>
                            )),
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
