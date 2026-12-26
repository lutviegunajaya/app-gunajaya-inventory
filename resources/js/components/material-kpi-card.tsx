import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

export type KpiColorVariant = 'charcoal' | 'blue' | 'emerald' | 'rose' | 'amber';

const VARIANT_STYLES: Record<KpiColorVariant, string> = {
    charcoal:
        'bg-gradient-to-tr from-slate-900 to-slate-700 text-white shadow-lg shadow-slate-900/25 dark:from-slate-800 dark:to-slate-600 dark:shadow-black/40',
    blue:
        'bg-gradient-to-tr from-blue-600 to-blue-400 text-white shadow-lg shadow-blue-500/30 dark:from-blue-600 dark:to-sky-500 dark:shadow-blue-900/40',
    emerald:
        'bg-gradient-to-tr from-emerald-600 to-emerald-400 text-white shadow-lg shadow-emerald-500/30 dark:from-emerald-600 dark:to-teal-500 dark:shadow-emerald-900/40',
    rose:
        'bg-gradient-to-tr from-rose-600 to-pink-500 text-white shadow-lg shadow-rose-500/30 dark:from-rose-600 dark:to-pink-500 dark:shadow-rose-900/40',
    amber:
        'bg-gradient-to-tr from-amber-600 to-amber-400 text-white shadow-lg shadow-amber-500/30 dark:from-amber-600 dark:to-orange-400 dark:shadow-amber-900/40',
};

export interface MaterialKpiCardProps {
    title: string;
    value: ReactNode;
    icon: LucideIcon;
    variant?: KpiColorVariant;
    footer?: ReactNode;
    valueClassName?: string;
    className?: string;
}

export function MaterialKpiCard({
    title,
    value,
    icon: Icon,
    variant = 'blue',
    footer,
    valueClassName,
    className,
}: MaterialKpiCardProps) {
    return (
        <Card
            className={cn(
                'relative flex flex-col justify-between rounded-xl border border-border bg-card text-card-foreground shadow-sm transition-shadow hover:shadow-md',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-3 px-4 pt-4 pb-3">
                <div
                    className={cn(
                        '-mt-8 flex h-14 w-14 shrink-0 items-center justify-center rounded-xl',
                        VARIANT_STYLES[variant],
                    )}
                >
                    <Icon className="h-6 w-6" />
                </div>

                <div className="min-w-0 flex-1 text-right">
                    <p className="truncate text-xs font-medium text-muted-foreground">
                        {title}
                    </p>
                    <div
                        className={cn(
                            'mt-1 truncate text-xl font-bold tracking-tight tabular-nums text-foreground sm:text-2xl',
                            valueClassName,
                        )}
                    >
                        {value}
                    </div>
                </div>
            </div>

            {footer !== undefined && (
                <>
                    <div className="mx-4 border-t border-border/60" />
                    <div className="px-4 py-2.5 text-xs text-muted-foreground">
                        {footer}
                    </div>
                </>
            )}
        </Card>
    );
}
