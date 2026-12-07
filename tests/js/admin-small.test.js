import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';

// The small helpers of the panel that act on the whole page: copying a field, the menu of
// languages, the row of tabs and the search and the custom values of a filter.

let writeText;

function click(element, options = {}) {
    const event = new MouseEvent('click', {bubbles: true, cancelable: true, button: 0, ...options});
    element.dispatchEvent(event);

    return event;
}

beforeAll(async () => {
    history.replaceState({from: 'test'}, '', '/admin/users?page=2&setlng=ru');
    document.body.innerHTML = `
        <input id="token" value="secret-token"><button type="button" data-copy="#token"><span>Copy</span></button>
        <a href="?setlng=en" data-language-link="en">English</a>
        <ul class="nav-tabs" id="tabs"><li><a class="nav-link">One</a></li><li><a class="nav-link active">Two</a></li></ul>
        <ul class="nav-tabs" id="short"><li><a class="nav-link active">Only</a></li></ul>
        <section id="region"></section>
        <div class="dropdown" id="filter">
            <button data-bs-toggle="dropdown">Author</button>
            <ul class="dropdown-menu">
                <li><input type="search" data-filter-search></li>
                <li><a class="dropdown-item" href="?author=1">Maria</a></li>
                <li><a class="dropdown-item" href="?author=2">Mark</a></li>
                <li><a class="dropdown-item" href="?author=3">Alex</a></li>
                <li>
                    <div data-filter-custom data-action="/admin/users" data-hidden='{"sort":"name","page":"1"}'>
                        <input id="from" data-filter-field="from" value="">
                        <input id="to" data-filter-field="to" value="">
                        <button type="button" data-filter-apply>Apply</button>
                    </div>
                </li>
            </ul>
        </div>`;

    // The row of tabs is wider than its place, the active one past its edge.
    const tabs = document.getElementById('tabs');
    Object.defineProperties(tabs, {scrollWidth: {value: 600}, clientWidth: {value: 300}});
    tabs.getBoundingClientRect = () => ({left: 0, width: 300});
    tabs.querySelector('.active').getBoundingClientRect = () => ({left: 450, width: 100});
    // This one fits its place.
    const short = document.getElementById('short');
    Object.defineProperties(short, {scrollWidth: {value: 300}, clientWidth: {value: 300}});
    short.getBoundingClientRect = () => ({left: 0, width: 300});
    short.querySelector('.active').getBoundingClientRect = () => ({left: 200, width: 100});

    await import('../../themes/default/src/admin/js/copy-button.js');
    await import('../../themes/default/src/admin/js/language-menu.js');
    await import('../../themes/default/src/admin/js/tabs.js');
    await import('../../themes/default/src/admin/js/filter-dropdown.js');
});

beforeEach(() => {
    writeText = vi.fn(async () => {});
    Object.defineProperty(navigator, 'clipboard', {configurable: true, value: {writeText}});
});

describe('a button to copy a field', () => {
    it('does nothing where the browser has no clipboard', () => {
        Object.defineProperty(navigator, 'clipboard', {configurable: true, value: undefined});
        const errors = [];
        const caught = event => errors.push(event.error);
        window.addEventListener('error', caught);

        document.querySelector('[data-copy]').click();

        window.removeEventListener('error', caught);
        expect(errors).toEqual([]);
        expect(document.querySelector('[data-copy]').classList.contains('is-copied')).toBe(false);
    });

    it('copies its value, and says so for a while', async () => {
        vi.useFakeTimers();
        const button = document.querySelector('[data-copy]');

        button.querySelector('span').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(writeText).toHaveBeenCalledWith('secret-token');
        expect(button.classList.contains('is-copied')).toBe(true);
        await vi.advanceTimersByTimeAsync(1500);
        expect(button.classList.contains('is-copied')).toBe(false);
        vi.useRealTimers();
    });
});

describe('the menu of languages', () => {
    it('leaves no trace of the language just chosen in the address', () => {
        expect(location.href).toBe('https://site.test/admin/users?page=2');
        expect(history.state).toEqual({from: 'test'});
    });

    it('opens the same page in the language chosen', () => {
        const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});

        expect(click(document.querySelector('[data-language-link]')).defaultPrevented).toBe(true);
        expect(assign).toHaveBeenCalledWith('https://site.test/admin/users?page=2&setlng=en');
    });

    it('leaves a click with a modifier to the browser', () => {
        const assign = vi.spyOn(window.location, 'assign').mockImplementation(() => {});
        const link = document.querySelector('[data-language-link]');
        // Kept from following the link, which happy-dom would load.
        link.addEventListener('click', event => event.preventDefault(), {once: true});

        click(link, {ctrlKey: true});

        expect(assign).not.toHaveBeenCalled();
    });
});

describe('a row of tabs wider than its place', () => {
    it('is scrolled to show the active tab in its middle', () => {
        expect(document.getElementById('tabs').scrollLeft).toBe(350);
    });

    it('is left alone when it fits', () => {
        expect(document.getElementById('short').scrollLeft).toBe(0);
    });

    it('is scrolled as well when a live list brings it', () => {
        const region = document.getElementById('region');
        region.innerHTML = '<ul class="nav-tabs"><li><a class="nav-link active">New</a></li></ul>';
        const tabs = region.firstElementChild;
        Object.defineProperties(tabs, {scrollWidth: {value: 600}, clientWidth: {value: 300}});
        tabs.getBoundingClientRect = () => ({left: 0, width: 300});
        tabs.querySelector('.active').getBoundingClientRect = () => ({left: 300, width: 100});

        region.dispatchEvent(new CustomEvent('live-list:update', {bubbles: true, detail: {form: null}}));

        expect(tabs.scrollLeft).toBe(200);
    });
});

describe('a filter', () => {
    const search = () => document.querySelector('[data-filter-search]');
    const shown = () => [...document.querySelectorAll('.dropdown-item')].filter(item => !item.closest('li').hidden).map(item => item.textContent);

    function type(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }

    it('keeps the options whose name holds what is searched', () => {
        type(search(), ' MA');
        expect(shown()).toEqual(['Maria', 'Mark']);

        type(search(), '');
        expect(shown()).toHaveLength(3);
    });

    it('puts the caret in its search as it opens', () => {
        document.querySelector('[data-bs-toggle]').dispatchEvent(new Event('shown.bs.dropdown', {bubbles: true}));

        expect(document.activeElement).toBe(search());
    });

    it('opens the list with the values typed in, on its button or on Enter', () => {
        const opened = [];
        document.addEventListener('click', event => {
            if (event.target instanceof HTMLAnchorElement && event.target.hidden) {
                opened.push(event.target.href);
                event.preventDefault();
            }
        });
        document.getElementById('from').value = '10';

        document.querySelector('[data-filter-apply]').click();
        const enter = new KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true});
        document.getElementById('to').value = '20';
        document.getElementById('to').dispatchEvent(enter);

        expect(opened).toEqual([
            'https://site.test/admin/users?sort=name&page=1&from=10',
            'https://site.test/admin/users?sort=name&page=1&from=10&to=20',
        ]);
        expect(enter.defaultPrevented).toBe(true);
        expect(document.querySelector('[data-filter-custom] a')).toBeNull();

        document.getElementById('to').dispatchEvent(new KeyboardEvent('keydown', {key: '5', bubbles: true, cancelable: true}));
        expect(opened).toHaveLength(2);
    });

    it('keeps the keys typed in its fields from the dropdown', () => {
        const reached = vi.fn();
        document.getElementById('filter').addEventListener('keydown', reached);

        document.getElementById('from').dispatchEvent(new KeyboardEvent('keydown', {key: 'ArrowDown', bubbles: true}));

        expect(reached).not.toHaveBeenCalled();
    });
});
