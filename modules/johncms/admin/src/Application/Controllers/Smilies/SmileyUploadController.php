<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\Smilies;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\UploadedFileMapper;
use Johncms\Smilies\Application\UseCases\UploadSmiliesUseCase;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class SmileyUploadController
{
    /** More codes than this would not be read in a message that leaves by itself. */
    private const int LISTED_CODES = 10;

    public function __construct(
        private SmileyRepositoryInterface $smilies,
        private UploadSmiliesUseCase $uploadSmilies,
        private UploadedFileMapper $uploads,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        $set = $this->smilies->findSet($id) ?? pageNotFound('@admin/pages/errors/404.twig');
        $uploads = $this->uploads->fromField($request->files->get('pictures'));

        if ($uploads === []) {
            $this->session->flash('error_message', __('Choose the pictures to add'));
        } else {
            $result = $this->uploadSmilies->execute($set, $uploads);
            $added = count($result->codes);
            if ($added > 0) {
                $message = sprintf(n__('%d smiley is added.', '%d smilies are added.', $added), $added);
                if ($added <= self::LISTED_CODES) {
                    $message .= ' ' . implode(' ', $result->codes);
                }
                $this->session->flash('success_message', $message);
            }
            if ($result->refused !== []) {
                $this->session->flash('error_message', sprintf(
                    __('These files were not added, a GIF, PNG, JPG or WebP picture up to %1$d × %1$d pixels and %2$s is needed: %3$s'),
                    SmileyFilesInterface::MAX_SIDE,
                    format_size(SmileyFilesInterface::MAX_BYTES),
                    implode(', ', $result->refused),
                ));
            }
        }

        return new RedirectResponse(SmileySetListController::URL . '/' . $id);
    }
}
