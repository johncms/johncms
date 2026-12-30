<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Session;
use Johncms\Http\UploadLimits;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\Domain\SmileySet;
use Johncms\System\i18n\LocalizedText;

/** The smilies of a category: adding them, and what is done to the chosen ones. */
final readonly class SmileySetController
{
    private const int PER_PAGE = 120;

    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private SmileyFilesInterface $files,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private UploadLimits $uploadLimits,
        private NavChain $navChain,
        private Session $session,
        private LocalizedText $localizedText,
    ) {
    }

    public function __invoke(int $id): ViewResponse
    {
        $set = $this->smilies->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');

        $pagination = $this->paginationFactory->create($this->smilies->countSmilies($id), self::PER_PAGE);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $title = $this->localizedText->pick($set->names);
        $this->navChain->add(__('Smilies'), SmileySetListController::URL);
        $this->navChain->add($title);

        $url = SmileySetListController::URL . '/' . $id;
        $serverLimit = $this->uploadLimits->maxUploadBytes();
        $maxBytes = $serverLimit > 0 ? min($serverLimit, SmileyFilesInterface::MAX_BYTES) : SmileyFilesInterface::MAX_BYTES;

        return new ViewResponse('@admin/smiley-set.twig', [
            'title'           => $title,
            'page_title'      => $title,
            'sys_menu'        => ['emoticons' => true],
            'active'          => $set->active,
            'staff'           => $set->staff,
            'edit_url'        => $url . '/edit',
            'upload_url'      => $url . '/upload',
            'bulk_url'        => $url . '/bulk',
            'max_files'       => $this->uploadLimits->maxFilesPerRequest(),
            'max_side'        => SmileyFilesInterface::MAX_SIDE,
            'max_bytes'       => $maxBytes,
            'max_label'       => format_size($maxBytes),
            'smilies'         => $this->smilies
                ->getSmilies($id, $pagination->getPerPage(), $pagination->getOffset())
                ->map(fn (Smiley $smiley): array => [
                    'id'      => $smiley->id,
                    'picture' => $this->files->url($smiley->stillPath()),
                    'code'    => $smiley->mainCode(),
                    'others'  => $smiley->otherCodes(),
                    'active'  => $smiley->active,
                    'url'     => $url . '/' . $smiley->id . '/edit',
                ])
                ->values()
                ->all(),
            'targets'         => $this->smilies->getSets()
                ->reject(static fn (SmileySet $other): bool => $other->id === $id)
                ->map(fn (SmileySet $other): array => ['id' => $other->id, 'name' => $this->localizedText->pick($other->names)])
                ->values()
                ->all(),
            'pagination'      => $pagination->hasPages() ? $pagination->render() : null,
            'success_message' => (string) $this->session->getFlash('success_message'),
            'error_message'   => (string) $this->session->getFlash('error_message'),
        ]);
    }
}
