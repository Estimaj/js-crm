import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectGroup, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { type Paginator } from '@/types';
import { Link } from '@inertiajs/react';
import { MoreHorizontal, Search } from 'lucide-react';
import { type ReactNode, useEffect, useRef, useState } from 'react';

interface TableCardProps {
    /** Content at the top of the card, above the toolbar, such as a title and a figure. */
    header?: ReactNode;
    search?: { value: string; onChange: (value: string) => void; placeholder?: string };
    sort?: { value: string; onChange: (value: string) => void; options: { value: string; label: string }[] };
    /** Extra controls in the toolbar, such as filter links. */
    toolbar?: ReactNode;
    paginator?: Paginator<unknown>;
    /**
     * The table is meant to scroll sideways on a phone. The scrolling wrapper is marked
     * data-scroll="intentional" (the Dusk page test skips it) and fades at its right edge
     * while there is more to scroll. Leave it off to keep the table as it was.
     */
    scrollable?: boolean;
    /** Content at the bottom of the card, under the table, such as a note. */
    footer?: ReactNode;
    children: ReactNode;
}

const scrollerClasses = cn(
    // relative: the sr-only text in a cell is absolute, so without it that text leaves the scroller and widens the whole page.
    'relative overflow-x-auto',
    '[&_table]:w-full [&_table]:border-collapse [&_table]:text-left [&_table]:whitespace-nowrap',
    '[&_th]:text-muted-foreground [&_th]:h-10 [&_th]:px-4 [&_th]:text-[11px] [&_th]:font-bold [&_th]:tracking-[0.08em] [&_th]:uppercase',
    '[&_td]:h-14 [&_td]:border-t [&_td]:border-[#f1eeea] [&_td]:px-4 [&_td]:text-sm [&_td]:text-[#6f655d]',
    '[&_td_strong]:font-semibold [&_td_strong]:text-[#51453c]',
);

/** A white card around a table: an optional header, toolbar (search and sort), uppercase headers, rows, an optional footer, and page numbers. */
export function TableCard({ header, search, sort, toolbar, paginator, scrollable = false, footer, children }: TableCardProps) {
    return (
        <div className="bg-card overflow-hidden rounded-[10px] border border-[#ece7e1] shadow-[0_2px_6px_rgba(55,35,21,0.02)]">
            {header}
            {Boolean(search || sort || toolbar) && (
                <div className="flex flex-wrap items-center gap-2 p-3">
                    {search && (
                        <div className="relative w-full md:w-[300px]">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2" />
                            <Input
                                type="search"
                                aria-label={search.placeholder ?? 'Pesquisar'}
                                placeholder={search.placeholder ?? 'Pesquisar…'}
                                value={search.value}
                                onChange={(event) => search.onChange(event.target.value)}
                                className="pl-8"
                            />
                        </div>
                    )}
                    {toolbar}
                    {sort && (
                        <Select value={sort.value} onValueChange={sort.onChange}>
                            <SelectTrigger aria-label="Ordenar" className="w-[180px] md:ml-auto">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {sort.options.map((option) => (
                                        <SelectItem key={option.value} value={option.value}>
                                            {option.label}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    )}
                </div>
            )}
            {/* Rows do not wrap: the table is nowrap, so a row wider than a phone card scrolls sideways here,
                and the Dusk page test fails a page at 390 px for it. To make a row fit a phone, add max-sm:
                classes to its cells with the ! suffix (for example max-sm:h-auto!), because the cell rules
                below are more specific than a plain max-sm: class. */}
            {scrollable ? <ScrollFadeBody>{children}</ScrollFadeBody> : <div className={scrollerClasses}>{children}</div>}
            {footer}
            {paginator && <Pagination paginator={paginator} />}
        </div>
    );
}

/**
 * The scrolling wrapper of a scrollable TableCard: marked as intentional, with a fade on its
 * right edge while there is more to scroll. The fade sits outside the scroller so it stays put.
 */
function ScrollFadeBody({ children }: { children: ReactNode }) {
    const scrollerRef = useRef<HTMLDivElement>(null);
    const [more, setMore] = useState(false);

    useEffect(() => {
        const el = scrollerRef.current;

        if (!el) {
            return;
        }

        const update = () => setMore(el.scrollLeft + el.clientWidth < el.scrollWidth - 1);

        update();
        el.addEventListener('scroll', update, { passive: true });
        window.addEventListener('resize', update);

        // The table can grow or shrink without the window changing, for example when its rows change.
        const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(update);
        observer?.observe(el);

        if (el.firstElementChild) {
            observer?.observe(el.firstElementChild);
        }

        return () => {
            el.removeEventListener('scroll', update);
            window.removeEventListener('resize', update);
            observer?.disconnect();
        };
    }, [children]);

    return (
        <div className="relative">
            <div ref={scrollerRef} data-scroll="intentional" className={scrollerClasses}>
                {children}
            </div>
            {more && (
                <div
                    aria-hidden
                    data-scroll-fade
                    className="from-card pointer-events-none absolute inset-y-0 right-0 w-10 bg-linear-to-l to-transparent"
                />
            )}
        </div>
    );
}

/** "A mostrar 1–15 de 42" and page numbers, from Laravel's paginator. */
export function Pagination({ paginator }: { paginator: Paginator<unknown> }) {
    const pages = paginator.links.filter((link) => /^\d+$/.test(link.label));

    return (
        <div className="text-muted-foreground flex flex-wrap items-center justify-between gap-2 border-t border-[#eeeae5] px-4 py-3 text-xs">
            <span>{paginator.total === 0 ? 'Sem resultados' : `A mostrar ${paginator.from}–${paginator.to} de ${paginator.total}`}</span>
            {paginator.last_page > 1 && (
                <nav aria-label="Páginas" className="flex items-center gap-1">
                    <PageLink href={paginator.prev_page_url}>Anterior</PageLink>
                    {pages.map((link) => (
                        <PageLink key={link.label} href={link.url} active={link.active}>
                            {link.label}
                        </PageLink>
                    ))}
                    <PageLink href={paginator.next_page_url}>Seguinte</PageLink>
                </nav>
            )}
        </div>
    );
}

function PageLink({ href, active, children }: { href: string | null; active?: boolean; children: ReactNode }) {
    if (!href) {
        return (
            <Button variant="outline" size="sm" disabled>
                {children}
            </Button>
        );
    }

    return (
        <Button asChild variant={active ? 'default' : 'outline'} size="sm">
            <Link href={href} preserveScroll aria-current={active ? 'page' : undefined}>
                {children}
            </Link>
        </Button>
    );
}

/** The "…" menu at the end of a table row. Put `DropdownMenuItem`s inside. */
export function RowMenu({ label = 'Ações', children }: { label?: string; children: ReactNode }) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" aria-label={label} className="size-7">
                    <MoreHorizontal />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-auto">
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
