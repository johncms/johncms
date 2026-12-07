import { vi } from 'vitest';

/**
 * Stands in for the server: fetch answers with what the handler returns for the request, and every
 * request is kept, so a test can look at what a script sent.
 *
 *     const server = fakeServer(request => request.url.endsWith('/reactions') ? json({reactions: []}) : html('<div>'));
 *     … server.requests[0].body.get('reaction')
 *
 * The handler gets {url, method, headers, body}: the address made absolute, the headers as a Headers
 * object, and the body as it was given (FormData, URLSearchParams). An answer is made with html(),
 * json() or empty(); a handler that throws stands for a network that failed.
 */
export function fakeServer(handler) {
    const server = {requests: [], handler};

    vi.stubGlobal('fetch', vi.fn(async (input, init = {}) => {
        const request = {
            url: new URL(String(input), location.href).href,
            method: (init.method ?? 'GET').toUpperCase(),
            headers: new Headers(init.headers),
            body: init.body ?? null,
        };
        server.requests.push(request);

        const signal = init.signal;
        const aborted = () => new DOMException('The request was aborted.', 'AbortError');
        if (signal?.aborted) {
            throw aborted();
        }

        // As a browser does, a request stopped on its way rejects at once, whatever comes later.
        const answer = await (signal
            ? Promise.race([
                server.handler(request),
                new Promise((resolve, reject) => signal.addEventListener('abort', () => reject(aborted()), {once: true})),
            ])
            : server.handler(request));

        return answer.response(request);
    }));

    return server;
}

function answer(status, body, contentType, {url = null, headers = {}} = {}) {
    return {
        response(request) {
            const final = url === null ? request.url : new URL(url, location.href).href;

            return {
                ok: status >= 200 && status < 300,
                status,
                url: final,
                redirected: final !== request.url,
                headers: new Headers({'Content-Type': contentType, ...headers}),
                text: async () => body,
                json: async () => JSON.parse(body),
            };
        },
    };
}

/** An HTML answer; url is where the server sent the request on to, when it redirected it. */
export function html(body, {status = 200, url = null, headers = {}} = {}) {
    return answer(status, body, 'text/html', {url, headers});
}

export function json(data, {status = 200} = {}) {
    return answer(status, JSON.stringify(data), 'application/json');
}

export function empty(status = 204) {
    return answer(status, '', 'text/plain');
}

/** Lets the promises a script started settle: the answers, then what it does with them. */
export function settle() {
    return new Promise(resolve => setTimeout(resolve, 0));
}
