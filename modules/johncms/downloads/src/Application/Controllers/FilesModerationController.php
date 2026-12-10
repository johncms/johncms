<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Http\Session;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Http\View\ViewResponse;
use Johncms\NavChain;
use Johncms\Http\Request;

final readonly class FilesModerationController
{
    private const string URL = '/downloads/moderation';

    /** The result of an approval, shown as a toast once the queue is opened again. */
    private const string MESSAGE = 'downloads_moderation_message';

    public function __construct(
        private NavChain $navChain,
        private FilePresenter $filePresenter,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $this->navChain->add(__('Downloads'), '/downloads/');
        $this->navChain->add(__('Files awaiting moderation'));

        if ($request->isPost()) {
            return $this->handleAcceptOne($request->bodyInt('accept'));
        }

        return $this->showList();
    }

    /** Carried out only from the confirmed form of the list (RequireConfirmationMiddleware). */
    public function acceptAll(): ViewResponse
    {
        DownloadFile::query()->where('type', 3)->update(['type' => 2]);

        $this->session->flash(self::MESSAGE, __('All files approved'));
        redirect(self::URL);
    }

    private function handleAcceptOne(int $id): ViewResponse
    {
        // One conditional update, so a file two moderators approve at once is approved once.
        if (DownloadFile::query()->where('id', $id)->where('type', 3)->update(['type' => 2]) > 0) {
            $name = (string) DownloadFile::query()->whereKey($id)->value('rus_name');
            $this->session->flash(self::MESSAGE, sprintf(__('The file "%s" is approved.'), $name));
        }

        redirect(self::URL);
    }

    private function showList(): ViewResponse
    {
        $total = DownloadFile::query()->where('type', 3)->count();

        $pagination = $this->paginationFactory->create($total);
        $pageRedirect = $this->paginationGuard->redirect($pagination);
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $files = [];

        if ($total > 0) {
            $rows = DownloadFile::query()
                ->where('type', 3)
                ->orderByDesc('time')
                ->skip($pagination->getOffset())
                ->take($pagination->getPerPage())
                ->get();

            foreach ($rows as $file) {
                $row = $this->filePresenter->present($file);
                $row['accept_url'] = self::URL;
                $row['edit_url'] = '/downloads/edit-file/' . $file->id . '/';
                $row['delete_url'] = '/downloads/delete-file/' . $file->id . '/';
                $files[] = $row;
            }
        }

        return new ViewResponse('@downloads/public/moderation.twig', [
            'title'      => __('Files awaiting moderation'),
            'page_title' => __('Files awaiting moderation'),
            'files'      => $files,
            'total'      => $total,
            'pagination' => $pagination->hasPages() ? $pagination->render() : null,
            'message'    => (string) $this->session->getFlash(self::MESSAGE),
        ]);
    }
}
