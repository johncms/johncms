<?php

/**
 * Deterministic checks of the translations. Reads the files, never writes them.
 *
 *     php .agents/scripts/check-po.php <locale|file.po>... [--terms]
 *
 * Errors (exit code 1): a .po missing next to its .pot, a string of the .pot the .po lacks, an
 * empty translation, a wrong number of plural forms, placeholders, tags or line breaks that differ
 * from the source.
 * Notices: fuzzy entries, strings the .pot no longer has and, with --terms, the same msgid
 * translated differently in several files. A different translation may be right in its context.
 */

declare(strict_types=1);

use Gettext\Loader\PoLoader;
use Gettext\Translation;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';

/**
 * The arguments of sprintf by their number, then the named placeholders.
 *
 * @return list<string>
 */
function placeholders(string $text): array
{
    preg_match_all(
        '/%%|%[a-zA-Z_]{2,}%|\{[a-zA-Z_]+\}|%(?:(\d+)\$)?[-+0]*\d*(?:\.\d+)?([bcdeEfFgGosuxX])/',
        $text,
        $matches,
        PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL
    );

    $found = [];
    $position = 0;
    foreach ($matches as $match) {
        if ($match[0] === '%%') {
            continue;
        }
        if ($match[2] === null) {
            $found[] = $match[0];
            continue;
        }
        $number = $match[1] ?? (string) ++$position;
        $found[] = '%' . $number . '$' . $match[2];
    }
    sort($found);

    return $found;
}

/**
 * sprintf counts the plain placeholders apart from the numbered ones, so mixing them repeats a value.
 */
function mixesNumbering(string $text): bool
{
    $text = str_replace('%%', '', $text);

    return preg_match('/%\d+\$/', $text) === 1
        && preg_match('/%[-+0]*\d*(?:\.\d+)?[bcdeEfFgGosuxX](?![a-zA-Z_]*%)/', $text) === 1;
}

/**
 * The names of the tags and the addresses of the links; `<br>` and `<br />` are the same tag.
 *
 * @return list<string>
 */
function tags(string $text): array
{
    preg_match_all('~<(/?[a-z][a-z0-9]*)\b([^>]*)>~i', $text, $matches, PREG_SET_ORDER);

    $found = [];
    foreach ($matches as $match) {
        $href = preg_match('~\bhref\s*=\s*(["\'])(.*?)\1~i', $match[2], $link) === 1 ? ' ' . $link[2] : '';
        $found[] = '<' . strtolower($match[1]) . $href . '>';
    }
    sort($found);

    return $found;
}

/**
 * @return list<string>
 */
function checkTranslation(Translation $entry, int $pluralForms): array
{
    $forms = [(string) $entry->getTranslation()];
    $sources = [$entry->getOriginal()];
    $plural = $entry->getPlural();

    if ($plural !== null) {
        $forms = [...$forms, ...$entry->getPluralTranslations()];
        $sources[] = $plural;
    }

    if (in_array('', array_map(trim(...), $forms), true)) {
        return ['empty translation'];
    }

    $problems = [];
    if ($plural !== null && count($forms) !== $pluralForms) {
        $problems[] = sprintf('%d plural forms, the header declares %d', count($forms), $pluralForms);
    }

    foreach ($forms as $index => $form) {
        $name = $plural === null ? 'msgstr' : "msgstr[$index]";
        if (mixesNumbering($form)) {
            $problems[] = "$name mixes numbered and plain placeholders";
        } elseif (! in_array(placeholders($form), array_map(placeholders(...), $sources), true)) {
            $problems[] = "$name has other placeholders than the source";
        }
        if (! in_array(tags($form), array_map(tags(...), $sources), true)) {
            $problems[] = "$name has other tags than the source";
        }
        // A text cut after its first line has fewer line breaks than the source.
        if (! in_array(substr_count($form, "\n"), array_map(static fn(string $source): int => substr_count($source, "\n"), $sources), true)) {
            $problems[] = "$name has another number of line breaks than the source, the text may be cut";
        }
    }

    return $problems;
}

/**
 * @return array<string, Translation>
 */
function entries(string $file): array
{
    $entries = [];
    foreach ((new PoLoader())->loadFile($file) as $entry) {
        if ($entry->getOriginal() !== '' && ! $entry->isDisabled()) {
            $entries[$entry->getId()] = $entry;
        }
    }

    return $entries;
}

/**
 * The plural entries written with a bare msgstr. The loader of the site reads them, but they are not
 * PO: Crowdin refuses the whole file on upload.
 *
 * @return list<string> the msgid of each such entry
 */
function barePluralStrings(string $file): array
{
    $found = [];
    $msgid = '';
    $plural = false;
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^msgid "(.*)"$/', $line, $match) === 1) {
            $msgid = $match[1];
            $plural = false;
        } elseif (str_starts_with($line, 'msgid_plural ')) {
            $plural = true;
        } elseif ($plural && str_starts_with($line, 'msgstr ')) {
            $found[] = stripcslashes($msgid);
            $plural = false;
        }
    }

    return $found;
}

/**
 * One line of the report per finding, however long the text is.
 */
function excerpt(string $text): string
{
    return mb_strimwidth((string) preg_replace('/\s+/u', ' ', $text), 0, 120, '…');
}

$arguments = array_slice($argv, 1);
$withTerms = in_array('--terms', $arguments, true);
$targets = array_values(array_diff($arguments, ['--terms']));

if ($targets === []) {
    fwrite(STDERR, "Usage: php .agents/scripts/check-po.php <locale|file.po>... [--terms]\n");
    exit(2);
}

$templates = [
    ...(glob($root . '/system/locale/*.pot') ?: []),
    ...(glob($root . '/modules/*/*/locale/*.pot') ?: []),
    ...(glob($root . '/public/install/locale/*.pot') ?: []),
];

// Each file to check, with its template.
$files = [];
$locales = [];
foreach ($targets as $target) {
    if (! str_ends_with($target, '.po')) {
        if (! is_file("$root/system/locale/$target.ini")) {
            fwrite(STDERR, "The language \"$target\" is not installed: system/locale/$target.ini does not exist.\n");
            exit(2);
        }
        foreach ($templates as $template) {
            $files[dirname($template) . "/$target.po"] = $template;
        }
        $locales[$target] = true;
        continue;
    }

    $file = realpath($target) ?: realpath("$root/$target");
    $template = $file === false ? null : (glob(dirname($file) . '/*.pot')[0] ?? null);
    if ($file === false || $template === null) {
        fwrite(STDERR, "\"$target\" does not exist or has no .pot next to it.\n");
        exit(2);
    }
    $files[$file] = $template;
    $locales[basename($file, '.po')] = true;
}

$errors = 0;
$notices = 0;
$checked = [];

foreach ($files as $file => $template) {
    $path = substr($file, strlen($root) + 1);
    if (! is_file($file)) {
        echo "ERROR $path: the file is missing\n";
        $errors++;
        continue;
    }

    $source = entries($template);
    $entries = entries($file);
    $header = (string) (new PoLoader())->loadFile($file)->getHeaders()->get('Plural-Forms');
    $pluralForms = preg_match('/nplurals\s*=\s*(\d+)/', $header, $match) === 1 ? (int) $match[1] : 0;

    foreach (barePluralStrings($file) as $msgid) {
        echo "ERROR $path: a plural entry needs msgstr[0], not msgstr: " . excerpt($msgid) . "\n";
        $errors++;
    }

    foreach (array_diff_key($source, $entries) as $entry) {
        echo "ERROR $path: missing from the file: " . excerpt($entry->getOriginal()) . "\n";
        $errors++;
    }

    foreach ($entries as $id => $entry) {
        $checked[basename($file, '.po')][$entry->getOriginal()] = true;
        foreach (checkTranslation($entry, $pluralForms) as $problem) {
            echo "ERROR $path: $problem: " . excerpt($entry->getOriginal()) . "\n";
            $errors++;
        }
        if ($entry->getFlags()->has('fuzzy')) {
            echo "NOTICE $path: fuzzy: " . excerpt($entry->getOriginal()) . "\n";
            $notices++;
        }
        if (! isset($source[$id])) {
            echo "NOTICE $path: no longer in the .pot: " . excerpt($entry->getOriginal()) . "\n";
            $notices++;
        }
    }
}

if ($withTerms) {
    foreach (array_keys($locales) as $locale) {
        $variants = [];
        foreach ($templates as $template) {
            $file = dirname($template) . "/$locale.po";
            foreach (is_file($file) ? entries($file) : [] as $entry) {
                $translation = rtrim((string) $entry->getTranslation(), '.');
                if ($translation !== '' && isset($checked[$locale][$entry->getOriginal()])) {
                    $variants[$entry->getOriginal()][$translation][] = basename($template, '.pot');
                }
            }
        }
        foreach ($variants as $original => $translations) {
            if (count($translations) < 2) {
                continue;
            }
            echo "NOTICE $locale: translated differently: " . excerpt($original) . "\n";
            foreach ($translations as $translation => $domains) {
                echo '    ' . excerpt($translation) . ' (' . implode(', ', $domains) . ")\n";
            }
            $notices++;
        }
    }
}

printf("Checked files: %d, errors: %d, notices: %d\n", count($files), $errors, $notices);
exit($errors === 0 ? 0 : 1);
