/**
 * The type of an element found by a selector, read from the selector: 'a[href]' is an
 * HTMLAnchorElement, 'details[data-site-popover]' an HTMLDetailsElement, 'input:checked' an
 * HTMLInputElement (typed-query-selector). A selector that names no tag — [data-…], .class — gives
 * an HTMLElement, where the library of TypeScript says Element: the scripts work on pages of HTML.
 *
 * A field found by an attribute alone is named where it is found:
 *
 *     const input = /** @type {HTMLInputElement} *\/ (form.querySelector('[data-search]'));
 */
import type { ParseSelector } from 'typed-query-selector/parser.js';

declare global {
    interface ParentNode {
        querySelector<S extends string>(selectors: S): ParseSelector<S, HTMLElement> | null;
        querySelectorAll<S extends string>(selectors: S): NodeListOf<ParseSelector<S, HTMLElement>>;
    }

    interface Element {
        closest<S extends string>(selectors: S): ParseSelector<S, HTMLElement> | null;
    }
}

export {};
