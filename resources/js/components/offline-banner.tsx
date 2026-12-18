import { WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';

export function OfflineBanner() {
    const [isOnline, setIsOnline] = useState<boolean>(() =>
        typeof navigator !== 'undefined' ? navigator.onLine : true,
    );

    useEffect(() => {
        const handleOnline = () => setIsOnline(true);
        const handleOffline = () => setIsOnline(false);

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);

        return () => {
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    if (isOnline) {
        return null;
    }

    return (
        <div
            role="alert"
            className="flex items-center gap-2 bg-red-600 px-4 py-2 text-sm font-medium text-white shadow-sm"
        >
            <WifiOff className="h-4 w-4 shrink-0" />
            <span>
                Koneksi terputus — perubahan &amp; scan tidak dicatat selama offline.
            </span>
        </div>
    );
}
