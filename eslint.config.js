import js from '@eslint/js';
import vue from 'eslint-plugin-vue';
import globals from 'globals';
import tseslint from 'typescript-eslint';

/**
 * The rules for the scripts of the themes, their tests and the build configuration.
 *
 * Only what points at a mistake: an unused variable, a name that is not defined, code that cannot
 * run. Formatting is left to the editor, as the codebase has two styles of indentation in it.
 */
// An argument kept for the signature of a callback, or a value read in a destructuring to leave it
// out of the rest, is fine when its name says so.
const UNUSED = {
    args: 'after-used',
    argsIgnorePattern: '^_',
    ignoreRestSiblings: true,
    caughtErrors: 'none',
};

export default [
    {
        ignores: [
            'node_modules/',
            'vendor/',
            'public/',
            'data/',
            'docs/',
            // Local tooling of the agents, not part of the site.
            '.claude/',
            // Third-party code, kept as it was downloaded.
            'themes/*/src/js/jquery.magnific-popup.js',
            'themes/*/src/js/prism.js',
        ],
    },
    js.configs.recommended,
    ...vue.configs['flat/essential'],
    {
        files: ['themes/**/*.{js,ts,vue}'],
        languageOptions: {
            globals: {
                ...globals.browser,
                // Published by src/js/bootstrap.ts for the scripts of the templates.
                $: 'readonly',
                jQuery: 'readonly',
                axios: 'readonly',
                _: 'readonly',
                Prism: 'readonly',
                flatpickr: 'readonly',
            },
        },
    },
    {
        files: ['*.config.js', 'themes/*/src/admin/icons/*.js', '.agents/scripts/*.mjs'],
        languageOptions: {
            globals: globals.node,
        },
    },
    {
        // A page of happy-dom inside Node: the globals of both.
        files: ['tests/js/**/*.js'],
        languageOptions: {
            globals: {...globals.browser, ...globals.node},
        },
    },
    // The scripts moved to TypeScript: its parser, and the rules of typescript-eslint in place of
    // those the compiler already checks (an undefined name, for one).
    ...tseslint.configs.recommended.map(config => ({...config, files: ['**/*.ts']})),
    {
        files: ['**/*.ts'],
        rules: {
            'no-unused-vars': 'off',
            '@typescript-eslint/no-unused-vars': ['error', UNUSED],
        },
    },
    {
        files: ['**/*.{js,vue}'],
        rules: {
            'no-unused-vars': ['error', UNUSED],
        },
    },
];
