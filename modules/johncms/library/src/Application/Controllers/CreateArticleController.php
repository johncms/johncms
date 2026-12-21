<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Controllers;

use Illuminate\Database\Capsule\Manager as Capsule;
use Johncms\Auth\CurrentUser;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Library\Application\Access\LibraryAccess;
use Johncms\Modules\Library\Application\DTO\ArticleFormDTO;
use Johncms\Modules\Library\Application\Exceptions\ArticleFormException;
use Johncms\Modules\Library\Application\Flash\LibraryMessages;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Application\UseCases\SaveArticleUseCase;
use Johncms\Modules\Library\Domain\Repository\LibrarySectionRepositoryInterface;
use Johncms\NavChain;
use Johncms\Validator\Rules\Flood;
use Johncms\Validator\ValidationResult;
use Johncms\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * A member writes an article into a section open to the members; a moderator publishes it. The
 * moderators write theirs in the panel.
 */
final readonly class CreateArticleController
{
    public function __construct(
        private NavChain $navChain,
        private CurrentUser $currentUser,
        private LibraryCategoryPathService $categoryPathService,
        private LibraryAccess $libraryAccess,
        private LibraryMessages $messages,
        private LibrarySectionRepositoryInterface $sections,
        private SaveArticleUseCase $saveArticle,
        private ValidatorInterface $validator,
    ) {
    }

    public function __invoke(Request $request): RedirectResponse|ViewResponse
    {
        $section = $this->sections->findById(max(0, $request->queryInt('id')));
        if ($section === null || $section->getAttribute('dir')) {
            throw new PageNotFoundException();
        }
        if (! $this->libraryAccess->mayWrite() || ! $section->getAttribute('user_add')) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'         => __('Write Article'),
                    'type'          => 'alert-danger',
                    'message'       => __('Access denied'),
                    'back_url'      => '/library/',
                    'back_url_name' => __('Library'),
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $sectionId = (int) $section->getKey();
        $sectionUrl = $this->categoryPathService->getCategoryUrl($section);
        $textFile = $request->files->get('textfile');
        $cover = $request->files->get('image');
        $form = new ArticleFormDTO(
            sectionId: $sectionId,
            name: $request->body('name'),
            announce: $request->body('announce'),
            text: $request->body('text'),
            tags: $request->body('tags'),
            comments: ! $request->isPost() || $request->hasBody('comments'),
            textFilePath: $textFile instanceof UploadedFile ? $textFile->getPathname() : null,
            textFileName: $textFile instanceof UploadedFile ? $textFile->getClientOriginalName() : '',
            coverPath: $cover instanceof UploadedFile ? $cover->getPathname() : null,
        );
        $errors = [];

        if ($request->isPost()) {
            try {
                $this->checkFlood();
                $coverSaved = $this->saveArticle->create($form, (int) $this->currentUser->id(), $this->currentUser->user()->name)->coverSaved;
                Capsule::table('users')->where('id', $this->currentUser->id())->update(['lastpost' => time()]);

                if ($coverSaved) {
                    $this->messages->add(__('Thank you for what we have written. After checking moderated, your Article will be published in the library.'));
                } else {
                    $this->messages->add(__('The article is saved, but its cover could not be uploaded.'), 'warning');
                }

                return new RedirectResponse($sectionUrl);
            } catch (ArticleFormException $e) {
                $errors = $e->errors;
            }
        }

        $this->navChain->add(__('Library'), '/library/');
        $tree = new Tree($sectionId);
        $tree->processNavPanel();
        $tree->printNavPanel();
        $this->navChain->add(__('Write Article'));

        return new ViewResponse('@library/public/article-form.twig', [
            'title'         => __('Write Article'),
            'page_title'    => __('Write Article'),
            'creating'      => true,
            'action_url'    => '/library/article/create?id=' . $sectionId,
            'cancel_url'    => $sectionUrl,
            'section'       => ['name' => (string) $section->getAttribute('name'), 'url' => $sectionUrl],
            'values'        => $form,
            'errors'        => $errors,
            'text_editable' => true,
            'cover'         => '',
            'message'       => null,
        ]);
    }

    /** @throws ArticleFormException */
    private function checkFlood(): void
    {
        $this->validator->validate(
            [ValidationResult::FORM_KEY => ''],
            [ValidationResult::FORM_KEY => [new Flood(__('You cannot add the Article so often. Please, wait %value% seconds.'))]]
        )->throwIfInvalid(static fn (array $errors): ArticleFormException => new ArticleFormException($errors));
    }
}
