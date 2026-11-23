import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { CalendarDays, LayoutGrid, Package, Scissors, Settings, ShoppingCart, Truck, Users } from 'lucide-react';
import AppLogo from './app-logo';

// Only the modules that exist so far. Add each module here when it ships.
const mainNavItems: NavItem[] = [
    {
        title: 'Painel',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Agenda',
        url: '/agenda',
        icon: CalendarDays,
    },
    {
        title: 'Stock e Material',
        url: '/produtos',
        icon: Package,
    },
    {
        title: 'Clientes',
        url: '/clientes',
        icon: Users,
    },
    {
        title: 'Serviços e Preços',
        url: '/servicos',
        icon: Scissors,
    },
    {
        title: 'Compras',
        url: '/compras',
        icon: ShoppingCart,
    },
    {
        title: 'Fornecedores',
        url: '/fornecedores',
        icon: Truck,
    },
    {
        title: 'Definições',
        url: '/definicoes',
        icon: Settings,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
