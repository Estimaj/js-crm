// @vitest-environment jsdom
import { postJson } from '@/lib/post-json';
import { act, renderHook } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi, type Mock } from 'vitest';
import { useDuplicateClientCheck, type DuplicateField, type DuplicateFlags } from './use-duplicate-client-check';

vi.mock('@/lib/post-json', () => ({ postJson: vi.fn() }));

type Values = Record<DuplicateField, string>;

interface Props {
    values: Values;
    excludeClientId: number | null;
}

const post = postJson as unknown as Mock<(url: string, body: unknown) => Promise<DuplicateFlags>>;

// A request the test answers by hand, so a reply can come back late or out of order.
interface InFlight {
    body: Record<string, unknown>;
    resolve: (reply: Partial<DuplicateFlags>) => Promise<void>;
    reject: () => Promise<void>;
}

let inFlight: InFlight[];

function render(initial: Props) {
    return renderHook((props: Props) => useDuplicateClientCheck(props), { initialProps: initial });
}

const empty: Values = { name: '', phone: '' };

describe('useDuplicateClientCheck', () => {
    beforeEach(() => {
        inFlight = [];
        post.mockReset();
        post.mockImplementation(
            (_url, body) =>
                new Promise<DuplicateFlags>((resolve, reject) => {
                    inFlight.push({
                        body: body as Record<string, unknown>,
                        resolve: (reply) =>
                            act(async () => {
                                resolve({ name: false, phone: false, ...reply });
                                await Promise.resolve();
                            }),
                        reject: () =>
                            act(async () => {
                                reject(new Error('offline'));
                                await Promise.resolve();
                            }),
                    });
                }),
        );
    });

    it('never sends a blank value', () => {
        const { result } = render({ values: empty, excludeClientId: null });

        act(() => result.current.leftField('name', ''));
        act(() => result.current.leftField('phone', '   '));
        act(() => result.current.markChanged('name'));
        act(() => result.current.leftField('name', ''));

        expect(post).not.toHaveBeenCalled();
    });

    it('never checks on focus or while typing, only when a field is left', () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'M', phone: '' }, excludeClientId: null });
        act(() => result.current.markChanged('name'));
        rerender({ values: { name: 'Ma', phone: '' }, excludeClientId: null });
        act(() => result.current.markChanged('name'));

        expect(post).not.toHaveBeenCalled();

        act(() => result.current.leftField('name', 'Ma'));

        expect(post).toHaveBeenCalledTimes(1);
    });

    it('does not check when the form opens or when a field is left unchanged', () => {
        const { result } = render({ values: { name: 'Maria', phone: '912345678' }, excludeClientId: null });

        expect(post).not.toHaveBeenCalled();

        act(() => result.current.leftField('name', 'Maria'));

        expect(post).not.toHaveBeenCalled();
    });

    it('sends a changed value when its field is left, and shows the reply as a warning', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.markChanged('name'));
        act(() => result.current.leftField('name', 'Maria'));

        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0][0]).toBe('/clients/duplicate-check');
        expect(inFlight[0].body).toMatchObject({ name: 'Maria' });
        expect(result.current.flags).toEqual({ name: false, phone: false });

        await inFlight[0].resolve({ name: true });

        expect(result.current.flags).toEqual({ name: true, phone: false });
    });

    it('shows no warning when the reply says the value is not a duplicate', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].resolve({ name: false });

        expect(result.current.flags.name).toBe(false);
    });

    it('clears a warning when staff type in the field again', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].resolve({ name: true });
        expect(result.current.flags.name).toBe(true);

        act(() => result.current.markChanged('name'));

        expect(result.current.flags.name).toBe(false);
    });

    it('shows the reply of a matching check again without a new request', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].resolve({ name: true });

        act(() => result.current.markChanged('name'));
        expect(result.current.flags.name).toBe(false);

        act(() => result.current.leftField('name', 'Maria'));

        expect(post).toHaveBeenCalledTimes(1);
        expect(result.current.flags.name).toBe(true);
    });

    it('does not send a value again whose check found no duplicate', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].resolve({ name: false });

        act(() => result.current.markChanged('name'));
        act(() => result.current.leftField('name', 'Maria'));

        expect(post).toHaveBeenCalledTimes(1);
        expect(result.current.flags.name).toBe(false);
    });

    it('sends a value with no reply again only after a change', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].reject();

        // Left again with no change since the failed check: not sent.
        act(() => result.current.leftField('name', 'Maria'));
        expect(post).toHaveBeenCalledTimes(1);

        // Changed and left with the same value: sent again.
        act(() => result.current.markChanged('name'));
        act(() => result.current.leftField('name', 'Maria'));
        expect(post).toHaveBeenCalledTimes(2);
    });

    it('does not send a value still in flight again until staff change it', () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        act(() => result.current.leftField('name', 'Maria'));

        expect(post).toHaveBeenCalledTimes(1);
    });

    it('does not show a reply for a value the field no longer holds', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));

        // Staff keep typing before the reply comes back.
        act(() => result.current.markChanged('name'));
        rerender({ values: { name: 'Mariana', phone: '' }, excludeClientId: null });

        await inFlight[0].resolve({ name: true });

        expect(result.current.flags.name).toBe(false);
    });

    it('drops the reply of an older check when a newer one was sent', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));

        act(() => result.current.markChanged('name'));
        rerender({ values: { name: 'Mariana', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Mariana'));

        // The newer reply arrives first, then the older one.
        await inFlight[1].resolve({ name: false });
        await inFlight[0].resolve({ name: true });

        expect(result.current.flags.name).toBe(false);
    });

    it('sets the baseline with resetTo, clears the warnings and does not check unchanged values', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '912345678' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        act(() => result.current.leftField('phone', '912345678'));
        await inFlight[0].resolve({ name: true });
        await inFlight[1].resolve({ phone: true });
        expect(result.current.flags).toEqual({ name: true, phone: true });

        // The form sets new values itself, for example a search filling the new-Client fields.
        const next: Values = { name: 'Joana', phone: '961111111' };
        rerender({ values: next, excludeClientId: null });
        act(() => result.current.resetTo(next));

        expect(result.current.flags).toEqual({ name: false, phone: false });

        act(() => result.current.leftField('name', 'Joana'));
        act(() => result.current.leftField('phone', '961111111'));

        expect(post).toHaveBeenCalledTimes(2);
    });

    it('checks a value set by resetTo once staff change the field and leave it', () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });
        const next: Values = { name: 'Joana', phone: '' };

        rerender({ values: next, excludeClientId: null });
        act(() => result.current.resetTo(next));
        act(() => result.current.markChanged('name'));
        act(() => result.current.leftField('name', 'Joana'));

        expect(post).toHaveBeenCalledTimes(1);
        expect(inFlight[0].body).toMatchObject({ name: 'Joana' });
    });

    it('drops a reply still on its way for an earlier value when resetTo sets a different value', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));

        // The form fills in another value, for example a search result, before the reply comes.
        const next: Values = { name: 'Joana', phone: '' };
        rerender({ values: next, excludeClientId: null });
        act(() => result.current.resetTo(next));

        await inFlight[0].resolve({ name: true });

        expect(result.current.flags).toEqual({ name: false, phone: false });
    });

    it('drops a reply still on its way when resetTo sets the same value back', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));

        // The form clears the field, then sets the same value back before the reply comes.
        const same: Values = { name: 'Maria', phone: '' };
        act(() => result.current.resetTo(same));

        await inFlight[0].resolve({ name: true });

        expect(result.current.flags.name).toBe(false);
    });

    it('shows nothing and blocks nothing when a check fails', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '912345678' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        await inFlight[0].reject();

        expect(result.current.flags).toEqual({ name: false, phone: false });

        // Another field is still checked and shown.
        act(() => result.current.leftField('phone', '912345678'));
        await inFlight[1].resolve({ phone: true });

        expect(result.current.flags).toEqual({ name: false, phone: true });
    });

    it('sends exclude_client_id with every check', () => {
        const { result, rerender } = render({ values: empty, excludeClientId: 7 });

        rerender({ values: { name: 'Maria', phone: '912345678' }, excludeClientId: 7 });
        act(() => result.current.leftField('name', 'Maria'));
        act(() => result.current.leftField('phone', '912345678'));

        expect(inFlight[0].body).toEqual({ name: 'Maria', exclude_client_id: 7 });
        expect(inFlight[1].body).toEqual({ phone: '912345678', exclude_client_id: 7 });
    });

    it('sends a null exclude_client_id on a new Client', () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));

        expect(inFlight[0].body).toEqual({ name: 'Maria', exclude_client_id: null });
    });

    it('lets each reply set only the warning of its own field', async () => {
        const { result, rerender } = render({ values: empty, excludeClientId: null });

        rerender({ values: { name: 'Maria', phone: '912345678' }, excludeClientId: null });
        act(() => result.current.leftField('name', 'Maria'));
        act(() => result.current.leftField('phone', '912345678'));

        // The reply to the name check also carries phone: true, which must be ignored.
        await inFlight[0].resolve({ name: false, phone: true });
        expect(result.current.flags).toEqual({ name: false, phone: false });

        await inFlight[1].resolve({ name: true, phone: false });
        expect(result.current.flags).toEqual({ name: false, phone: false });
    });
});
