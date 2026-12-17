import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

/**
 * The `source:` of the English pages of docs/: the git hash of the text of the Russian page the
 * translation was made from. It is the hash of the content, not of a commit, so it is known
 * before the commit and goes into the same one as the translation.
 *
 *   npm run docs:source -- docs/en/modules/permissions.md   set it after updating a translation
 *   npm run docs:check                                     check every English page
 *
 * The check does not ask a translation to be up to date: a page made from an older text of the
 * Russian one is allowed, and the documentation site puts a banner on it. It fails on what is a
 * mistake: a page with no source, with no Russian page, or naming a text the Russian page never had.
 */

const LENGTH = 10;
const root = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const docs = join(root, 'docs');

/** The hash git gives the file as a blob: the same as `git hash-object`, without git */
function blobHash(file) {
    const content = readFileSync(file);

    return createHash('sha1')
        .update(`blob ${content.length}\0`)
        .update(content)
        .digest('hex')
        .slice(0, LENGTH);
}

function originalOf(page) {
    return join(docs, relative(join(docs, 'en'), page));
}

function sourceOf(text) {
    return text.match(/^---\r?\n[\s\S]*?^source:\s*['"]?([0-9a-f]{7,40})['"]?\s*$/m)?.[1] ?? null;
}

/** Whether git knows the hash as a blob: a text of the page that was committed once */
function isKnownBlob(hash) {
    try {
        return execFileSync('git', ['cat-file', '-t', hash], { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] }).trim() === 'blob';
    } catch {
        return false;
    }
}

function setSource(argument) {
    const page = resolve(argument);
    const original = originalOf(page);
    if (!page.startsWith(join(docs, 'en') + '/') || !existsSync(page)) {
        throw new Error(`${argument}: not an English page of docs/en/`);
    }
    if (!existsSync(original)) {
        throw new Error(`${argument}: there is no Russian page ${relative(root, original)}`);
    }

    const text = readFileSync(page, 'utf8');
    const line = `source: ${blobHash(original)}`;
    const updated = sourceOf(text) !== null
        ? text.replace(/^(---\r?\n[\s\S]*?^)source:.*$/m, `$1${line}`)
        : text.startsWith('---\n')
            ? text.replace(/^---\n/, `---\n${line}\n`)
            : `---\n${line}\n---\n\n${text}`;

    writeFileSync(page, updated);
    console.log(`${relative(root, page)}: ${line}`);
}

function check() {
    const pages = readdirSync(join(docs, 'en'), { recursive: true, encoding: 'utf8' })
        .filter((file) => file.endsWith('.md') && !/(^|[\\/])SUMMARY\.md$/.test(file))
        .map((file) => join(docs, 'en', file));
    const problems = [];

    for (const page of pages) {
        const name = relative(root, page);
        const original = originalOf(page);
        const source = sourceOf(readFileSync(page, 'utf8'));

        if (!existsSync(original)) {
            problems.push(`${name}: there is no Russian page ${relative(root, original)}`);
        } else if (source === null) {
            problems.push(`${name}: no source: in the front matter`);
        } else if (!blobHash(original).startsWith(source) && !isKnownBlob(source)) {
            problems.push(`${name}: source ${source} is no text git knows: not the hash of a version of ${relative(root, original)}`);
        }
    }

    if (problems.length > 0) {
        console.error(`${problems.join('\n')}\n\nSet the source with: npm run docs:source -- <English page>`);
        process.exit(1);
    }
}

try {
    const pages = process.argv.slice(2);
    pages.length === 0 ? check() : pages.forEach(setSource);
} catch (error) {
    console.error(error.message);
    process.exit(1);
}
