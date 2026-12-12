import { Link } from '@inertiajs/react';
import { type ReactNode } from 'react';

/** A white card with a heading, a subtitle and an optional "→" link. */
export function Panel({
    title,
    subtitle,
    href,
    linkLabel = 'Ver tudo',
    children,
}: {
    title: string;
    subtitle?: string;
    href?: string;
    linkLabel?: string;
    children?: ReactNode;
}) {
    return (
        <section className="bg-card rounded-[10px] border border-[#ece7e1] p-4 shadow-[0_2px_6px_rgba(55,35,21,0.02)]">
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-sm font-semibold text-[#473a31]">{title}</h2>
                    {subtitle && <p className="text-muted-foreground mt-1 text-xs">{subtitle}</p>}
                </div>
                {href && (
                    <Link href={href} className="text-xs font-semibold whitespace-nowrap text-[#765b48] hover:text-[#493830]">
                        {linkLabel} →
                    </Link>
                )}
            </div>
            {Boolean(children) && <div className="mt-3">{children}</div>}
        </section>
    );
}
