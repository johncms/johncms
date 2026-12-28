<?php

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers\Admin;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\UploadedFileMapper;
use Johncms\Modules\Help\Application\UseCases\UploadAvatarsUseCase;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class AvatarUploadController
{
    public function __construct(
        private AvatarCatalogRepositoryInterface $catalog,
        private UploadAvatarsUseCase $uploadAvatars,
        private UploadedFileMapper $uploads,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $set = $this->catalog->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $uploads = $this->uploads->fromField($request->files->get('pictures'));

        if ($uploads === []) {
            $this->session->flash('error_message', __('Choose the pictures to add'));
        } else {
            $result = $this->uploadAvatars->execute($set, $uploads);
            if ($result->added > 0) {
                $this->session->flash('success_message', sprintf(n__('%d avatar is added.', '%d avatars are added.', $result->added), $result->added));
            }
            if ($result->refused !== []) {
                $this->session->flash('error_message', sprintf(__('These files were not added, a JPG, PNG, GIF or WebP picture is needed: %s'), implode(', ', $result->refused)));
            }
        }

        return new RedirectResponse(AvatarSetListController::URL . '/' . $id);
    }
}
