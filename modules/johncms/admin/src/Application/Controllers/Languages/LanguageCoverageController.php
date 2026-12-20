<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Languages;

use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Domain\Services\LanguageFilesManagerInterface;
use Johncms\NavChain;
use Johncms\System\i18n\Coverage\DomainCoverageDTO;
use Johncms\System\i18n\Coverage\TranslationCoverage;
use Johncms\System\i18n\Translator;

/**
 * How much of the interface is translated into a language: module by module, then the strings of a
 * module that wait for a translation. The translations themselves are edited in the .po files.
 */
final readonly class LanguageCoverageController
{
    private const string URL = '/admin/languages';

    public function __construct(
        private NavChain $navChain,
        private LanguageFilesManagerInterface $filesManager,
        private TranslationCoverage $coverage,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
    ) {
    }

    public function language(string $code): ViewResponse
    {
        $name = $this->languageName($code);
        $coverage = $this->coverage->forLocale($code);

        $this->navChain->add(__('Languages'), self::URL);
        $this->navChain->add($name);

        return new ViewResponse('@admin/language-coverage.twig', [
            'title'      => __('Translation: %s', $name),
            'page_title' => __('Translation: %s', $name),
            'sys_menu'   => ['languages' => true],
            'coverage'   => $coverage,
            'rows'       => array_map(fn (DomainCoverageDTO $domain): array => $this->row($code, $domain), $coverage->domains),
        ]);
    }

    public function domain(string $code, string $domain): ViewResponse
    {
        $name = $this->languageName($code);
        $coverage = $this->coverage->forLocale($code)->domain($domain);

        if ($coverage === null) {
            pageNotFound();
        }

        $missing = $this->coverage->missing($code, $domain);
        $pagination = $this->paginationFactory->create(count($missing));
        $redirect = $this->paginationGuard->redirect($pagination);

        if ($redirect !== null) {
            redirect($redirect->url, $redirect->status);
        }

        $label = $this->label($coverage);
        $title = $name . ': ' . $label;

        $this->navChain->add(__('Languages'), self::URL);
        $this->navChain->add($name, self::URL . '/' . $code);
        $this->navChain->add($label);

        return new ViewResponse('@admin/language-missing.twig', [
            'title'      => new PageMeta($title, $pagination->getCurrentPage())->title,
            'page_title' => $title,
            'sys_menu'   => ['languages' => true],
            'strings'    => array_slice($missing, $pagination->getOffset(), $pagination->getPerPage()),
            'total'      => count($missing),
            'pagination' => $pagination->render(),
        ]);
    }

    /**
     * @return array{label: string, code: string, total: int|null, translated: int, missing: int, percent: int|null, has_file: bool, url: string|null}
     */
    private function row(string $code, DomainCoverageDTO $domain): array
    {
        return [
            'label'      => $this->label($domain),
            'code'       => $domain->domain,
            'total'      => $domain->total,
            'translated' => $domain->translated,
            'missing'    => $domain->missing(),
            'percent'    => $domain->percent(),
            'has_file'   => $domain->hasFile,
            'url'        => $domain->missing() > 0 ? self::URL . '/' . $code . '/' . $domain->domain : null,
        ];
    }

    private function label(DomainCoverageDTO $domain): string
    {
        return match ($domain->domain) {
            Translator::SYSTEM_DOMAIN => __('System'),
            'install'                 => __('Installer'),
            default                   => $domain->moduleName ?? $domain->domain,
        };
    }

    private function languageName(string $code): string
    {
        $language = $this->filesManager->getInstalled()[$code] ?? null;

        if ($language === null || $code === TranslationCoverage::SOURCE_LOCALE) {
            pageNotFound();
        }

        return $language['name'];
    }
}
