import { PageHeader } from '@/components/page-header';
import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        url: '/settings/profile',
        icon: null,
    },
    {
        title: 'Password',
        url: '/settings/password',
        icon: null,
    },
];

export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const currentPath = window.location.pathname;

    return (
        <>
            <PageHeader label="Account" title="Settings" subtitle="Manage your profile and account settings" />

            <nav className="border-border mb-5 flex gap-5 border-b">
                {sidebarNavItems.map((item) => (
                    <Link
                        key={item.url}
                        href={item.url}
                        prefetch
                        className={cn(
                            '-mb-px border-b-2 border-transparent pb-2.5 text-sm text-[#7b6f66] hover:text-[#5f4839]',
                            currentPath === item.url && 'border-[#765a47] font-semibold text-[#5f4839]',
                        )}
                    >
                        {item.title}
                    </Link>
                ))}
            </nav>

            <section className="max-w-xl space-y-6">{children}</section>
        </>
    );
}
