import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

// The thumbnails asked for ahead are recorded rather than loaded.
const preloaded = vi.hoisted(() => []);

/** A file field holding the given files, as a choice or a drop leaves it. */
function filesOf(...files) {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));

    return transfer.files;
}

const photo = () => new File(['png'], 'sea.png', {type: 'image/png'});
const archive = () => new File(['zip'], 'photos.zip', {type: 'application/zip'});

let assign;

const scene = () => document.querySelector('[data-album-navigation]');
const passwordBlock = () => document.querySelector('[data-album-password]');
const drop = () => document.querySelector('[data-album-drop]');
const zone = () => document.querySelector('[data-album-drop-zone]');
const fileInput = () => drop().querySelector('input[type="file"]');
const preview = () => zone().querySelector('img[data-album-upload-preview]');
const fileName = () => zone().querySelector('[data-album-drop-name]');

function press(key, {target = document.body, ...options} = {}) {
    const event = new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...options});
    target.dispatchEvent(event);

    return event;
}

let objects = 0;

beforeAll(async () => {
    vi.stubGlobal('Image', class {
        set src(value) {
            preloaded.push(value);
        }
    });

    // A page of a photo (show-one.twig) with the forms of the album and of an upload under it.
    document.body.innerHTML = `
        <div data-album-navigation>
            <a href="/album/1/photo/4" rel="prev" data-album-preload="/thumbs/4.jpg">Previous</a>
            <img src="/photos/5.jpg" alt="" data-album-image>
            <a href="/album/1/photo/6" rel="next" data-album-preload="/thumbs/6.jpg">Next</a>
            <a href="/album/1" data-album-preload="">Album</a>
        </div>
        <input type="text" id="search">
        <form data-album-access-form>
            <label><input type="radio" name="access" value="1" checked> Everyone</label>
            <label><input type="radio" name="access" value="2"> With a password</label>
            <div data-album-password><input type="password" name="password"></div>
        </form>
        <form data-album-upload>
            <div class="site-album-drop" data-album-drop>
                <input type="file" id="file" name="file">
                <label for="file" data-album-drop-zone hidden>
                    <img alt="" data-album-upload-preview hidden>
                    <span data-album-drop-name hidden></span>
                </label>
            </div>
        </form>`;
    await import('../../themes/default/src/js/album-gallery.js');
});

beforeEach(() => {
    // Made again for every test: the configuration restores the spies after each one.
    assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
    vi.spyOn(URL, 'createObjectURL').mockImplementation(() => `blob:photo-${++objects}`);
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
    document.documentElement.dir = 'ltr';
    document.querySelector('.mfp-wrap')?.remove();
});

describe('a photo', () => {
    it('asks for the thumbnails of the photos before and after it ahead', () => {
        expect(preloaded).toEqual(['/thumbs/4.jpg', '/thumbs/6.jpg']);
    });

    it('goes to the next and the previous one with the arrows', () => {
        expect(press('ArrowRight').defaultPrevented).toBe(true);
        expect(assign).toHaveBeenLastCalledWith('https://site.test/album/1/photo/6');

        press('ArrowLeft');
        expect(assign).toHaveBeenLastCalledWith('https://site.test/album/1/photo/4');
    });

    it('turns the arrows round in a language written from the right', () => {
        document.documentElement.dir = 'rtl';

        press('ArrowRight');

        expect(assign).toHaveBeenLastCalledWith('https://site.test/album/1/photo/4');
    });

    it('leaves the arrows to a field, to a key with a modifier and to the open lightbox', () => {
        press('ArrowRight', {target: document.getElementById('search')});
        press('ArrowRight', {altKey: true});
        press('ArrowRight', {shiftKey: true});
        document.body.insertAdjacentHTML('beforeend', '<div class="mfp-wrap"></div>');
        press('ArrowRight');

        expect(assign).not.toHaveBeenCalled();
    });

    it('does nothing with the other keys', () => {
        expect(press('Enter').defaultPrevented).toBe(false);
        expect(assign).not.toHaveBeenCalled();
    });

    it('is hidden when its picture could not be loaded, rather than shown broken', () => {
        // One that came after the page: those already broken were hidden as the script loaded.
        scene().insertAdjacentHTML('beforeend', '<img alt="" data-album-image>');
        const image = scene().lastElementChild;
        expect(image.hidden).toBe(false);

        image.dispatchEvent(new Event('error'));

        expect(image.hidden).toBe(true);
    });
});

describe('the access to an album', () => {
    // A click, as a visitor makes the choice: it checks the radio, unchecks the others and
    // sends the change.
    const choose = value => document.querySelector(`input[name="access"][value="${value}"]`).click();

    it('asks for no password unless the album is closed by one', () => {
        expect(passwordBlock().hidden).toBe(true);
        expect(passwordBlock().querySelector('input').disabled).toBe(true);
    });

    it('asks for the password once it is chosen, and not after', () => {
        choose(2);
        expect(passwordBlock().hidden).toBe(false);
        expect(passwordBlock().querySelector('input').disabled).toBe(false);

        choose(1);
        expect(passwordBlock().hidden).toBe(true);
    });
});

describe('the file of an upload', () => {
    const choose = (...files) => {
        fileInput().files = filesOf(...files);
        fileInput().dispatchEvent(new Event('change'));
    };

    it('turns the field into an area to drop a photo on', () => {
        expect(drop().classList.contains('site-album-drop--enhanced')).toBe(true);
        expect(zone().hidden).toBe(false);
    });

    it('shows the photo chosen and its name', () => {
        choose(photo());

        expect(preview().hidden).toBe(false);
        expect(preview().getAttribute('src')).toMatch(/^blob:photo-/);
        expect(fileName().textContent).toBe('sea.png');
        expect(zone().classList.contains('site-album-drop__zone--filled')).toBe(true);
    });

    it('shows the name alone of a file that is not a picture, and lets the previous picture go', () => {
        choose(photo());
        const previous = preview().getAttribute('src');

        choose(archive());

        expect(URL.revokeObjectURL).toHaveBeenCalledWith(previous);
        expect(preview().hidden).toBe(true);
        expect(preview().hasAttribute('src')).toBe(false);
        expect(fileName().textContent).toBe('photos.zip');
    });

    it('is empty again when the choice is undone', () => {
        choose(photo());

        choose();

        expect(zone().classList.contains('site-album-drop__zone--filled')).toBe(false);
        expect(fileName().hidden).toBe(true);
    });

    it('takes a photo dropped on the area', () => {
        zone().dispatchEvent(new Event('dragover', {cancelable: true}));
        expect(zone().classList.contains('site-album-drop__zone--over')).toBe(true);

        const event = new Event('drop', {cancelable: true});
        event.dataTransfer = {files: filesOf(photo())};
        zone().dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(zone().classList.contains('site-album-drop__zone--over')).toBe(false);
        expect(fileInput().files[0].name).toBe('sea.png');
        expect(fileName().textContent).toBe('sea.png');
    });

    it('lets the area go when the file is dragged away', () => {
        zone().dispatchEvent(new Event('dragover', {cancelable: true}));

        zone().dispatchEvent(new Event('dragleave'));

        expect(zone().classList.contains('site-album-drop__zone--over')).toBe(false);
    });
});
