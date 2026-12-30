import { beforeAll, beforeEach, expect, it, vi } from 'vitest';

const calm = {matches: false};
const over = (element, relatedTarget = null) => element.dispatchEvent(new MouseEvent('pointerover', {bubbles: true, relatedTarget}));
const out = (element, relatedTarget = null) => element.dispatchEvent(new MouseEvent('pointerout', {bubbles: true, relatedTarget}));
const address = () => document.querySelector('img').getAttribute('src');

beforeAll(async () => {
    vi.stubGlobal('matchMedia', () => calm);
    await import('../../themes/default/src/js/smiley-motion.ts');
});

beforeEach(() => {
    calm.matches = false;
    document.body.innerHTML = '<label><span>:cat:</span><img src="/still.webp" data-motion="/cat.webp"></label>';
});

it('moves the smiley of the tile under the pointer, and stops it after', () => {
    const [label, code] = [document.querySelector('label'), document.querySelector('span')];
    over(code);
    expect(address()).toBe('/cat.webp');

    out(code, label);
    expect(address()).toBe('/cat.webp');

    out(label);
    expect(new URL(address(), location.href).pathname).toBe('/still.webp');
});

it('leaves it still for those who asked for less motion', () => {
    calm.matches = true;
    over(document.querySelector('label'));
    expect(address()).toBe('/still.webp');
});
