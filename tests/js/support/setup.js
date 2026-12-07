import * as PropertySymbol from 'happy-dom/lib/PropertySymbol.js';

/**
 * Where happy-dom does not behave as a browser does, made to, before any script of a test runs.
 */

// A form sent without a button: a browser gives the submit event no submitter, happy-dom the form
// itself. Corrected first thing, while the event goes down from the window.
window.addEventListener('submit', event => {
    if (event.submitter === event.target) {
        Object.defineProperty(event, 'submitter', {value: null});
    }
}, true);

// A form that matches the selector itself: happy-dom gives back the object behind the form, not the
// form a script holds, so a WeakMap or a comparison by the form misses it.
const closest = Element.prototype.closest;
Element.prototype.closest = function (selectors) {
    const found = closest.call(this, selectors);

    return found?.[PropertySymbol.proxy] ?? found;
};

// A radio checked unchecks the others of its group, but happy-dom forgets to drop what it cached
// of them: a query for ":checked" made before still finds the one unchecked. Their caches are
// dropped when a radio is checked, by a script or by a click (which sets it past the property).
function forgetGroup(radio) {
    if (radio.type !== 'radio' || !radio.name || !radio.checked) return;
    const root = radio.form ?? radio.getRootNode();
    for (const other of root.querySelectorAll(`input[type="radio"][name="${CSS.escape(radio.name)}"]`)) {
        other[PropertySymbol.clearCache]();
    }
}

const checked = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'checked');
Object.defineProperty(HTMLInputElement.prototype, 'checked', {
    ...checked,
    set(value) {
        checked.set.call(this, value);
        forgetGroup(this);
    },
});
window.addEventListener('click', event => {
    if (event.target instanceof HTMLInputElement) forgetGroup(event.target);
}, true);
