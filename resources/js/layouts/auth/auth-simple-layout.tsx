import AppLogoIcon from '@/components/app-logo-icon';
import { FormCard } from '@/components/form-card';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const { name } = usePage<SharedData>().props;

    return (
        <div className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-6">
                    <Link href={route('home')} className="flex items-center justify-center gap-[11px]">
                        <span className="bg-sidebar-primary flex size-[38px] items-center justify-center rounded-[13px]">
                            <AppLogoIcon className="size-6 fill-current text-white" />
                        </span>
                        <span className="font-serif text-[26px] leading-none font-medium tracking-[-0.04em]">{name}</span>
                    </Link>

                    <FormCard className="flex flex-col gap-6 p-6 md:p-8">
                        <div className="space-y-2 text-center">
                            <h1 className="font-serif text-2xl font-normal tracking-[-0.01em]">{title}</h1>
                            <p className="text-muted-foreground text-center text-sm">{description}</p>
                        </div>
                        {children}
                    </FormCard>
                </div>
            </div>
        </div>
    );
}
