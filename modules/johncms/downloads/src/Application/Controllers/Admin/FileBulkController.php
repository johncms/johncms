<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Illuminate\Database\Eloquent\Collection;
use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\FileBulkResultDTO;
use Johncms\Modules\Downloads\Application\Services\AdminDialogResponder;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\UseCases\ApplyFileBulkActionUseCase;
use Johncms\Modules\Downloads\Domain\Enums\DownloadFileBulkAction;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Models\DownloadFile;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\Repository\DownloadFileRepositoryInterface;

/**
 * What is done at once to the files chosen in the list of the panel: publishing, hiding, moving
 * to another section, deleting. The choice is posted twice — first it is shown in a dialog to be confirmed,
 * then, with "confirmed", it is carried out and the list is opened again as it was.
 */
final readonly class FileBulkController
{
    public const string URL = '/admin/downloads/bulk';

    /** As many files as one confirmation lists; the script of the list keeps to it as well. */
    public const int LIMIT = 100;

    public function __construct(
        private DownloadFileRepositoryInterface $files,
        private DownloadCategoryRepositoryInterface $categories,
        private CategoryTreeRowMapper $tree,
        private FileListControlsMapper $listControls,
        private ApplyFileBulkActionUseCase $applyAction,
        private AdminDialogResponder $dialogs,
        private AccessCheckerInterface $access,
        private Session $session,
    ) {
    }

    public function __invoke(Request $request): ViewResponse
    {
        $back = $this->listControls->returnUrl($request->body('back'), FileListControlsMapper::PATH);
        $action = DownloadFileBulkAction::tryFrom($request->body('bulk_action'));
        $ids = $this->ids($request->bodyList('ids'));

        if ($action === null || $ids === []) {
            return $this->refusal($request, $back, __('Choose the files and what to do with them.'));
        }
        if (count($ids) > self::LIMIT) {
            return $this->refusal($request, $back, sprintf(__('Select at most %d files.'), self::LIMIT));
        }

        $target = null;
        if ($action === DownloadFileBulkAction::MOVE) {
            // Moving is a permission of its own, for those who keep the order of the sections.
            if (! $this->access->allows(DownloadsPermissions::FILE_MOVE)) {
                return $this->refusal($request, $back, d__('system', 'You are not allowed to open this page.'));
            }
            $target = $this->categories->findById($request->bodyInt('target_section'));
            if ($target === null || ! is_dir($target->dir)) {
                return $this->refusal($request, $back, __('Choose the section to move the file to.'));
            }
        }

        $files = $this->files->findManyForPanel($ids);
        if ($files->isEmpty()) {
            return $this->refusal($request, $back, __('The chosen files are gone: somebody has deleted them.'));
        }

        if (! $request->hasBody('confirmed')) {
            return $this->confirmation($request, $back, $action, $files, $target);
        }

        $ids = $files->map(static fn (DownloadFile $file): int => $file->id)->values()->all();
        $this->session->flash('success_message', $this->report($action, $this->applyAction->execute($action, $ids, $target)));
        redirect($back);
    }

    /**
     * The ids posted, each once; anything that is not one is dropped.
     *
     * @param array<int|string, mixed> $posted
     * @return list<int>
     */
    private function ids(array $posted): array
    {
        $ids = [];
        foreach ($posted as $value) {
            if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
                $ids[(int) $value] = (int) $value;
            }
        }

        return array_values($ids);
    }

    /**
     * @param Collection<int, DownloadFile> $files
     */
    private function confirmation(
        Request $request,
        string $back,
        DownloadFileBulkAction $action,
        Collection $files,
        ?DownloadCategory $target,
    ): ViewResponse {
        $paths = $target !== null ? array_column($this->tree->parentOptions($this->categories->tree()), 'title', 'id') : [];

        return $this->respond($request, $back, [
            'title'       => match ($action) {
                DownloadFileBulkAction::PUBLISH   => __('Publish the files'),
                DownloadFileBulkAction::UNPUBLISH => __('Unpublish the files'),
                DownloadFileBulkAction::MOVE      => __('Move the files'),
                DownloadFileBulkAction::DELETE    => __('Delete the files'),
            },
            'action'      => self::URL,
            'bulk_action' => $action->value,
            'target'      => $target !== null ? ['id' => $target->id, 'title' => $paths[$target->id] ?? $target->rus_name] : null,
            'files'       => $files->map(static fn (DownloadFile $file): array => [
                'id'       => $file->id,
                'title'    => (string) $file->rus_name,
                'awaiting' => $file->isAwaiting(),
                'hidden'   => $file->isHidden(),
            ])->values()->all(),
            'error'       => '',
        ]);
    }

    private function refusal(Request $request, string $back, string $error): ViewResponse
    {
        return $this->respond($request, $back, [
            'title'       => __('Bulk actions'),
            'action'      => '',
            'bulk_action' => '',
            'target'      => null,
            'files'       => [],
            'error'       => $error,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function respond(Request $request, string $back, array $data): ViewResponse
    {
        return $this->dialogs->respond(
            $request->isXmlHttpRequest(),
            '@downloads/admin/bulk-dialog.twig',
            $data + ['close_url' => $back, 'back' => $back],
            []
        );
    }

    private function report(DownloadFileBulkAction $action, FileBulkResultDTO $result): string
    {
        $done = match ($action) {
            DownloadFileBulkAction::PUBLISH   => n__('%d file is published.', '%d files are published.', $result->done),
            DownloadFileBulkAction::UNPUBLISH => n__('%d file is hidden.', '%d files are hidden.', $result->done),
            DownloadFileBulkAction::MOVE      => n__('%d file is moved.', '%d files are moved.', $result->done),
            DownloadFileBulkAction::DELETE    => n__('%d file is deleted.', '%d files are deleted.', $result->done),
        };
        $report = sprintf($done, $result->done);

        if ($result->skipped > 0) {
            $report .= ' ' . sprintf(n__('%d file is left as it was.', '%d files are left as they were.', $result->skipped), $result->skipped);
        }

        return $report;
    }
}
