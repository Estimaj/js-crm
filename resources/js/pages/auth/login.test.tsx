// @vitest-environment jsdom
import { router } from '@inertiajs/react';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import Login from './login';

// The layout reads the app name from the Inertia page, and Head needs the Inertia app. Both are stood in for, and
// the form itself stays the real one.
vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    Head: () => null,
    usePage: () => ({ props: { name: 'js-crm' } }),
}));

// jsdom has no ResizeObserver, which the Radix checkbox uses to size its hidden input inside a form.
class ResizeObserverStub {
    observe() {}
    unobserve() {}
    disconnect() {}
}

// The form posts through Inertia's router. Its requests go to this spy and never reach the network.
const post = vi.spyOn(router, 'post').mockImplementation(() => undefined);

beforeEach(() => {
    post.mockClear();
    vi.stubGlobal('route', (name: string) => `/${name}`);
    vi.stubGlobal('ResizeObserver', ResizeObserverStub);
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

const remember = () => screen.getByRole('checkbox', { name: 'Lembrar-me' });

function logIn() {
    fireEvent.change(screen.getByLabelText('Endereço de email'), { target: { value: 'ana@example.com' } });
    fireEvent.change(screen.getByLabelText('Palavra-passe'), { target: { value: 'password' } });
    fireEvent.click(screen.getByRole('button', { name: 'Iniciar sessão' }));
}

// What the form last asked the router to post.
function posted() {
    expect(post).toHaveBeenCalledTimes(1);

    const [url, data] = post.mock.calls[0];

    return { url, data };
}

describe('Login "Lembrar-me"', () => {
    it('posts remember as true when ticked', () => {
        render(<Login canResetPassword={false} />);

        fireEvent.click(remember());
        logIn();

        expect(remember().getAttribute('aria-checked')).toBe('true');
        expect(posted()).toEqual({ url: '/login', data: { email: 'ana@example.com', password: 'password', remember: true } });
    });

    it('posts remember as false when left alone', () => {
        render(<Login canResetPassword={false} />);

        logIn();

        expect(posted().data).toMatchObject({ remember: false });
    });

    it('posts remember as false when ticked and unticked again', () => {
        render(<Login canResetPassword={false} />);

        fireEvent.click(remember());
        fireEvent.click(remember());
        logIn();

        expect(remember().getAttribute('aria-checked')).toBe('false');
        expect(posted().data).toMatchObject({ remember: false });
    });
});
