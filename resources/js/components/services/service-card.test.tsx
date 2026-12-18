// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ServiceCard, type ServiceRow } from './service-card';

// The card's links come from Inertia. A plain anchor stands in, so no page or router is needed.
vi.mock('@inertiajs/react', () => ({
    Link: ({ children, ...props }: React.ComponentProps<'a'>) => <a {...props}>{children}</a>,
}));

afterEach(cleanup);

const service: ServiceRow = {
    id: 3,
    name: 'Corte',
    category_name: 'Cabelo',
    category_background: '#f4d6cc',
    category_text: '#5a2d1f',
    duration: '45 min',
    price: '25,00 €',
    cost: '5,00 €',
    margin_percent: 80,
    uses_colour_formula: false,
};

function renderCard(overrides: Partial<ServiceRow> = {}, error?: string) {
    render(<ServiceCard service={{ ...service, ...overrides }} onArchive={() => undefined} error={error} />);
}

const band = () => screen.getByTestId('service-band');

describe('ServiceCard band', () => {
    it("takes its category's background and text colours", () => {
        renderCard();

        expect(band().style.backgroundColor).toBe('rgb(244, 214, 204)');
        expect(band().style.color).toBe('rgb(90, 45, 31)');
    });

    it("gives the menu button the band's text colour by not setting one of its own", () => {
        renderCard();

        const menu = screen.getByRole('button', { name: 'Ações de Corte' });

        expect(band().contains(menu)).toBe(true);
        expect(menu.style.color).toBe('');
    });

    it("opens the band's menu with Editar and Arquivar", () => {
        renderCard();

        // Radix opens its menu on a pointer down. The items render in a portal, so the trigger is what sits in the band.
        fireEvent.pointerDown(screen.getByRole('button', { name: 'Ações de Corte' }), { button: 0, ctrlKey: false });

        expect(screen.getByRole('menuitem', { name: 'Editar' })).toBeTruthy();
        expect(screen.getByRole('menuitem', { name: 'Arquivar' })).toBeTruthy();
    });
});

describe('ServiceCard colour formula droplet', () => {
    it('shows a droplet named "Fórmula de cor" in the band for a service with a colour formula', () => {
        renderCard({ uses_colour_formula: true });

        const droplet = screen.getByRole('img', { name: 'Fórmula de cor' });

        expect(band().contains(droplet)).toBe(true);
    });

    it('has no visible "Fórmula de cor" text label', () => {
        renderCard({ uses_colour_formula: true });

        expect(screen.queryByText('Fórmula de cor')).toBeNull();
    });

    it('shows no droplet on a service without a colour formula', () => {
        renderCard({ uses_colour_formula: false });

        expect(screen.queryByRole('img', { name: 'Fórmula de cor' })).toBeNull();
        expect(band().style.backgroundColor).toBe('rgb(244, 214, 204)');
    });
});

describe('ServiceCard category name', () => {
    it('sits above the service name', () => {
        renderCard();

        const category = screen.getByText('Cabelo');
        const name = screen.getByRole('heading', { name: 'Corte' });

        expect(category.compareDocumentPosition(name) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
    });

    it("is styled as the card's other small labels", () => {
        renderCard();

        expect(screen.getByText('Cabelo').className).toContain('text-[11px]');
        expect(screen.getByText('Cabelo').className).toContain('uppercase');
    });
});

describe('ServiceCard figures', () => {
    it('shows duration, price, cost and margin', () => {
        renderCard();

        expect(screen.getByText('45 min')).toBeTruthy();
        expect(screen.getByText('25,00 €')).toBeTruthy();
        expect(screen.getByText('Custo 5,00 €')).toBeTruthy();
        expect(screen.getByText('80%')).toBeTruthy();
    });

    it('leaves the margin out when there is none', () => {
        renderCard({ margin_percent: null });

        expect(screen.queryByText(/Margem/)).toBeNull();
    });
});
