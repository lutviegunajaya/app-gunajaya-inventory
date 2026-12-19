interface BarcodeGraphicProps {
    value: string;
    height?: number;
    className?: string;
}

/**
 * Deterministic SVG barcode graphic for product labels and preview (Code 128 style).
 */
export function BarcodeGraphic({ value, height = 40, className = '' }: BarcodeGraphicProps) {
    const clean = (value || '00000000').trim();
    const bars: { x: number; w: number }[] = [];
    let x = 2;

    // Start guard
    bars.push({ x, w: 2 });
    x += 4;
    bars.push({ x, w: 1 });
    x += 3;

    for (let i = 0; i < clean.length; i++) {
        const code = clean.charCodeAt(i);
        const pattern = [
            ((code >> 0) & 1) + 1,
            ((code >> 1) & 1) + 1,
            ((code >> 2) & 1) + 1,
            ((code >> 3) & 1) + 1,
        ];
        bars.push({ x, w: pattern[0] });
        x += pattern[0] + pattern[1];
        bars.push({ x, w: pattern[2] });
        x += pattern[2] + pattern[3];
    }

    // End guard
    bars.push({ x, w: 1 });
    x += 3;
    bars.push({ x, w: 2 });
    x += 4;

    return (
        <div className={`inline-flex flex-col items-center ${className}`}>
            <svg
                viewBox={`0 0 ${x} ${height}`}
                className="h-auto w-full max-w-[180px]"
                aria-label={`Barcode ${clean}`}
            >
                {bars.map((bar, idx) => (
                    <rect
                        key={idx}
                        x={bar.x}
                        y={0}
                        width={bar.w}
                        height={height}
                        fill="currentColor"
                    />
                ))}
            </svg>
            <span className="mt-1 font-mono text-[11px] tracking-widest text-foreground">
                {clean}
            </span>
        </div>
    );
}
