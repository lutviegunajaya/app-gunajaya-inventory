import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export type Appearance = 'light' | 'dark';

interface AuthPageProps {
    auth?: {
        user?: {
            theme?: Appearance;
        } | null;
    };
    [key: string]: unknown;
}

export const applyTheme = (appearance: Appearance) => {
    document.documentElement.classList.toggle('dark', appearance === 'dark');
};

export function initializeTheme() {
    // Theme is controlled by auth.user.theme from the database (set in app.blade.php & Inertia).
    // Clear any legacy localStorage appearance key so it never interferes.
    if (typeof window !== 'undefined') {
        localStorage.removeItem('appearance');
    }
}

export function useAppearance() {
    const { props } = usePage<AuthPageProps>();
    const appearance: Appearance = props.auth?.user?.theme === 'dark' ? 'dark' : 'light';

    useEffect(() => {
        applyTheme(appearance);
    }, [appearance]);

    const updateAppearance = (mode: Appearance) => {
        applyTheme(mode);
        router.patch(
            '/user/theme',
            { theme: mode },
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    return { appearance, updateAppearance };
}
