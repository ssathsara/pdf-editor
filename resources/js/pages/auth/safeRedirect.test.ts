import { describe, expect, it } from 'vitest';
import { safeRedirect } from './LoginPage';

describe('safeRedirect (open-redirect protection)', () => {
    it('allows in-app paths and share links', () => {
        expect(safeRedirect('/app/documents/01abc')).toBe('/app/documents/01abc');
        expect(safeRedirect('/s/AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-')).toBe('/s/AbCdEfGhIjKlMnOpQrStUvWxYz0123456789_-');
    });

    it.each(['https://evil.example', '//evil.example/app/', '/\\evil.example', '/app', '/s/short', '/s/abc/../../x', 'javascript:alert(1)', null])('rejects %s', (target) => {
        expect(safeRedirect(target)).toBe('/app/dashboard');
    });
});
