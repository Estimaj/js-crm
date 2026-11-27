import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

import DeleteUser from '@/components/delete-user';
import { FormActions, FormCard, FormField } from '@/components/form-card';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Definições do perfil',
        href: '/settings/profile',
    },
];

export default function Profile({ mustVerifyEmail, status }: { mustVerifyEmail: boolean; status?: string }) {
    const { auth } = usePage<SharedData>().props;

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: auth.user.name,
        email: auth.user.email,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        patch(route('profile.update'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Definições do perfil" />

            <SettingsLayout>
                <FormCard className="space-y-5">
                    <HeadingSmall title="Informação do perfil" description="Atualize o seu nome e endereço de email" />

                    <form onSubmit={submit} className="space-y-5">
                        <FormField label="Nome" htmlFor="name">
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                required
                                autoComplete="name"
                                placeholder="Nome completo"
                            />
                            <InputError message={errors.name} />
                        </FormField>

                        <FormField label="Endereço de email" htmlFor="email">
                            <Input
                                id="email"
                                type="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                required
                                autoComplete="username"
                                placeholder="Endereço de email"
                            />
                            <InputError message={errors.email} />
                        </FormField>

                        {mustVerifyEmail && auth.user.email_verified_at === null && (
                            <div>
                                <p className="text-sm text-neutral-800">
                                    O seu endereço de email não está verificado.
                                    <Link
                                        href={route('verification.send')}
                                        method="post"
                                        as="button"
                                        className="rounded-md text-sm text-neutral-600 underline hover:text-neutral-900 focus:ring-2 focus:ring-offset-2 focus:outline-hidden"
                                    >
                                        Clique aqui para reenviar o email de verificação.
                                    </Link>
                                </p>

                                {status === 'verification-link-sent' && (
                                    <div className="text-sage mt-2 text-sm font-medium">
                                        Foi enviada uma nova ligação de verificação para o seu endereço de email.
                                    </div>
                                )}
                            </div>
                        )}

                        <FormActions submitLabel="Guardar" processing={processing}>
                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-muted-foreground text-sm">Guardado</p>
                            </Transition>
                        </FormActions>
                    </form>
                </FormCard>

                <FormCard>
                    <DeleteUser />
                </FormCard>
            </SettingsLayout>
        </AppLayout>
    );
}
