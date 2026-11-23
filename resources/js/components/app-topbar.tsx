import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UserAvatar } from '@/components/user-info';
import { UserMenuContent } from '@/components/user-menu-content';
import { longDate } from '@/lib/today';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, Menu } from 'lucide-react';
import { Fragment } from 'react';

export function AppTopbar({ breadcrumbs = [], onOpenMenu }: { breadcrumbs?: BreadcrumbItem[]; onOpenMenu: () => void }) {
    const { name, auth } = usePage<SharedData>().props;

    return (
        <header className="bg-background/95 border-border sticky top-0 z-15 flex h-[58px] items-center gap-3 border-b px-[14px] backdrop-blur-sm md:px-[34px]">
            <button
                type="button"
                onClick={onOpenMenu}
                aria-label="Abrir menu"
                className="text-muted-foreground hover:bg-card inline-grid size-9 place-items-center rounded-lg md:hidden"
            >
                <Menu className="size-5" />
            </button>

            <nav aria-label="Localização" className="text-muted-foreground flex min-w-0 items-center gap-2.5 text-xs">
                <Link href="/dashboard" className="shrink-0 hover:underline">
                    {name}
                </Link>
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;

                    return (
                        <Fragment key={index}>
                            <span aria-hidden className="text-[#c8c0b8]">
                                /
                            </span>
                            {isLast ? (
                                <strong aria-current="page" className="truncate font-semibold text-[#51453c]">
                                    {item.title}
                                </strong>
                            ) : (
                                <Link href={item.href} className="truncate hover:underline">
                                    {item.title}
                                </Link>
                            )}
                        </Fragment>
                    );
                })}
            </nav>

            <div className="ml-auto flex items-center gap-4">
                <div className="text-muted-foreground hidden items-center gap-2 text-xs md:flex">
                    <CalendarDays className="size-3.5" />
                    {longDate()}
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger className="rounded-full outline-none focus-visible:ring-2" aria-label="Menu do utilizador">
                        <UserAvatar user={auth.user} className="size-[34px]" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent className="min-w-56 rounded-lg" align="end">
                        <UserMenuContent user={auth.user} />
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>
    );
}
