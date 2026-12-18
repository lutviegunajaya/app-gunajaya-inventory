import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { type ReactNode } from 'react';

interface AppModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    subtitle?: string;
    children: ReactNode;
    footer?: ReactNode;
    maxWidthClassName?: string;
}

/**
 * Standar pop up aplikasi (PRD 6.6):
 * Pop up tidak memakai breadcrumb; hanya judul, baris identitas opsional, konten, dan tombol Tutup.
 */
export function AppModal({
    open,
    onOpenChange,
    title,
    subtitle,
    children,
    footer,
    maxWidthClassName = 'sm:max-w-2xl',
}: AppModalProps) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className={cn('max-h-[90vh] overflow-y-auto', maxWidthClassName)}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {subtitle ? (
                        <DialogDescription>{subtitle}</DialogDescription>
                    ) : (
                        <DialogDescription className="sr-only">{title}</DialogDescription>
                    )}
                </DialogHeader>

                <div className="py-1">{children}</div>

                <DialogFooter className="gap-2 sm:justify-end">
                    {footer}
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
