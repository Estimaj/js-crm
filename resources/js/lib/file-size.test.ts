import { describe, expect, it } from 'vitest';
import { formatSize } from './file-size';

describe('formatSize', () => {
    it('shows bytes under 1024 as B', () => {
        expect(formatSize(0)).toBe('0 B');
        expect(formatSize(1023)).toBe('1023 B');
    });

    it('shows KB with one decimal and a comma', () => {
        expect(formatSize(1024)).toBe('1,0 KB');
        expect(formatSize(1536)).toBe('1,5 KB');
    });

    it('stays in KB at the last value before promotion', () => {
        expect(formatSize(1048524)).toBe('1023,9 KB');
    });

    it('promotes to MB once the KB value would round up to 1024,0', () => {
        expect(formatSize(1048525)).toBe('1,0 MB');
        expect(formatSize(1048575)).toBe('1,0 MB');
        expect(formatSize(1048576)).toBe('1,0 MB');
    });

    it('shows the 10 MB upload cap as MB', () => {
        expect(formatSize(10485760)).toBe('10,0 MB');
    });
});
