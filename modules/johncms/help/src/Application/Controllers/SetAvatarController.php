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
use Johncms\Image\ImageProcessorInterface;
use Johncms\Modules\ModuleRegistry;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Storage\StorageException;
use Johncms\Users\UserImages;
use Symfony\Component\HttpFoundation\Response;

final readonly class SetAvatarController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private UserImages $userImages,
        private ImageProcessorInterface $imageProcessor,
        private ModuleRegistry $modules,
    ) {
    }

    public function __invoke(Request $request, string $id, int $avatar): ViewResponse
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

        $sourcePath = ASSETS_PATH . 'avatars/' . $id . '/' . $avatar . '.png';

        if (! is_file($sourcePath)) {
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
                $this->userImages->storeAvatar(
                    $this->currentUser->id(),
                    fn (string $target) => $this->imageProcessor->saveConverted($sourcePath, $target)
                );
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
                'img'             => '/assets/avatars/' . $id . '/' . $avatar . '.png',
                'back_url'        => '/help/avatars/' . $id . '/',
                'submit_btn_name' => __('Save'),
            ]
        );
    }
}
