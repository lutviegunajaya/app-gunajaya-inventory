import { Card } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

export type ChartHeaderVariant = 'blue' | 'emerald' | 'slate';

const CHART_VARIANT_STYLES: Record<ChartHeaderVariant, string> = {
    blue: 'bg-gradient-to-tr from-blue-600 to-blue-400 text-white shadow-md shadow-blue-500/25 dark:from-blue-700 dark:to-sky-600 dark:shadow-blue-950/50',
    emerald:
        'bg-gradient-to-tr from-emerald-600 to-emerald-400 text-white shadow-md shadow-emerald-500/25 dark:from-emerald-700 dark:to-teal-600 dark:shadow-emerald-950/50',
    slate: 'bg-gradient-to-tr from-slate-800 to-slate-700 text-white shadow-md shadow-slate-900/25 dark:from-slate-900 dark:to-slate-800 dark:shadow-black/50',
};

export interface MaterialChartCardProps {
    title: string;
    subtitle?: string;
    variant?: ChartHeaderVariant;
    chartContent: ReactNode;
    footer?: ReactNode;
    className?: string;
}

export function MaterialChartCard({
    title,
    subtitle,
    variant = 'blue',
    chartContent,
    footer,
    className,
}: MaterialChartCardProps) {
    return (
        <Card
            className={cn(
                'relative flex flex-col justify-between rounded-xl border border-border bg-card text-card-foreground shadow-sm',
                className,
            )}
        >
            <div className="px-4 pt-0">
                <div
                    className={cn(
                        '-mt-5 rounded-xl p-4',
                        CHART_VARIANT_STYLES[variant],
                    )}
                >
                    {chartContent}
                </div>
            </div>

            <div className="px-5 pt-4 pb-3">
                <h3 className="text-base font-semibold tracking-tight text-foreground">
                    {title}
                </h3>
                {subtitle && (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {subtitle}
                    </p>
                )}
            </div>

            {footer !== undefined && (
                <>
                    <div className="mx-5 border-t border-border/60" />
                    <div className="px-5 py-3 text-xs text-muted-foreground">
                        {footer}
                    </div>
                </>
            )}
        </Card>
    );
}
