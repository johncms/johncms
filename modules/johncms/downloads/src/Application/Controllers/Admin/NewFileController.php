<?php

declare(strict_types=1);

namespace Johncms\Modules\Downloads\Application\Controllers\Admin;

use Johncms\Auth\CurrentUser;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Downloads\Application\DTO\PanelNewFileDTO;
use Johncms\Modules\Downloads\Application\Exceptions\NewFileFormException;
use Johncms\Modules\Downloads\Application\Services\CategoryTreeRowMapper;
use Johncms\Modules\Downloads\Application\Services\CategoryUploadRules;
use Johncms\Modules\Downloads\Application\Services\FileListControlsMapper;
use Johncms\Modules\Downloads\Application\Services\PanelUploadLimit;
use Johncms\Modules\Downloads\Application\UseCases\AddPanelFileUseCase;
use Johncms\Modules\Downloads\Domain\Repository\DownloadCategoryRepositoryInterface;
use Johncms\Modules\Downloads\Domain\ValueObjects\MetaTags;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * A new file added from the panel, published at once. It opens on the section it was asked for;
 * saved, it leads to the page of the file, or back to an empty form in the same section.
 */
final readonly class NewFileController
{
    public function __construct(
        private NavChain $navChain,
        private DownloadCategoryRepositoryInterface $categories,
        private CategoryTreeRowMapper $tree,
        private AddPanelFileUseCase $addFile,
        private PanelScreenshotUploads $screenshots,
        private PanelUploadLimit $uploadLimit,
        private CurrentUser $currentUser,
        private Session $session,
    ) {
    }

    public function form(Request $request): ViewResponse
    {
        return $this->render(new PanelNewFileDTO(sectionId: $request->queryInt('section')), []);
    }

    public function store(Request $request): ViewResponse
    {
        $upload = $request->files->get('file');
        $valid = $upload instanceof UploadedFile && $upload->isValid();
        $form = new PanelNewFileDTO(
            sectionId: $request->bodyInt('section'),
            title: $request->body('title'),
            slug: $request->body('slug'),
            slugLinked: ! $request->hasBody('slug_binding_present') || $request->hasBody('slug_linked'),
            linkText: $request->body('link_text'),
            description: $request->body('description'),
            uploadPath: $valid ? $upload->getPathname() : '',
            uploadName: $upload instanceof UploadedFile ? $upload->getClientOriginalName() : '',
            uploadRefusal: $upload instanceof UploadedFile && ! $valid ? $this->uploadLimit->refusal($upload->getError()) : '',
            meta: new MetaTags($request->body('meta_title'), $request->body('meta_description')),
        );

        try {
            $file = $this->addFile->execute($form, $this->currentUser->id());
        } catch (NewFileFormException $e) {
            return $this->render($form, $e->errors);
        }

        [, $refused] = $this->screenshots->attach($file->id, $request->files->get('screenshots'));
        $this->session->flash('success_message', __('The file is added.'));
        if ($refused !== []) {
            $this->session->flash('error_message', __('Screenshot not attached') . ': ' . implode(' ', $refused));
        }

        redirect($request->hasBody('more')
            ? FileListControlsMapper::NEW_FILE_PATH . '?section=' . $form->sectionId
            : FileListControlsMapper::FILE_PATH . '/' . $file->id);
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function render(PanelNewFileDTO $form, array $errors): ViewResponse
    {
        $title = __('Add file');
        $this->navChain->add(__('Downloads'), FileListControlsMapper::PATH);
        $this->navChain->add($title);

        return new ViewResponse('@downloads/admin/file-new.twig', [
            'title'           => $title,
            'page_title'      => $title,
            'module_menu'     => [FileListControlsMapper::PATH => true],
            'fields'          => [
                'section'     => $form->sectionId,
                'title'       => $form->title,
                'slug'        => $form->slug,
                'slug_linked' => $form->slugLinked,
                'link_text'   => $form->linkText,
                'description' => $form->description,
            ],
            'meta'            => $form->meta,
            'errors'          => $errors,
            'sections'        => array_slice($this->tree->parentOptions($this->categories->tree()), 1),
            'extensions'      => CategoryUploadRules::format(CategoryUploadRules::EXTENSIONS),
            'accept'          => '.' . implode(',.', CategoryUploadRules::EXTENSIONS),
            'upload_limit'    => ['bytes' => $this->uploadLimit->bytes(), 'label' => $this->uploadLimit->label()],
            'action_url'      => FileListControlsMapper::NEW_FILE_PATH,
            'slug_url'        => '/admin/downloads/slug',
            'list_url'        => FileListControlsMapper::PATH . ($form->sectionId > 0 ? '?section=' . $form->sectionId : ''),
        ], $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
