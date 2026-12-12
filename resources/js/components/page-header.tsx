import { type ReactNode } from 'react';

/** The header every page starts with: uppercase label, serif title, one-line subtitle, actions on the right. */
export function PageHeader({ label, title, subtitle, children }: { label?: string; title: string; subtitle?: string; children?: ReactNode }) {
    return (
        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
                {label && <div className="text-muted-foreground mb-2 text-xs font-bold tracking-[0.1em] uppercase">{label}</div>}
                <h1 className="font-serif text-[26px] leading-[1.15] font-normal tracking-[-0.02em] text-[#3c3029] md:text-[32px]">{title}</h1>
                {subtitle && <p className="text-muted-foreground mt-2 text-sm">{subtitle}</p>}
            </div>
            {Boolean(children) && <div className="flex flex-wrap items-center gap-2">{children}</div>}
        </div>
    );
}
