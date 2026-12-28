<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Help\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Image\ImageProcessingException;
use Johncms\Modules\Help\Domain\Repository\AvatarCatalogRepositoryInterface;
use Johncms\Modules\Help\Domain\Storage\AvatarFilesInterface;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Storage\StorageException;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetAvatarController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private AvatarCatalogRepositoryInterface $catalog,
        private AvatarFilesInterface $files,
        private ModuleRegistry $modules,
    ) {
    }

    public function __invoke(Request $request, int $id, int $avatar): ViewResponse
    {
        if (! $this->currentUser->isValid()) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Access denied'),
                    'type'          => 'alert-danger',
                    'message'       => __('You are not logged in'),
                    'back_url'      => '/help/avatars/' . $id . '/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $picture = $this->catalog->findVisibleSet($id) !== null ? $this->catalog->findAvatar($id, $avatar) : null;

        if ($picture === null) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Wrong data'),
                    'type'          => 'alert-danger',
                    'message'       => __('File does not exist'),
                    'back_url'      => '/help/avatars/' . $id . '/',
                    'back_url_name' => __('Back'),
                ],
                Response::HTTP_NOT_FOUND
            );
        }

        $pageTitle = __('Set to Profile');

        $this->navChain->add(__('Information, FAQ'), '/help/');
        $this->navChain->add(__('Avatars'), '/help/avatars/');
        $this->navChain->add($pageTitle);

        if ($request->getMethod() === 'POST') {
            try {
                $this->files->copyToUser($picture->path, $this->currentUser->id());
            } catch (ImageProcessingException | StorageException) {
                return new ViewResponse(
                    '@theme/pages/result.twig',
                    [
                        'title'         => $pageTitle,
                        'type'          => 'alert-danger',
                        'message'       => __('An error occurred'),
                        'back_url'      => '/help/avatars/',
                        'back_url_name' => __('Back'),
                    ]
                );
            }

            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => $pageTitle,
                    'type'          => 'alert-success',
                    'message'       => __('Avatar has been successfully applied'),
                    'back_url'      => $this->modules->isEnabled('johncms/profile')
                        ? '/profile/' . $this->currentUser->id() . '/edit'
                        : '/help/avatars/',
                    'back_url_name' => __('Continue'),
                ]
            );
        }

        return new ViewResponse(
            '@help/public/confirm.twig',
            [
                'title'           => $pageTitle,
                'page_title'      => $pageTitle,
                'form_action'     => '/help/avatars/' . $id . '/set/' . $avatar . '/',
                'message'         => __('Are you sure you want to set yourself this avatar?'),
                'img'             => $this->files->url($picture->path),
                'back_url'        => '/help/avatars/' . $id . '/',
                'submit_btn_name' => __('Save'),
            ]
        );
    }
}
