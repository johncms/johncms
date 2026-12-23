/**
 * What the scripts of the theme find on window: the libraries src/js/bootstrap.ts publishes for the
 * scripts of the templates, and the captchas, which load from their own servers.
 */
import type { AxiosStatic } from 'axios';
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
        axios: AxiosStatic;
        flatpickr: typeof flatpickrFunction;
        Prism: PrismStatic;
        hcaptcha?: Captcha;
        smartCaptcha?: Captcha;
    }

    const axios: AxiosStatic;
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
}

export {};
