/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

/**
 * A part of the markup a script relies on: found by its selector and of the class expected.
 * Missing, it is a template changed without its script, and the error says which part it was.
 *
 *     const accept = required(dialog, '[data-confirm-accept]', HTMLButtonElement);
 */
export function required<E extends Element>(root: ParentNode, selector: string, type: {new (): E, prototype: E}): E {
    const found = root.querySelector(selector);

    if (!(found instanceof type)) {
        throw new Error(`The markup has no ${type.name} at ${selector}.`);
    }

    return found;
}

/**
 * Runs once the page is parsed and its deferred scripts are done, the translation of the date
 * picker (components/date-picker-locale.twig) among them.
 */
export function ready(start: () => void): void {
    if (document.readyState === 'complete') {
        start();
    } else {
        document.addEventListener('DOMContentLoaded', start, {once: true});
    }
}
