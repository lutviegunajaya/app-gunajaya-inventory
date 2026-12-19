import { ErrorState, type ErrorStatePattern } from '@/components/error-state';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, RefreshCw } from 'lucide-react';

interface ErrorPageProps {
    status: number;
    correlationId?: string | null;
}

const STATUS_TO_PATTERN: Record<number, ErrorStatePattern> = {
    403: 'forbidden',
    404: 'not_found',
    419: 'session_expired',
    500: 'server',
    503: 'server',
};

const STATUS_TITLES: Record<number, string> = {
    403: 'Akses Ditolak (403)',
    404: 'Halaman Tidak Ditemukan (404)',
    419: 'Sesi Kedaluwarsa (419)',
    500: 'Kesalahan Server (500)',
    503: 'Layanan Sedang Pemeliharaan (503)',
};

export default function ErrorPage({ status, correlationId }: ErrorPageProps) {
    const pattern = STATUS_TO_PATTERN[status] ?? 'server';
    const pageTitle = STATUS_TITLES[status] ?? `Terjadi Kesalahan (${status})`;

    return (
        <div className="flex min-h-screen items-center justify-center bg-muted/30 p-4">
            <Head title={pageTitle} />
            <Card className="w-full max-w-lg shadow-sm">
                <CardContent className="space-y-5 p-6">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                            Status {status}
                        </span>
                    </div>

                    <ErrorState
                        pattern={pattern}
                        title={pageTitle}
                        correlationId={correlationId}
                    />

                    <div className="flex flex-wrap items-center gap-2 pt-2">
                        <Button asChild variant="default" size="sm">
                            <Link href="/dashboard">
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                Kembali ke Dashboard
                            </Link>
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => window.location.reload()}
                        >
                            <RefreshCw className="mr-1.5 h-4 w-4" />
                            Muat Ulang
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>
    );
}
