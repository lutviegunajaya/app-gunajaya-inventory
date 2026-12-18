import { LucideIcon } from 'lucide-react';

export type UserRole = 'admin' | 'cs' | 'gudang' | 'operator_iklan';

export interface AssignedStore {
    id: number;
    name: string;
    platform: 'shopee' | 'tiktok_shop' | 'other' | string;
}

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash?: FlashMessages;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    username: string;
    email: string | null;
    role: UserRole;
    role_label: string;
    is_active: boolean;
    must_change_password: boolean;
    assigned_stores?: AssignedStore[];
    avatar?: string;
    email_verified_at?: string | null;
    created_at?: string;
    updated_at?: string;
    [key: string]: unknown;
}
