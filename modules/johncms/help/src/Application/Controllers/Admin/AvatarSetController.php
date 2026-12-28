<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Session;
use Johncms\Http\UploadLimits;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Help\Domain\Models\Avatar;
use Johncms\Modules\Help\Domain\Models\AvatarSet;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\NavChain;
use Johncms\System\i18n\LocalizedText;

/**
 * The pictures of a set: adding them, moving them to another set, deleting them.
 */
final readonly class AvatarSetController
{
    private const int PER_PAGE = 60;

    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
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
        $set = $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');

        $pagination = $this->paginationFactory->create($this->catalog->countAvatars($id), self::PER_PAGE);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $this->navChain->add(__('Avatars'), AvatarSetListController::URL);
        $this->navChain->add($this->localizedText->pick($set->names));

        $url = AvatarSetListController::URL . '/' . $id;
        $maxBytes = $this->uploadLimits->maxUploadBytes();

        return new ViewResponse('@help/admin/avatar-set.twig', [
            'title'           => $this->localizedText->pick($set->names),
            'page_title'      => $this->localizedText->pick($set->names),
            'sys_menu'        => ['avatars' => true],
            'active'          => $set->active,
            'edit_url'        => $url . '/edit',
            'upload_url'      => $url . '/upload',
            'bulk_url'        => $url . '/bulk',
            'max_files'       => $this->uploadLimits->maxFilesPerRequest(),
            'max_bytes'       => $maxBytes,
            'max_label'       => format_size($maxBytes),
            'avatars'         => $this->catalog
                ->getAvatars($id, $pagination->getPerPage(), $pagination->getOffset())
                ->map(fn (Avatar $avatar): array => ['id' => $avatar->id, 'picture' => $this->files->url($avatar->path)])
                ->values()
                ->all(),
            'targets'         => $this->catalog->getSets()
                ->reject(static fn (AvatarSet $other): bool => $other->id === $id)
                ->map(fn (AvatarSet $other): array => ['id' => $other->id, 'name' => $this->localizedText->pick($other->names)])
                ->values()
                ->all(),
            'pagination'      => $pagination->hasPages() ? $pagination->render() : null,
            'success_message' => (string) $this->session->getFlash('success_message'),
            'error_message'   => (string) $this->session->getFlash('error_message'),
        ]);
    }
}
