import { defineConfig } from 'vitest/config';

/**
 * The tests of the scripts of the themes (tests/js), apart from the build: they need none of its
 * plugins, and the Laravel one would ask for the entry points of every theme.
 *
 * Each file runs in a page of its own (happy-dom), at an address of the site, so a script that
 * looks itself up on the page as it loads finds the markup the test put there first.
 */
export default defineConfig({
    test: {
        include: ['tests/js/**/*.test.js'],
        environment: 'happy-dom',
        setupFiles: ['tests/js/support/setup.js'],
        environmentOptions: {
            happyDOM: {
                url: 'https://site.test/',
            },
        },
        restoreMocks: true,
    },
});
