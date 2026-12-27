import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type LoginForm = {
    username: string;
    password: string;
    remember: boolean;
};

interface LoginProps {
    status?: string;
}

export default function Login({ status }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        username: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div
            className="relative flex min-h-screen items-center justify-center bg-[#1A2035] bg-cover bg-center bg-no-repeat p-4"
            style={{ backgroundImage: "url('/images/bg-login.jpg')" }}
        >
            <Head title="Login" />

            <div className="relative z-10 w-full max-w-md pt-8">
                <div className="rounded-xl border border-slate-200/80 bg-white px-6 pb-8 pt-1 shadow-[0_20px_50px_rgba(0,0,0,0.45)]">
                    {/* Floating Material Blue Header */}
                    <div className="-mt-8 mb-6 rounded-xl bg-gradient-to-tr from-[#1A73E8] to-[#49A3F1] px-6 py-6 text-center text-white shadow-[0_4px_20px_0_rgba(0,0,0,0.14),0_7px_10px_-5px_rgba(26,115,232,0.4)]">
                        <h1 className="text-xl font-semibold tracking-tight">Masuk ke Sistem</h1>
                        <p className="mt-1 text-xs text-white/85">Masukkan username dan password Anda untuk melanjutkan</p>
                    </div>

                    {status && (
                        <div className="mb-4 rounded-lg bg-emerald-50 p-3 text-center text-sm font-medium text-emerald-700">{status}</div>
                    )}

                    <form className="flex flex-col gap-5" onSubmit={submit}>
                        <div className="grid gap-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="username" className="text-xs font-medium text-[#344767]">
                                    Username
                                </Label>
                                <Input
                                    id="username"
                                    type="text"
                                    required
                                    autoFocus
                                    tabIndex={1}
                                    autoComplete="username"
                                    value={data.username}
                                    onChange={(e) => setData('username', e.target.value)}
                                    placeholder="Contoh: admin"
                                    className="border-slate-300 bg-white text-[#344767] placeholder:text-slate-400 focus-visible:ring-[#1A73E8]"
                                />
                                <InputError message={errors.username} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="password" className="text-xs font-medium text-[#344767]">
                                    Password
                                </Label>
                                <Input
                                    id="password"
                                    type="password"
                                    required
                                    tabIndex={2}
                                    autoComplete="current-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Masukkan password"
                                    className="border-slate-300 bg-white text-[#344767] placeholder:text-slate-400 focus-visible:ring-[#1A73E8]"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="flex items-center space-x-2.5 pt-1">
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                    checked={data.remember}
                                    onCheckedChange={(checked) => setData('remember', Boolean(checked))}
                                />
                                <Label htmlFor="remember" className="text-sm font-normal text-[#67748E]">
                                    Ingat saya di perangkat ini
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                tabIndex={4}
                                disabled={processing}
                                className="mt-2 h-10 w-full rounded-lg bg-gradient-to-tr from-[#1A73E8] to-[#49A3F1] font-semibold text-white shadow-[0_4px_20px_0_rgba(0,0,0,0.14),0_7px_10px_-5px_rgba(26,115,232,0.4)] transition-all hover:opacity-95"
                            >
                                {processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                Masuk
                            </Button>
                        </div>

                        <p className="text-center text-xs text-[#67748E]">
                            Lupa password? Hubungi Admin untuk reset password sementara.
                        </p>
                    </form>
                </div>
            </div>
        </div>
    );
}
