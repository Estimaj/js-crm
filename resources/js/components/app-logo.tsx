import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    const { name } = usePage<SharedData>().props;

    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex size-[38px] shrink-0 items-center justify-center rounded-[13px]">
                <AppLogoIcon className="size-6 fill-current text-white" />
            </div>
            <div className="flex min-w-0 flex-col gap-1">
                <strong className="font-serif text-[22px] leading-none font-medium tracking-[-0.04em]">{name}</strong>
                <small className="text-muted-foreground text-[10px] font-bold tracking-[0.14em] uppercase">Gestão de beleza</small>
            </div>
        </>
    );
}
