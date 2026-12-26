import { Breadcrumbs } from '@/components/breadcrumbs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Moon, Store, Sun } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth } = usePage<SharedData>().props;
    const user = auth?.user;
    const assignedStores = user?.assigned_stores ?? [];
    const { appearance, updateAppearance } = useAppearance();

    const toggleTheme = () => {
        updateAppearance(appearance === 'dark' ? 'light' : 'dark');
    };

    return (
        <header className="border-border/60 flex h-16 shrink-0 items-center justify-between gap-2 border-b px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-6">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1 shrink-0" />
                {breadcrumbs.length > 0 && <Breadcrumbs breadcrumbs={breadcrumbs} />}
            </div>

            {user && (
                <div className="flex shrink-0 items-center gap-2">
                    {(user.role === 'cs' || user.role === 'operator_iklan') && (
                        <div className="hidden items-center gap-1.5 text-xs sm:flex">
                            <Store className="text-muted-foreground h-3.5 w-3.5" />
                            {assignedStores.length > 0 ? (
                                <span className="text-muted-foreground max-w-[260px] truncate" title={assignedStores.map((s) => s.name).join(', ')}>
                                    {assignedStores.length} toko: {assignedStores.map((s) => s.name).join(', ')}
                                </span>
                            ) : (
                                <Badge variant="destructive" className="text-xs">
                                    Belum ada toko
                                </Badge>
                            )}
                        </div>
                    )}
                    <Badge variant="outline" className="hidden text-xs sm:inline-flex">
                        {user.role_label}
                    </Badge>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        onClick={toggleTheme}
                        aria-label={appearance === 'dark' ? 'Aktifkan Light Mode' : 'Aktifkan Dark Mode'}
                        title={appearance === 'dark' ? 'Light Mode' : 'Dark Mode'}
                        className="h-8 w-8 rounded-lg"
                    >
                        {appearance === 'dark' ? <Sun className="h-4 w-4 text-amber-400" /> : <Moon className="h-4 w-4 text-slate-600" />}
                    </Button>
                </div>
            )}
        </header>
    );
}
