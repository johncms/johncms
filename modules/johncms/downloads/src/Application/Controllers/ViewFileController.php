<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\CurrentUser;
use Johncms\Comments\Application\CommentDiscussionView;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Downloads\Application\Access\DownloadsPanelAccess;
use Johncms\Modules\Downloads\Application\Comments\DownloadsCommentSubject;
use Johncms\Modules\Downloads\Application\Services\DownloadsPermissions;
use Johncms\Modules\Downloads\Application\FilePresenter;
use Johncms\Modules\Downloads\Application\Services\CategoryNavService;
use Johncms\Modules\Downloads\Application\Services\DownloadCategoryPathService;
use Johncms\Modules\Downloads\Application\Services\DownloadFilePathService;
use Johncms\Modules\Downloads\Domain\Models\DownloadCategory;
use Johncms\Modules\Downloads\Domain\Services\ScreenService;
use Johncms\Content\DescriptionExcerpt;
use Johncms\Http\PageMeta;
use Johncms\Modules\Downloads\Application\DTO\FileSchemaContextDTO;
use Johncms\Modules\Downloads\Application\StructuredData\FileStructuredData;
use Johncms\Modules\Downloads\Application\Exceptions\FileNotFoundException;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\Services\FileMediaInfoService;
use Johncms\Modules\Downloads\Application\UseCases\ToggleBookmarkUseCase;
use Johncms\Modules\Downloads\Application\UseCases\ViewFileUseCase;
use Johncms\Modules\Downloads\Application\UseCases\VoteOnFileUseCase;
use Johncms\NavChain;
use Johncms\Utils\DateFormatterInterface;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class ViewFileController
{
    /** The result of a vote or of a change of the favourites, shown as a toast after the redirect. */
    private const string MESSAGE = 'downloads_file_message';

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private Session $session,
        private ViewFileUseCase $viewFileUseCase,
        private VoteOnFileUseCase $voteUseCase,
        private ToggleBookmarkUseCase $bookmarkUseCase,
        private FileMediaInfoService $mediaInfoService,
        private FilePresenter $filePresenter,
        private CategoryNavService $categoryNavService,
        private DownloadFilePathService $filePathService,
        private DownloadCategoryPathService $categoryPathService,
        private DateFormatterInterface $dateFormatter,
        private DownloadsCommentSubject $commentSubject,
        private CommentDiscussionView $discussion,
        private PaginationGuard $paginationGuard,
        private CanonicalUrlBuilder $canonicalUrls,
        private DescriptionExcerpt $excerpt,
        private FileStructuredData $structuredData,
        private DownloadsPanelAccess $manageAccess,
    ) {
    }

    public function __invoke(Request $request, string $filePath): ViewResponse
    {
        $parsed = $this->filePathService->parseFilePath('/downloads/' . ltrim($filePath, '/'));
        if ($parsed === null) {
            pageNotFound();
        }

        $id = $parsed['fileId'];

        try {
            $result = $this->viewFileUseCase->execute($id);
        } catch (FileNotFoundException) {
            $this->fileNotFound();
        }

        $file = $result->file;
        $canonicalFileSlug = $this->filePathService->getFileSlug($file);
        if ($canonicalFileSlug !== $parsed['fileSlug']) {
            pageNotFound();
        }

        if ((int) $file->refid === 0) {
            if ($parsed['categoryPath'] !== '') {
                pageNotFound();
            }
        } else {
            $file->loadMissing('category');
            if ($file->category !== null) {
                $canonicalCatPath = $this->categoryPathService->getCategoryPath($file->category);
                if ($canonicalCatPath !== $parsed['categoryPath']) {
                    pageNotFound();
                }
            }
        }

        if (! is_file($file->dir . '/' . $file->name)) {
            $this->fileNotFound();
        }

        if (! $file->isPublished() && ! $this->accessChecker->allows(DownloadsPermissions::MODERATE)) {
            if ($file->isHidden()) {
                $this->fileNotFound();
            }

            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('The file is awaiting moderation'),
                    'type'          => 'alert-danger',
                    'message'       => __('The file is awaiting moderation'),
                    'back_url'      => '/downloads/',
                    'back_url_name' => __('Downloads'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        // Voting and favourites are posted from the page and lead back to it, so a reload does not
        // send them again. Session state is an HTTP concern, so it stays here.
        $sessionIndex = 'rate_file_' . $id;

        if ($request->isPost()) {
            $this->handleAction($request->body('action'), $id, $sessionIndex);
            redirect($this->filePathService->getFileUrl($file));
        }

        // The discussion of the file is shown under it; its pages are those of this page.
        $subject = $this->commentSubject->forFile($file);
        $comments = $subject !== null ? $this->discussion->pagination($subject) : null;
        $pageRedirect = $comments !== null ? $this->paginationGuard->redirect($comments) : null;
        if ($pageRedirect !== null) {
            redirect($pageRedirect->url, $pageRedirect->status);
        }

        $pageTitle = $file->rus_name;
        $page = $comments?->getCurrentPage() ?? 1;
        $description = $this->excerpt->of((string) $file->about);
        // The title and the description written for the search engines stand in for these two alone:
        // the heading and the structured data tell what the page shows.
        $ownMeta = $file->metaTags();
        $meta = new PageMeta(
            title:       $ownMeta->title ?: $pageTitle . ' — ' . __('Downloads'),
            page:        $page,
            description: $ownMeta->description ?: $description,
        );
        $fileUrl = $this->filePathService->getFileUrl($file);
        $discussion = $subject !== null && $comments !== null ? $this->discussion->data($subject, $comments) + ['titled' => true] : null;

        // The live list asks for a page of the discussion: the rest of the page is not built again.
        if ($discussion !== null && $request->isXmlHttpRequest()) {
            return new ViewResponse('@downloads/public/comments-live.twig', ['title' => $meta->title, 'discussion' => $discussion]);
        }

        $vote = $this->voteUseCase->execute($id, false, true);

        $inBookmarks = $this->currentUser->isValid()
            ? $this->bookmarkUseCase->execute($id, $this->currentUser->id(), null)
            : 0;

        // Breadcrumbs
        $this->navChain->add(__('Downloads'), '/downloads/');
        if ($file->category !== null) {
            $this->buildCategoryNavChain($file->category);
        } else {
            $this->categoryNavService->buildForFileDir($file->dir);
        }
        $this->navChain->add($file->rus_name);

        // File display data
        $extension = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $mediaInfo = $this->mediaInfoService->build(
            $file->dir . '/' . $file->name,
            $extension,
            ScreenService::getScreens($id)
        );

        $screenshots = array_values(array_filter(array_map(
            fn (array $screenshot): string => $this->canonicalUrls->absolute($request, (string) ($screenshot['url'] ?? '')),
            $mediaInfo->screenshots
        )));
        // A file waiting for moderation or hidden is seen by the moderators alone.
        if ($file->isPublished()) {
            $this->structuredData->describe(
                file: new FileSchemaContextDTO(
                    id:          $id,
                    categoryId:  (int) $file->refid > 0 ? (int) $file->refid : null,
                    name:        $file->rus_name,
                    url:         $this->canonicalUrls->build($request, $fileUrl),
                    downloadUrl: $this->canonicalUrls->build($request, '/downloads/load/' . $id . '/'),
                    screenshots: $screenshots,
                    votesPlus:   $vote->plus,
                    votesMinus:  $vote->minus,
                ),
                description: $description,
                author:      $result->uploadUser->name ?? '',
                addedAt:     (int) $file->time,
            );
        }

        $fileData = array_merge($file->toArray(), [
            'file_type'        => $mediaInfo->fileType,
            'file_properties'  => $mediaInfo->fileProperties,
            'screenshots'      => $mediaInfo->screenshots,
            'image'            => $mediaInfo->image,
            'extension'        => strtoupper($extension),
            'display_date'     => $this->dateFormatter->day((int) $file->time),
            'description'      => $file->about_html,
            'upload_user'      => $result->uploadUser
                ? ['id' => $result->uploadUser->id, 'name' => $result->uploadUser->name]
                : ['id' => 0, 'name' => ''],
            'awaiting'         => $file->isAwaiting(),
            'hidden'           => $file->isHidden(),
            'can_vote'         => ! $this->session->has($sessionIndex) && $this->currentUser->isValid(),
            'rate'             => [$vote->plus, $vote->minus],
            // The text of the link tells what is downloaded ("WinAMP v1.10.233"); Download when there is none.
            'main_file'        => $this->buildDownloadLink($file->dir, $file->name, trim($file->text) !== '' ? trim($file->text) : __('Download'), $file->size, $id),
            'additional_files' => [],
        ]);

        foreach ($result->additionalFiles as $moreFile) {
            $fileData['additional_files'][] = $this->buildDownloadLink(
                $file->dir,
                $moreFile->name,
                $moreFile->rus_name,
                $moreFile->size ?? null,
                $id,
                $moreFile->id
            );
        }

        return new ViewResponse(
            '@downloads/public/view.twig',
            [
                'title'            => $meta->title,
                'page_title'       => $pageTitle,
                'description'      => $meta->description,
                // Each page of the discussion is a page of its own; any other query is not.
                'canonical'        => $this->canonicalUrls->buildPaginated($request, $fileUrl, $page),
                'og_image'         => $screenshots[0] ?? '',
                'id'               => $id,
                'file_url'         => $fileUrl,
                'file'             => $fileData,
                'in_bookmarks'     => (bool) $inBookmarks,
                'message'          => (string) $this->session->getFlash(self::MESSAGE),
                'category'         => $file->category !== null
                    ? ['name' => $file->category->rus_name, 'url' => $this->categoryPathService->getCategoryUrl($file->category)]
                    : null,
                'urls'             => [
                    'downloads' => '/downloads/',
                    'back'      => $file->category !== null
                        ? $this->categoryPathService->getCategoryUrl($file->category)
                        : '/downloads/',
                ],
                'manage_url'       => $this->manageAccess->allows() ? FileListControlsMapper::FILE_PATH . '/' . $id : '',
                'discussion'       => $discussion,
            ]
        );
    }

    private function fileNotFound(): never
    {
        pageNotFound(
            title: __('File not found'),
            message: __('The file has been deleted or its address has changed.'),
            backUrl: '/downloads/',
            backLabel: __('Downloads'),
        );
    }

    private function buildCategoryNavChain(DownloadCategory $category): void
    {
        $ancestors = [];
        $current = $category;
        while ($current->refid > 0) {
            $parent = DownloadCategory::query()->find($current->refid);
            if ($parent === null) {
                break;
            }
            $ancestors[] = $parent;
            $current = $parent;
        }
        foreach (array_reverse($ancestors) as $ancestor) {
            $this->navChain->add($ancestor->rus_name, $this->categoryPathService->getCategoryUrl($ancestor));
        }
        $this->navChain->add($category->rus_name, $this->categoryPathService->getCategoryUrl($category));
    }

    private function handleAction(string $action, int $id, string $sessionIndex): void
    {
        if (! $this->currentUser->isValid()) {
            return;
        }

        if ($action === 'plus' || $action === 'minus') {
            $vote = $this->voteUseCase->execute($id, $action === 'plus', $this->session->has($sessionIndex));

            if ($vote->wasAccepted) {
                $this->session->set($sessionIndex, true);
                $this->session->flash(self::MESSAGE, __('Vote accepted'));
            }

            return;
        }

        $bookmarkAction = match ($action) {
            'addBookmark' => 'add',
            'delBookmark' => 'remove',
            default       => null,
        };

        if ($bookmarkAction !== null) {
            $this->bookmarkUseCase->execute($id, $this->currentUser->id(), $bookmarkAction);
            $this->session->flash(self::MESSAGE, $bookmarkAction === 'add' ? __('The file is added to the favorites') : __('The file is removed from the favorites'));
        }
    }

    private function buildDownloadLink(
        string $dir,
        string $name,
        string $displayName,
        ?int $size,
        int $fileId,
        ?int $moreId = null
    ): array {
        $fsPath = $dir . '/' . $name;
        $moreLink = $moreId !== null ? '?more=' . $moreId : '';
        return [
            'source_url' => '/' . $fsPath,
            'url'        => '/downloads/load/' . $fileId . '/' . $moreLink,
            'name'       => $displayName,
            'size'       => FilePresenter::formatFileSize($size ?? (is_file($fsPath) ? filesize($fsPath) : 0)),
        ];
    }
}
