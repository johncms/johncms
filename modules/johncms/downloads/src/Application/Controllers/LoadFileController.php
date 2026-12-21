<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Models\DownloadMoreFile;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Symfony\Component\HttpFoundation\RedirectResponse;

final readonly class LoadFileController
{
    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request, int $id): RedirectResponse
    {
        /** @var DownloadFile|null $file */
        $file = DownloadFile::query()
            ->where('id', $id)
            ->whereIn('type', [2, 3])
            ->first();

        if ($file === null || ! is_file($file->dir . '/' . $file->name)) {
            $this->notFound();
        }

        if (! $file->isPublished() && ! $this->accessChecker->allows(DownloadsPermissions::MODERATE)) {
            $this->notFound();
        }

        $link = '/' . $file->dir . '/' . $file->name;

        $moreId = abs($request->queryInt('more'));
        if ($moreId > 0) {
            $moreFile = DownloadMoreFile::query()
                ->where('refid', $id)
                ->where('id', $moreId)
                ->first();

            if ($moreFile === null || ! is_file($file->dir . '/' . $moreFile->name)) {
                $this->notFound();
            }

            $link = '/' . $file->dir . '/' . $moreFile->name;
        }

        $sessionKey = 'down_' . $id;
        if (! $this->session->has($sessionKey)) {
            DownloadFile::query()->where('id', $id)->increment('field');
            $this->session->set($sessionKey, 1);
        }

        return new RedirectResponse($link);
    }

    private function notFound(): never
    {
        pageNotFound(
            title: __('File not found'),
            message: __('The file has been deleted or its address has changed.'),
            backUrl: '/downloads/',
            backLabel: __('Downloads'),
        );
    }
}
