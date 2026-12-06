/**
 * What the scripts of the theme find on window: the libraries src/js/bootstrap.js publishes for the
 * scripts of the templates, and the captchas, which load from their own servers.
 */
import type jQueryStatic from 'jquery';
import type { AxiosStatic } from 'axios';
import type { LoDashStatic } from 'lodash';
import type flatpickrFunction from 'flatpickr';

interface Captcha {
    reset(widget?: unknown): void;
}

declare global {
    /** What the scripts ask of Prism (src/js/prism.js), loaded in manual mode. */
    interface PrismStatic {
        manual?: boolean;
        highlightAll(): void;
        highlightAllUnder(container: ParentNode): void;
    }

    interface Window {
        $: typeof jQueryStatic;
        jQuery: typeof jQueryStatic;
        axios: AxiosStatic;
        _: LoDashStatic;
        flatpickr: typeof flatpickrFunction;
        Prism: PrismStatic;
        hcaptcha?: Captcha;
        smartCaptcha?: Captcha;
    }

    const $: typeof jQueryStatic;
    const jQuery: typeof jQueryStatic;
    const axios: AxiosStatic;
    const _: LoDashStatic;
    const flatpickr: typeof flatpickrFunction;
    const Prism: PrismStatic;

    /** What a live list (src/js/live-list.ts) tells the page once its regions are in place. */
    interface LiveListUpdate {
        form: HTMLFormElement | null;
    }

    interface DocumentEventMap {
        'live-list:update': CustomEvent<LiveListUpdate>;
    }

    interface HTMLElementEventMap {
        'live-list:update': CustomEvent<LiveListUpdate>;
    }

    interface JQuery {
        magnificPopup(options?: object | string, ...args: unknown[]): JQuery;
    }
}

export {};
