import { afterEach, beforeAll, describe, expect, it } from 'vitest';

// The lightbox is Magnific Popup itself, as the site loads it: the test opens pictures in it and
// reads what it shows. Its zoom takes 300 ms each way.
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const ZOOM = 350;

/** A gallery of a post (components/message.twig): links to the pictures around their thumbnails. */
const gallery = (id, pictures) => `
    <div class="image-gallery" id="${id}">
        ${pictures.map(({href, title = '', source = ''}) => `
            <a class="gallery-item" href="${href}"${title ? ` title="${title}"` : ''}${source ? ` data-source="${source}"` : ''}>
                <img src="${href}.thumb" alt="">
            </a>`).join('')}
    </div>`;

/** The pictures the lightbox set up a gallery for, counted by the gallery. */
const setUps = new Map();

const wrap = () => document.querySelector('.mfp-wrap');
const title = () => document.querySelector('.mfp-title')?.innerHTML;

async function open(link) {
    link.click();
    await wait(ZOOM);
}

beforeAll(async () => {
    Object.assign(document.body.dataset, {
        lightboxDownload: 'Original',
        lightboxLoading: '<i>Wait</i>',
        lightboxError: 'No picture',
    });
    document.body.innerHTML = gallery('post', [
        {href: '/a.png', title: 'Sea & <b>sky</b>', source: '/a-full.png'},
        {href: '/b.png', source: 'javascript:alert(1)', title: 'Script'},
        {href: '/c.png', source: 'https://[broken', title: 'Broken'},
        {href: '/d.png', source: '/d-full.png'},
    ]) + '<div id="comments"></div>';

    await import('../../themes/default/src/js/globals.js');
    await import('../../themes/default/src/js/jquery.magnific-popup.js');
    const plugin = window.$.fn.magnificPopup;
    window.$.fn.magnificPopup = function (...args) {
        if (this[0]?.id) setUps.set(this[0].id, (setUps.get(this[0].id) ?? 0) + 1);

        return plugin.apply(this, args);
    };
    await import('../../themes/default/src/js/lightbox.ts');
    await wait(0);
});

afterEach(async () => {
    if (wrap()) {
        window.$.magnificPopup.close();
        await wait(ZOOM);
    }
});

describe('a gallery', () => {
    const item = index => document.querySelectorAll('#post .gallery-item')[index];

    it('opens a picture with the others of it, the title taken as text', async () => {
        await open(item(0));

        expect(document.querySelector('.mfp-img').getAttribute('src')).toBe('/a.png');
        expect(document.querySelector('.mfp-counter').textContent).toBe('1 of 4');
        expect(title()).toContain('Sea &amp; &lt;b&gt;sky&lt;/b&gt;');
    });

    it('offers the original of a picture that has one, opened apart', async () => {
        await open(item(0));

        const link = document.querySelector('.mfp-title a');
        expect(title()).toMatch(/sky&lt;\/b&gt; · <a /);
        expect(link.getAttribute('href')).toBe('https://site.test/a-full.png');
        expect([link.target, link.rel, link.textContent]).toEqual(['_blank', 'noopener', 'Original']);
    });

    it('offers no original at an address that is not of the web, or no address at all', async () => {
        await open(item(1));
        expect(title()).toBe('Script');

        document.querySelector('.mfp-arrow-right').click();
        await wait(0);
        expect(title()).toBe('Broken');
    });

    it('shows the link to the original alone when the picture has no title', async () => {
        await open(item(3));

        expect(title()).toMatch(/^<a /);
    });

    it('says, in the words of the site, that it loads a picture and that it could not', async () => {
        await open(item(0));

        expect(document.querySelector('.mfp-preloader').textContent).toBe('<i>Wait</i>');

        document.querySelector('.mfp-img').dispatchEvent(new Event('error'));
        await wait(0);
        expect(document.querySelector('.mfp-preloader').textContent).toBe('No picture');
    });
});

describe('the pictures a live list brings', () => {
    it('open in a gallery of their own, the galleries already there set up no second time', async () => {
        const comments = document.getElementById('comments');
        comments.innerHTML = gallery('comment', [{href: '/e.png', title: 'New'}]);

        comments.dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));
        comments.dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));

        expect(setUps.get('post')).toBe(1);
        expect(setUps.get('comment')).toBe(1);
        await open(comments.querySelector('.gallery-item'));
        expect(title()).toBe('New');
    });

    it('opens a single picture of a text, one that came after the page as well', async () => {
        document.getElementById('comments').innerHTML = '<a class="image-preview" href="/f.png" title="Alone" data-source="/f-full.png"><img src="/f.png" alt=""></a>';

        await open(document.querySelector('.image-preview'));

        expect(document.querySelector('.mfp-img').getAttribute('src')).toBe('/f.png');
        expect(document.querySelector('.mfp-counter')?.textContent ?? '').toBe('');
        expect(document.querySelector('.mfp-title a').getAttribute('href')).toBe('https://site.test/f-full.png');
    });
});
