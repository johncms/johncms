import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

const find = selector => document.querySelector(selector);
const dialog = () => find('[data-avatar-cropper]');
const stage = () => find('[data-avatar-stage]');
// What was drawn last on a canvas: the square of the picture it took.
const drawn = canvas => canvas.drawn?.slice(1, 5);
const contexts = new WeakMap();
let picture = {width: 1200, height: 600};

/** Chooses a file, as the window of the system would. */
async function choose() {
    const input = find('[data-avatar-file]');
    Object.defineProperty(input, 'files', {configurable: true, value: [new File(['x'], 'photo.jpg')]});
    input.dispatchEvent(new Event('change'));
    await vi.waitFor(() => expect(dialog().classList.contains('show')).toBe(true));
}

beforeAll(async () => {
    vi.stubGlobal('requestAnimationFrame', callback => { callback(); return 0; });
    URL.createObjectURL = () => 'blob:picture';
    URL.revokeObjectURL = () => {};
    HTMLCanvasElement.prototype.getContext = function () {
        if (!contexts.has(this)) {
            contexts.set(this, {drawImage: (...args) => { this.drawn = args; }, translate() {}, rotate() {}});
        }
        return contexts.get(this);
    };
    HTMLCanvasElement.prototype.toBlob = function (callback, type) {
        callback(Object.assign(new Blob(['cut'], {type}), {}));
    };
    Object.defineProperty(HTMLImageElement.prototype, 'naturalWidth', {configurable: true, get: () => picture?.width ?? 0});
    Object.defineProperty(HTMLImageElement.prototype, 'naturalHeight', {configurable: true, get: () => picture?.height ?? 0});
    HTMLImageElement.prototype.decode = () => picture ? Promise.resolve() : Promise.reject(new Error('broken'));

    document.head.innerHTML = '<meta name="csrf-token" content="token">';
    document.body.innerHTML = `
        <div data-toasts></div>
        <img class="site-avatar" src="/old.png">
        <input id="status" value="typed">
        <img data-avatar-image src="/old.png">
        <a href="/profile/1/edit/avatar" data-avatar-upload>Upload</a>
        <button data-avatar-delete hidden>Delete</button>
        <div class="modal" tabindex="-1" data-avatar-cropper="/profile/1/edit/avatar" data-avatar-own data-error-open="Not a picture" data-error-upload="Not saved">
            <input type="file" data-avatar-file>
            <div class="modal-dialog"><div class="modal-content">
                <div data-avatar-stage tabindex="0"><canvas></canvas></div>
                <input type="range" min="0" max="100" value="0" data-avatar-zoom>
                <button data-avatar-rotate></button>
                <canvas data-avatar-preview="40"></canvas>
                <div data-avatar-error hidden></div>
                <button data-avatar-save></button>
            </div></div>
        </div>`;
    stage().getBoundingClientRect = () => ({left: 0, top: 0, width: 100, height: 100});
    stage().setPointerCapture = () => {};
    await import('../../themes/default/src/js/avatar-cropper.ts');
});

beforeEach(() => { picture = {width: 1200, height: 600}; });
afterEach(async () => {
    const { Modal } = await import('bootstrap');
    Modal.getInstance(dialog())?.hide();
    await vi.waitFor(() => expect(dialog().style.display).not.toBe('block'));
    find('[data-toasts]').replaceChildren();
});

const pointer = (type, id, clientX, clientY) => stage().dispatchEvent(Object.assign(new Event(type), {pointerId: id, pointerType: 'touch', button: 0, clientX, clientY}));
const preview = () => drawn(find('[data-avatar-preview]'));

describe('the dialog that crops an avatar', () => {
    it('asks for a file instead of following the link', () => {
        const click = vi.spyOn(find('[data-avatar-file]'), 'click').mockImplementation(() => {});
        const event = new MouseEvent('click', {bubbles: true, cancelable: true});
        find('[data-avatar-upload]').dispatchEvent(event);

        expect(event.defaultPrevented).toBe(true);
        expect(click).toHaveBeenCalledOnce();
    });

    it('opens on the middle of the picture and follows a finger', async () => {
        await choose();
        expect(preview()).toEqual([300, 0, 600, 600]);

        pointer('pointerdown', 1, 50, 50);
        pointer('pointermove', 1, 60, 50);
        pointer('pointerup', 1, 60, 50);
        pointer('pointermove', 1, 90, 50);

        expect(preview()).toEqual([240, 0, 600, 600]);
    });

    it('zooms by two fingers, by the wheel, by the slider and by the keys', async () => {
        await choose();
        pointer('pointerdown', 1, 40, 50);
        pointer('pointerdown', 2, 60, 50);
        pointer('pointermove', 2, 80, 50);
        pointer('pointerup', 1, 40, 50);
        pointer('pointerup', 2, 80, 50);
        expect(preview()[2]).toBeCloseTo(300);
        expect(Number(find('[data-avatar-zoom]').value)).toBeGreaterThan(0);

        const wheel = Object.assign(new Event('wheel', {cancelable: true}), {deltaY: -100, deltaMode: 0, clientX: 50, clientY: 50});
        stage().dispatchEvent(wheel);
        expect(wheel.defaultPrevented).toBe(true);
        expect(preview()[2]).toBeLessThan(300);

        find('[data-avatar-zoom]').value = '100';
        find('[data-avatar-zoom]').dispatchEvent(new Event('input'));
        expect(preview()[2]).toBeCloseTo(100);

        stage().dispatchEvent(new KeyboardEvent('keydown', {key: '-'}));
        expect(preview()[2]).toBeCloseTo(110);
        const before = preview()[0];
        stage().dispatchEvent(new KeyboardEvent('keydown', {key: 'ArrowLeft'}));
        expect(preview()[0]).toBeGreaterThan(before);
    });

    it('turns the picture together with the square', async () => {
        await choose();
        pointer('pointerdown', 1, 0, 0);
        pointer('pointermove', 1, 100, 0);
        pointer('pointerup', 1, 100, 0);
        expect(preview()).toEqual([0, 0, 600, 600]);

        find('[data-avatar-rotate]').click();

        expect(preview()).toEqual([0, 600, 600, 600]);
    });

    it('sends the square and shows the new avatar without leaving the page', async () => {
        const fetch = vi.fn(async () => ({json: async () => ({url: '/new.webp', message: 'Saved'})}));
        vi.stubGlobal('fetch', fetch);
        await choose();
        find('[data-avatar-save]').click();
        await vi.waitFor(() => expect(find('[data-avatar-image]').getAttribute('src')).toBe('/new.webp'));

        const [url, request] = fetch.mock.calls[0];
        expect(url).toBe('/profile/1/edit/avatar');
        expect(request.headers).toMatchObject({'X-CSRF-Token': 'token', 'X-Requested-With': 'XMLHttpRequest'});
        expect(request.body.get('imagefile').type).toBe('image/png');
        expect(find('.site-avatar').getAttribute('src')).toBe('/new.webp');
        expect(find('[data-avatar-delete]').hidden).toBe(false);
        expect(find('#status').value).toBe('typed');
        expect(find('[data-toasts]').textContent).toContain('Saved');
    });

    it('stays open with the reason when the avatar is not saved', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => ({json: async () => ({message: 'Too heavy'})})));
        await choose();
        find('[data-avatar-save]').click();
        await vi.waitFor(() => expect(find('[data-avatar-error]').textContent).toBe('Too heavy'));

        vi.stubGlobal('fetch', vi.fn(async () => { throw new TypeError('offline'); }));
        find('[data-avatar-save]').click();
        await vi.waitFor(() => expect(find('[data-avatar-error]').textContent).toBe('Not saved'));

        expect(find('[data-avatar-error]').hidden).toBe(false);
        expect(find('[data-avatar-save]').disabled).toBe(false);
        expect(dialog().classList.contains('show')).toBe(true);
    });

    it('says so when the file is not a picture', async () => {
        picture = null;
        const input = find('[data-avatar-file]');
        Object.defineProperty(input, 'files', {configurable: true, value: [new File(['x'], 'notes.txt')]});
        input.dispatchEvent(new Event('change'));

        await vi.waitFor(() => expect(find('[data-toasts]').textContent).toContain('Not a picture'));
        expect(dialog().classList.contains('show')).toBe(false);
    });
});
