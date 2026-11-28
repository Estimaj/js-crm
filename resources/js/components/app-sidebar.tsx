import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { cn } from '@/lib/utils';
import { type NavGroup, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    CalendarDays,
    ChevronsUpDown,
    ClipboardCheck,
    Landmark,
    LayoutGrid,
    Package,
    Scissors,
    Settings,
    Truck,
    Users,
} from 'lucide-react';
import AppLogo from './app-logo';

// Only the modules that exist so far. Add each module here when it ships.
const navGroups: NavGroup[] = [
    {
        title: 'Visão geral',
        items: [
            { title: 'Painel', url: '/dashboard', icon: LayoutGrid },
            { title: 'Agenda', url: '/appointments', icon: CalendarDays },
            { title: 'Clientes', url: '/clients', icon: Users },
        ],
    },
    {
        title: 'Gestão',
        items: [
            { title: 'Serviços e preços', url: '/services', icon: Scissors },
            // Compras is a tab of Stock e material.
            { title: 'Stock e material', url: '/products', icon: Package, match: ['/purchases'] },
            { title: 'Fornecedores', url: '/suppliers', icon: Truck },
        ],
    },
    {
        title: 'Negócio',
        items: [
            { title: 'Financeiro', url: '/financeiro', icon: Landmark },
            { title: 'Obrigações', url: '/obrigacoes', icon: ClipboardCheck },
            { title: 'Relatórios', url: '/relatorios', icon: BarChart3 },
            { title: 'Definições', url: '/configuration', icon: Settings },
        ],
    },
];

export function AppSidebar() {
    const { auth, pendingCount } = usePage<SharedData>().props;
    const path = usePage().url.split('?')[0];

    return (
        <nav aria-label="Principal" className="bg-sidebar text-sidebar-foreground flex h-full flex-col overflow-y-auto px-[17px] pt-[25px] pb-4">
            <Link href="/dashboard" prefetch className="flex items-center gap-[11px] px-2 pb-6">
                <AppLogo />
            </Link>

            <div className="flex flex-col gap-7 py-6">
                {navGroups.map((group) => (
                    <div key={group.title} className="flex flex-col gap-1">
                        <div className="text-muted-foreground px-2.5 pb-2 text-[11px] font-bold tracking-[0.12em] uppercase">{group.title}</div>
                        {group.items.map((item) => {
                            const selected = [item.url, ...(item.match ?? [])].some((url) => path === url || path.startsWith(`${url}/`));

                            return (
                                <Link
                                    key={item.url}
                                    href={item.url}
                                    prefetch
                                    aria-current={selected ? 'page' : undefined}
                                    className={cn(
                                        'text-muted-foreground flex h-10 items-center gap-[11px] rounded-[7px] px-2.5 text-[13px] transition-colors hover:bg-[#f6f2ee] hover:text-[#604b3d]',
                                        selected && 'bg-[#eee8e2] font-semibold text-[#5f4839] hover:bg-[#eee8e2]',
                                    )}
                                >
                                    {item.icon && <item.icon className="size-4 shrink-0" />}
                                    <span>{item.title}</span>
                                    {item.url === '/appointments' && pendingCount > 0 && (
                                        <span
                                            role="img"
                                            aria-label={`${pendingCount} pendentes por confirmar`}
                                            className="ml-auto size-1.5 rounded-full bg-[#b18063]"
                                        />
                                    )}
                                </Link>
                            );
                        })}
                    </div>
                ))}
            </div>

            <div className="border-sidebar-border mt-auto border-t pt-4">
                <DropdownMenu>
                    <DropdownMenuTrigger className="hover:bg-sidebar-accent flex w-full items-center gap-2.5 rounded-lg p-1.5 outline-none">
                        <UserInfo user={auth.user} />
                        <ChevronsUpDown className="text-muted-foreground size-4 shrink-0" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg" align="end" side="top">
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </nav>
    );
}
