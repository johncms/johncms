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
