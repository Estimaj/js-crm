import { cn } from '@/lib/utils';

const STATUSES = {
    pending: { label: 'Pendente', className: 'bg-amber-soft text-amber' },
    confirmed: { label: 'Confirmada', className: 'bg-mocha-soft text-mocha' },
    completed: { label: 'Realizada', className: 'bg-sage-soft text-sage' },
    cancelled: { label: 'Cancelada', className: 'bg-stone-soft text-stone line-through' },
    no_show: { label: 'Faltou', className: 'bg-stone-soft text-stone line-through' },
    under_review: { label: 'Em revisão', className: 'bg-amber-soft text-amber' },
    in_stock: { label: 'Em stock', className: 'bg-sage-soft text-sage' },
    below_minimum: { label: 'Abaixo do mínimo', className: 'bg-amber-soft text-amber' },
    paid: { label: 'Paga', className: 'bg-sage-soft text-sage' },
    neutral: { label: '', className: 'bg-stone-soft text-stone' },
} as const;

export type PillStatus = keyof typeof STATUSES;

/** A soft status pill. Appointment statuses use the schema's values; `neutral` takes its own label as children. */
export function StatusPill({ status, children }: { status: PillStatus; children?: React.ReactNode }) {
    const { label, className } = STATUSES[status];

    return <span className={cn('inline-block rounded-full px-2.5 py-1 text-xs font-medium whitespace-nowrap', className)}>{children ?? label}</span>;
}
