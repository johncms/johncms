import { beforeAll, describe, expect, it } from 'vitest';

/** The field as the old templates of Bootstrap 4 draw it, with its label next to it. */
const field = id => `
    <div class="custom-file">
        <input type="file" class="custom-file-input" id="${id}">
        <label class="custom-file-label" for="${id}">Choose a file</label>
    </div>`;

function choose(input, ...files) {
    const transfer = new DataTransfer();
    files.forEach(file => transfer.items.add(file));
    input.files = transfer.files;
    input.dispatchEvent(new Event('change', {bubbles: true}));
}

beforeAll(async () => {
    document.body.innerHTML = field('first') + '<div class="custom-file"><input type="file" id="plain"><label class="custom-file-label">Plain</label></div>';
    await import('../../themes/default/src/js/file-input.ts');
});

describe('the label of a file field', () => {
    it('names the file chosen, as text', () => {
        choose(document.getElementById('first'), new File(['x'], '<b>photo</b>.png'));

        const label = document.querySelector('label[for="first"]');
        expect(label.textContent).toBe('<b>photo</b>.png');
        expect(label.childElementCount).toBe(0);
        expect(label.classList.contains('selected')).toBe(true);
    });

    it('does so for a field that came after the page', () => {
        document.body.insertAdjacentHTML('beforeend', field('later'));

        choose(document.getElementById('later'), new File(['x'], 'later.txt'));

        expect(document.querySelector('label[for="later"]').textContent).toBe('later.txt');
    });

    it('is left alone for a field of another kind', () => {
        choose(document.getElementById('plain'), new File(['x'], 'plain.txt'));

        expect(document.getElementById('plain').nextElementSibling.textContent).toBe('Plain');
    });
});
