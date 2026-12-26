import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Badge } from '@/components/ui/badge';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { getNavigationForRole } from '@/config/navigation';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import AppLogo from './app-logo';

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const user = auth?.user;
    const navGroups = user ? getNavigationForRole(user.role) : [];

    return (
        <Sidebar
            collapsible="icon"
            variant="floating"
            className="border-0 bg-transparent p-3 [&>[data-slot=sidebar-inner]]:rounded-xl [&>[data-slot=sidebar-inner]]:border-0 [&>[data-slot=sidebar-inner]]:bg-gradient-to-b [&>[data-slot=sidebar-inner]]:from-[#3E3D45] [&>[data-slot=sidebar-inner]]:to-[#191919] [&>[data-slot=sidebar-inner]]:text-white [&>[data-slot=sidebar-inner]]:shadow-xl"
        >
            <SidebarHeader className="border-b border-white/10 pb-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="h-auto items-center gap-2.5 overflow-visible py-2 text-white hover:bg-white/10 hover:text-white"
                        >
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {user && (
                    <div className="px-2 pt-1 group-data-[collapsible=icon]:hidden">
                        <Badge variant="secondary" className="w-full justify-center border border-white/15 bg-white/10 text-xs font-medium text-white">
                            {user.role_label}
                        </Badge>
                    </div>
                )}
            </SidebarHeader>

            <SidebarContent className="py-2">
                <NavMain groups={navGroups} />
            </SidebarContent>

            <SidebarFooter className="border-t border-white/10 pt-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
