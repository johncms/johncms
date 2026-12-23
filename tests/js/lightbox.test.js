import { afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest';

/** A gallery of a post (components/message.twig): links to the pictures around their thumbnails. */
const gallery = (id, pictures) => `
    <div class="image-gallery" id="${id}">
        ${pictures.map(({href, title = '', source = ''}) => `
            <a class="gallery-item" href="${href}"${title ? ` title="${title}"` : ''}${source ? ` data-source="${source}"` : ''}>
                <img src="${href}.thumb" alt="Thumbnail">
            </a>`).join('')}
    </div>`;

const part = name => document.querySelector(`[data-lightbox-${name}]`);
const dialog = () => document.querySelector('[data-lightbox]');
const picture = () => part('stage').querySelector('img');
const shown = () => new URL(picture().src).pathname;
const item = index => document.querySelectorAll('#post .gallery-item')[index];

function press(key, options = {}) {
    const event = new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...options});
    dialog().dispatchEvent(event);

    return event;
}

function swipe(x, y = 0, fingers = 1) {
    const point = (clientX, clientY) => ({clientX, clientY});
    dialog().dispatchEvent(Object.assign(new Event('touchstart'), {touches: Array(fingers).fill(point(200, 200))}));
    dialog().dispatchEvent(Object.assign(new Event('touchend'), {changedTouches: [point(200 + x, 200 + y)]}));
}

beforeAll(async () => {
    // The dialog of components/lightbox.twig.
    document.body.innerHTML = gallery('post', [
        {href: '/a.png', title: 'Sea & <b>sky</b>', source: '/a-full.png'},
        {href: '/b.png', source: 'javascript:alert(1)', title: 'Script'},
        {href: '/c.png', source: 'https://[broken', title: 'Broken'},
        {href: '/d.png', source: '/d-full.png'},
    ]) + `<div id="comments"></div>
        <dialog data-lightbox>
            <div data-lightbox-stage></div>
            <span data-lightbox-loading hidden></span>
            <p data-lightbox-error hidden>No picture</p>
            <div data-lightbox-caption>
                <span data-lightbox-title></span>
                <a data-lightbox-download hidden>Original</a>
                <span data-lightbox-counter hidden></span>
            </div>
            <button type="button" data-lightbox-prev hidden></button>
            <button type="button" data-lightbox-next hidden></button>
            <button type="button" data-lightbox-close></button>
        </dialog>`;
    await import('../../themes/default/src/js/lightbox.ts');
});

beforeEach(() => {
    document.documentElement.dir = 'ltr';
});

afterEach(() => {
    if (dialog().open) dialog().close();
});

describe('a gallery', () => {
    it('opens a picture with the others of it, the title taken as text', () => {
        item(0).click();

        expect(dialog().open).toBe(true);
        expect(shown()).toBe('/a.png');
        expect(part('counter').textContent).toBe('1 / 4');
        expect(part('title').textContent).toBe('Sea & <b>sky</b>');
        expect(part('title').children).toHaveLength(0);
        expect(part('prev').hidden || part('next').hidden || part('counter').hidden).toBe(false);
    });

    it('offers the original of a picture that has one', () => {
        item(0).click();

        expect(part('download').hidden).toBe(false);
        expect(part('download').href).toBe('https://site.test/a-full.png');
    });

    it('offers no original at an address that is not of the web, or no address at all', () => {
        item(1).click();
        expect(part('download').hidden).toBe(true);
        expect(part('download').getAttribute('href')).toBe('');

        part('next').click();
        expect(part('title').textContent).toBe('Broken');
        expect(part('download').hidden).toBe(true);
    });

    it('leads on by its buttons and by a click on the picture, round and round', () => {
        item(0).click();
        part('prev').click();
        expect(shown()).toBe('/d.png');

        picture().click();
        expect(shown()).toBe('/a.png');
    });

    it('leads on by the arrows, turned round where the text runs from the right', () => {
        item(0).click();
        expect(press('ArrowRight').defaultPrevented).toBe(true);
        expect(shown()).toBe('/b.png');
        press('ArrowLeft');
        press('ArrowRight', {altKey: true});
        press('Enter');
        expect(shown()).toBe('/a.png');

        document.documentElement.dir = 'rtl';
        press('ArrowLeft');
        expect(shown()).toBe('/b.png');
    });

    it('leads on by a swipe, not by a tap, a scroll or two fingers', () => {
        item(0).click();
        swipe(-20);
        swipe(-80, 100);
        swipe(-100, 0, 2);
        expect(shown()).toBe('/a.png');

        swipe(-100);
        expect(shown()).toBe('/b.png');
        swipe(100);
        expect(shown()).toBe('/a.png');

        document.documentElement.dir = 'rtl';
        swipe(100);
        expect(shown()).toBe('/b.png');
    });
});

describe('the loading of a picture', () => {
    it('is shown until the picture comes, or turns out not to', () => {
        item(0).click();
        expect([part('loading').hidden, part('error').hidden]).toEqual([false, true]);

        picture().dispatchEvent(new Event('load'));
        expect([part('loading').hidden, part('error').hidden]).toEqual([true, true]);

        part('next').click();
        picture().dispatchEvent(new Event('error'));
        expect([part('loading').hidden, part('error').hidden, picture().hidden]).toEqual([true, false, true]);

        part('next').click();
        expect([part('loading').hidden, part('error').hidden]).toEqual([false, true]);
    });

    it('takes no notice of a picture already left', () => {
        item(0).click();
        const left = picture();
        part('next').click();

        left.dispatchEvent(new Event('error'));

        expect([part('loading').hidden, part('error').hidden]).toEqual([false, true]);
    });
});

describe('a picture on its own', () => {
    beforeEach(() => {
        // It comes with a live list, after the script has run.
        document.getElementById('comments').innerHTML = '<a class="image-preview" href="/f.png" title="Alone" data-source="/f-full.png"><img src="/f.png" alt=""></a>';
        document.querySelector('.image-preview img').click();
    });

    it('opens without the way to another', () => {
        expect(shown()).toBe('/f.png');
        expect(part('prev').hidden && part('next').hidden && part('counter').hidden).toBe(true);

        press('ArrowRight');
        swipe(-100);
        expect(shown()).toBe('/f.png');
    });

    it('closes by a click on it', () => {
        picture().click();

        expect(dialog().open).toBe(false);
    });
});

describe('the dialog', () => {
    it('closes by its button and by a click beside the picture, not on the caption', () => {
        item(0).click();
        part('title').click();
        expect(dialog().open).toBe(true);

        part('stage').click();
        expect(dialog().open).toBe(false);
        expect(picture()).toBeNull();

        item(0).click();
        part('close').click();
        expect(dialog().open).toBe(false);
    });

    it('leaves the link alone when it is opened in a tab of its own', () => {
        const event = new MouseEvent('click', {bubbles: true, cancelable: true, ctrlKey: true});
        document.addEventListener('click', stop => stop.preventDefault(), {once: true});

        item(0).dispatchEvent(event);

        expect(dialog().open).toBe(false);
    });
});
