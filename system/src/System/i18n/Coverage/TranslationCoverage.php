<?php

declare(strict_types=1);

namespace Johncms\System\i18n\Coverage;

use Gettext\Loader\PoLoader;
use Gettext\Translation;
use Gettext\Translations;
use Johncms\Cache\CacheInterface;
use Johncms\Modules\ModuleRepositoryInterface;
use Johncms\System\i18n\ScanDomain;
use Johncms\System\i18n\ScanDomainResolver;

/**
 * How much of the interface is translated: the strings of the templates (.pot) that have a
 * translation in the .po of a language.
 *
 * The template decides what there is to translate, so a string the code no longer has does not
 * count, and one the scanner has not collected yet (i18n:scan) is not seen.
 *
 * Reading every dictionary takes seconds, so the count of a file is kept with the fingerprint of
 * the file and of its template, and only what has changed since is read again.
 */
final readonly class TranslationCoverage
{
    /** The language the strings are written in: there is nothing to translate into it. */
    public const string SOURCE_LOCALE = 'en';

    private const string CACHE_KEY = 'i18n_coverage';

    public function __construct(
        private ScanDomainResolver $domains,
        private ModuleRepositoryInterface $modules,
        private CacheInterface $cache,
        private string $rootPath = ROOT_PATH,
    ) {
    }

    /**
     * @param list<string> $locales
     *
     * @return array<string, LocaleCoverageDTO> By locale.
     */
    public function forLocales(array $locales): array
    {
        /** @var array<string, array{0: string, 1: int}> $cached The fingerprint and the count of each file. */
        $cached = (array) $this->cache->get(self::CACHE_KEY, []);
        $counts = $cached;
        $names = $this->moduleNames();
        $byLocale = array_fill_keys($locales, []);

        foreach ($this->domains() as $domain) {
            $template = null;
            $templatePath = $this->templatePath($domain);
            $templatePrint = $this->fingerprint($templatePath);

            if ($templatePrint !== null && ($counts[$templatePath][0] ?? null) !== $templatePrint) {
                $template = $this->load($templatePath);
                $counts[$templatePath] = [$templatePrint, count($this->strings($template))];
            }

            foreach ($locales as $locale) {
                $path = $this->dictionaryPath($domain, $locale);
                $print = $this->fingerprint($path);

                if ($print !== null && $templatePrint !== null) {
                    $print .= '|' . $templatePrint;

                    if (($counts[$path][0] ?? null) !== $print) {
                        $template ??= $this->load($templatePath);
                        $strings = $this->strings($template);
                        $counts[$path] = [$print, count($strings) - count($this->untranslated($strings, $this->load($path)))];
                    }
                }

                $byLocale[$locale][] = new DomainCoverageDTO(
                    domain: $domain->name,
                    moduleName: $names[$domain->name] ?? null,
                    total: $templatePrint === null ? null : $counts[$templatePath][1],
                    translated: $print === null || $templatePrint === null ? 0 : $counts[$path][1],
                    hasFile: $print !== null,
                );
            }
        }

        if ($counts !== $cached) {
            $this->cache->set(self::CACHE_KEY, $counts);
        }

        $coverage = [];
        foreach ($byLocale as $locale => $domains) {
            usort($domains, $this->leastTranslatedFirst(...));
            $coverage[$locale] = new LocaleCoverageDTO((string) $locale, $domains);
        }

        return $coverage;
    }

    public function forLocale(string $locale): LocaleCoverageDTO
    {
        return $this->forLocales([$locale])[$locale];
    }

    /**
     * The strings of a domain a language has no translation of, in the order of the template.
     *
     * @return list<MissingTranslationDTO>
     */
    public function missing(string $locale, string $domainName): array
    {
        $domain = array_find($this->domains(), static fn (ScanDomain $domain): bool => $domain->name === $domainName);

        if ($domain === null || ! is_file($this->templatePath($domain))) {
            return [];
        }

        $path = $this->dictionaryPath($domain, $locale);
        $dictionary = is_file($path) ? $this->load($path) : Translations::create($domainName);
        $missing = [];

        foreach ($this->untranslated($this->strings($this->load($this->templatePath($domain))), $dictionary) as $string) {
            $references = [];
            foreach ($string->getReferences() as $file => $lines) {
                foreach ($lines === [] ? [null] : $lines as $line) {
                    $references[] = $line === null ? (string) $file : $file . ':' . $line;
                }
            }

            $missing[] = new MissingTranslationDTO(
                original: $string->getOriginal(),
                plural: $string->getPlural(),
                context: $string->getContext(),
                references: $references,
            );
        }

        return $missing;
    }

    /**
     * The domains of the core and of every module on the disk, the ones Composer put into vendor/
     * included. The installer is left out once its directory is deleted.
     *
     * @return list<ScanDomain>
     */
    private function domains(): array
    {
        return array_values(
            array_filter(
                $this->domains->resolve(array_keys($this->modules->all())),
                fn (ScanDomain $domain): bool => is_dir($this->rootPath . $domain->target),
            )
        );
    }

    /**
     * @return array<string, string> The names of the modules by their domain.
     */
    private function moduleNames(): array
    {
        $names = [];
        foreach ($this->modules->all() as $manifest) {
            $names[$manifest->alias] = $manifest->name;
        }

        return $names;
    }

    /**
     * @return list<Translation>
     */
    private function strings(Translations $template): array
    {
        return array_values(
            array_filter(
                $template->getTranslations(),
                static fn (Translation $string): bool => $string->getOriginal() !== '' && ! $string->isDisabled(),
            )
        );
    }

    /**
     * @param list<Translation> $strings
     *
     * @return list<Translation>
     */
    private function untranslated(array $strings, Translations $dictionary): array
    {
        // Without the header of the plural forms the site falls back to two of them.
        $forms = $dictionary->getHeaders()->getPluralForm()[0] ?? 2;

        return array_values(
            array_filter(
                $strings,
                static function (Translation $string) use ($dictionary, $forms): bool {
                    $translation = $dictionary->find($string->getContext(), $string->getOriginal());

                    if ($translation === null || $translation->isDisabled() || (string) $translation->getTranslation() === '') {
                        return true;
                    }

                    if ((string) $string->getPlural() === '') {
                        return false;
                    }

                    $plurals = array_filter($translation->getPluralTranslations(), static fn (string $form): bool => $form !== '');

                    return count($plurals) < $forms - 1;
                },
            )
        );
    }

    private function leastTranslatedFirst(DomainCoverageDTO $a, DomainCoverageDTO $b): int
    {
        // A domain without a template has no share to compare, so it closes the list.
        return [$a->total === null, $a->percent(), $b->missing(), $a->domain]
            <=> [$b->total === null, $b->percent(), $a->missing(), $b->domain];
    }

    private function load(string $path): Translations
    {
        return new PoLoader()->loadFile($path);
    }

    private function fingerprint(string $path): ?string
    {
        return is_file($path) ? filemtime($path) . '-' . filesize($path) : null;
    }

    private function templatePath(ScanDomain $domain): string
    {
        return $this->rootPath . $domain->target . '/' . $domain->name . '.pot';
    }

    private function dictionaryPath(ScanDomain $domain, string $locale): string
    {
        return $this->rootPath . $domain->target . '/' . $locale . '.po';
    }
}
