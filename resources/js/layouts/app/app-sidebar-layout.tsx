import { AppSidebar } from '@/components/app-sidebar';
import { AppTopbar } from '@/components/app-topbar';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { openerOf } from '@/lib/opener';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    const { name } = usePage<SharedData>().props;
    const { url } = usePage();
    const [menuOpen, setMenuOpen] = useState(false);
    const menuOpenerRef = useRef<HTMLElement | null>(null);
    const [currentYear] = useState(() => new Date().getFullYear());

    // Close the mobile menu after navigating.
    useEffect(() => setMenuOpen(false), [url]);

    return (
        <div className="min-h-screen">
            <aside className="border-sidebar-border fixed inset-y-0 left-0 z-30 hidden w-[245px] border-r md:block">
                <AppSidebar />
            </aside>

            <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                <SheetContent
                    side="left"
                    className="p-0 data-[side=left]:w-[245px] data-[side=left]:border-r-0 [&>button]:hidden"
                    onCloseAutoFocus={(event) => {
                        // Radix gives focus back only to a SheetTrigger, and the button is in the top bar.
                        event.preventDefault();
                        menuOpenerRef.current?.focus();
                    }}
                >
                    <SheetTitle className="sr-only">Menu de navegação</SheetTitle>
                    <SheetDescription className="sr-only">Navegação principal</SheetDescription>
                    <AppSidebar />
                </SheetContent>
            </Sheet>

            <div className="flex min-h-screen flex-col md:ml-[245px]">
                <AppTopbar
                    breadcrumbs={breadcrumbs}
                    onOpenMenu={() => {
                        menuOpenerRef.current = openerOf();
                        setMenuOpen(true);
                    }}
                />
                <main className="mx-auto w-full max-w-[1250px] flex-1 px-[14px] pt-[22px] pb-4 md:px-[34px] md:pt-[30px]">{children}</main>
                <footer className="text-muted-foreground mx-auto w-full max-w-[1250px] px-[14px] pb-5 text-xs md:px-[34px]">
                    © {currentYear} {name}
                </footer>
            </div>
        </div>
    );
}
