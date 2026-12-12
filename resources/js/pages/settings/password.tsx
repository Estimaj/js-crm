import InputError from '@/components/input-error';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import { FormActions, FormCard, FormField } from '@/components/form-card';
import HeadingSmall from '@/components/heading-small';
import { Input } from '@/components/ui/input';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Definições da palavra-passe',
        href: '/settings/password',
    },
];

export default function Password() {
    const passwordInputRef = useRef<HTMLInputElement>(null);
    const currentPasswordInputRef = useRef<HTMLInputElement>(null);

    const { data, setData, errors, put, reset, processing, recentlySuccessful } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword: FormEventHandler = (e) => {
        e.preventDefault();

        put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => reset(),
            onError: (errors) => {
                if (errors.password) {
                    reset('password', 'password_confirmation');
                    passwordInputRef.current?.focus();
                }

                if (errors.current_password) {
                    reset('current_password');
                    currentPasswordInputRef.current?.focus();
                }
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Definições da palavra-passe" />

            <SettingsLayout>
                <FormCard className="space-y-5">
                    <HeadingSmall
                        title="Atualizar palavra-passe"
                        description="Use uma palavra-passe longa e aleatória para manter a sua conta segura"
                    />

                    <form onSubmit={updatePassword} className="space-y-5">
                        <FormField label="Palavra-passe atual" htmlFor="current_password">
                            <Input
                                id="current_password"
                                ref={currentPasswordInputRef}
                                value={data.current_password}
                                onChange={(e) => setData('current_password', e.target.value)}
                                type="password"
                                autoComplete="current-password"
                                placeholder="Palavra-passe atual"
                            />
                            <InputError message={errors.current_password} />
                        </FormField>

                        <FormField label="Nova palavra-passe" htmlFor="password">
                            <Input
                                id="password"
                                ref={passwordInputRef}
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                type="password"
                                autoComplete="new-password"
                                placeholder="Nova palavra-passe"
                            />
                            <InputError message={errors.password} />
                        </FormField>

                        <FormField label="Confirmar palavra-passe" htmlFor="password_confirmation">
                            <Input
                                id="password_confirmation"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                type="password"
                                autoComplete="new-password"
                                placeholder="Confirmar palavra-passe"
                            />
                            <InputError message={errors.password_confirmation} />
                        </FormField>

                        <FormActions submitLabel="Guardar palavra-passe" processing={processing}>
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
            </SettingsLayout>
        </AppLayout>
    );
}
