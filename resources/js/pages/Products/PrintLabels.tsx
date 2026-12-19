import { BarcodeGraphic } from '@/components/barcode-graphic';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

interface LabelProduct {
    id: number;
    sku: string;
    name: string;
    barcode: string;
    location_code: string;
}

interface PrintLabelsProps {
    products: LabelProduct[];
    paperSize: string;
}

export default function PrintLabels({ products, paperSize }: PrintLabelsProps) {
    return (
        <div className="min-h-screen bg-slate-100 p-6 print:bg-white print:p-0">
            <Head title="Cetak Label Barcode Produk" />

            <div className="mx-auto mb-6 flex max-w-4xl items-center justify-between rounded-lg border bg-white p-4 shadow-sm print:hidden">
                <div className="flex items-center gap-3">
                    <Button asChild variant="outline" size="sm">
                        <Link href="/produk">
                            <ArrowLeft className="mr-1.5 h-4 w-4" />
                            Kembali ke Katalog
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-sm font-semibold">
                            Pratinjau Label Barcode ({products.length} produk)
                        </h1>
                        <p className="text-xs text-muted-foreground">
                            Ukuran label aktif: {paperSize}
                        </p>
                    </div>
                </div>
                <Button type="button" onClick={() => window.print()}>
                    <Printer className="mr-1.5 h-4 w-4" />
                    Cetak sekarang
                </Button>
            </div>

            <div className="mx-auto grid max-w-4xl grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3 print:grid-cols-3 print:gap-2">
                {products.map((product) => (
                    <div
                        key={product.id}
                        className="flex flex-col items-center justify-between rounded border border-slate-300 bg-white p-3 text-center print:break-inside-avoid print:border-slate-400"
                    >
                        <div className="w-full">
                            <div className="truncate text-xs font-bold text-slate-900">
                                {product.name}
                            </div>
                            <div className="mt-0.5 flex items-center justify-center gap-2 font-mono text-[10px] text-slate-600">
                                <span>{product.sku}</span>
                                <span>·</span>
                                <span>Rak {product.location_code}</span>
                            </div>
                        </div>
                        <div className="mt-2">
                            <BarcodeGraphic value={product.barcode} height={36} />
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );
}
