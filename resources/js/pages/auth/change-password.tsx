import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Check, LoaderCircle, ShieldAlert, X } from 'lucide-react';
import { FormEventHandler } from 'react';

type ChangePasswordForm = {
    current_password: string;
    password: string;
    password_confirmation: string;
    logout_other_devices: boolean;
};

interface ChangePasswordProps {
    mustChangePassword?: boolean;
    status?: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Ganti Password', href: '/ganti-password' },
];

export default function ChangePassword({ mustChangePassword = false, status }: ChangePasswordProps) {
    const { auth } = usePage<SharedData>().props;
    const username = auth?.user?.username ?? '';

    const { data, setData, put, processing, errors, reset } = useForm<ChangePasswordForm>({
        current_password: '',
        password: '',
        password_confirmation: '',
        logout_other_devices: false,
    });

    const hasMinLength = data.password.length >= 8;
    const hasLetterAndNumber = /[a-zA-Z]/.test(data.password) && /[0-9]/.test(data.password);
    const differentFromOld = data.password.length > 0 && data.password !== data.current_password;
    const differentFromUsername =
        data.password.length > 0 && data.password.toLowerCase() !== username.toLowerCase();

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('password.change.update'), {
            preserveScroll: true,
            onError: () => {
                reset('password', 'password_confirmation');
            },
        });
    };

    const formContent = (
        <form onSubmit={submit} className="space-y-5">
            {mustChangePassword && (
                <Alert className="border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100">
                    <ShieldAlert className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                    <AlertDescription>
                        Anda menggunakan password sementara. Demi keamanan, Anda wajib mengganti password sebelum melanjutkan.
                    </AlertDescription>
                </Alert>
            )}

            {status && (
                <div className="rounded-md bg-emerald-50 p-3 text-sm font-medium text-emerald-700">
                    {status}
                </div>
            )}

            <div className="grid gap-2">
                <Label htmlFor="current_password">Password Lama</Label>
                <Input
                    id="current_password"
                    type="password"
                    required
                    autoFocus
                    autoComplete="current-password"
                    value={data.current_password}
                    onChange={(e) => setData('current_password', e.target.value)}
                    placeholder="Masukkan password saat ini"
                />
                <InputError message={errors.current_password} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="password">Password Baru</Label>
                <Input
                    id="password"
                    type="password"
                    required
                    autoComplete="new-password"
                    value={data.password}
                    onChange={(e) => setData('password', e.target.value)}
                    placeholder="Minimal 8 karakter (huruf & angka)"
                />
                <InputError message={errors.password} />

                <ul className="text-muted-foreground mt-1 space-y-1 text-xs">
                    <RequirementRow met={hasMinLength} label="Minimal 8 karakter" />
                    <RequirementRow met={hasLetterAndNumber} label="Mengandung huruf dan angka" />
                    <RequirementRow met={differentFromOld} label="Berbeda dari password lama" />
                    <RequirementRow met={differentFromUsername} label="Berbeda dari username" />
                </ul>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="password_confirmation">Ulangi Password Baru</Label>
                <Input
                    id="password_confirmation"
                    type="password"
                    required
                    autoComplete="new-password"
                    value={data.password_confirmation}
                    onChange={(e) => setData('password_confirmation', e.target.value)}
                    placeholder="Ketik ulang password baru"
                />
                <InputError message={errors.password_confirmation} />
            </div>

            <div className="flex items-start space-x-3 rounded-md border p-3">
                <Checkbox
                    id="logout_other_devices"
                    checked={data.logout_other_devices}
                    onCheckedChange={(checked) => setData('logout_other_devices', Boolean(checked))}
                />
                <div className="grid gap-0.5 leading-none">
                    <Label htmlFor="logout_other_devices" className="cursor-pointer font-medium">
                        Keluar dari perangkat lain
                    </Label>
                    <p className="text-muted-foreground text-xs">
                        Semua sesi login aktif di browser atau HP lain akan otomatis dikeluarkan.
                    </p>
                </div>
            </div>

            <div className="flex items-center justify-between gap-3">
                <Button type="submit" disabled={processing}>
                    {processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                    Simpan Password Baru
                </Button>

                {mustChangePassword && (
                    <Button type="button" variant="ghost" asChild>
                        <Link href={route('logout')} method="post" as="button">
                            Keluar
                        </Link>
                    </Button>
                )}
            </div>
        </form>
    );

    if (mustChangePassword) {
        return (
            <AuthLayout
                title="Ganti Password Sementara"
                description="Atur password baru Anda sebelum mengakses aplikasi"
            >
                <Head title="Ganti Password" />
                {formContent}
            </AuthLayout>
        );
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ganti Password" />
            <div className="flex flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="mx-auto w-full max-w-xl">
                    <Card>
                        <CardHeader>
                            <CardTitle>Ganti Password</CardTitle>
                            <CardDescription>
                                Perbarui password akun Anda secara berkala. Salah password lama 5 kali akan mengunci akun selama 15 menit.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>{formContent}</CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}

function RequirementRow({ met, label }: { met: boolean; label: string }) {
    return (
        <li className={`flex items-center gap-1.5 ${met ? 'text-emerald-600 dark:text-emerald-400' : ''}`}>
            {met ? <Check className="h-3.5 w-3.5" /> : <X className="h-3.5 w-3.5 opacity-50" />}
            <span>{label}</span>
        </li>
    );
}
