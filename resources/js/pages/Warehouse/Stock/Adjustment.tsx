import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { AdjustmentPanel } from './AdjustmentPanel';
import { type StockLocation, type StockMovementRow, type StockProduct } from './types';

interface AdjustmentPageProps {
    products: StockProduct[];
    locations: StockLocation[];
    recentMovements: StockMovementRow[];
    selectedProductId: number | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok', href: '/gudang/stok' },
    { title: 'Penyesuaian Stok & Pindah Rak', href: '/gudang/stok/penyesuaian' },
];

export default function AdjustmentPage({
    products,
    locations,
    recentMovements,
    selectedProductId,
}: AdjustmentPageProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Penyesuaian Stok dan Pindah Rak" />

            <div className="space-y-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Penyesuaian Stok dan Pindah Rak
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Dikerjakan gudang atau admin. Setiap perubahan masuk kartu stok.
                    </p>
                </div>

                {flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {flash?.error && <ErrorState pattern="validation" message={flash.error} />}

                <AdjustmentPanel
                    products={products}
                    locations={locations}
                    recentMovements={recentMovements}
                    initialProductId={selectedProductId}
                    focusSection="both"
                />
            </div>
        </AppLayout>
    );
}
