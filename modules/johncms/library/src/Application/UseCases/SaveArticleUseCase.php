<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Modules\Library\Application\DTO\ArticleFormDTO;
use Johncms\Modules\Library\Application\DTO\SavedArticleDTO;
use Johncms\Modules\Library\Application\Exceptions\ArticleFormException;
use Johncms\Modules\Library\Application\Sections\LibrarySectionTreeReader;
use Johncms\Modules\Library\Application\Services\Hashtags;
use Johncms\Modules\Library\Application\Services\LibrarySlugService;
use Johncms\Modules\Library\Domain\Models\LibraryText;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;
use Johncms\Seo\MetaTagsValidator;
use Johncms\Validator\Rules\NotEmpty;
use Johncms\Validator\ValidatorInterface;
use Throwable;

/**
 * Creates an article of the library or saves its changes, with its tags and its cover. What the
 * visitor may set is decided by the form that calls it.
 */
final readonly class SaveArticleUseCase
{
    public const int MAX_NAME = 100;

    public const int MAX_ANNOUNCE = 500;

    /** Longer texts are not offered to the editor: the browser does not cope with them. */
    private const int EDITABLE_TEXT_LENGTH = 500000;

    public function __construct(
        private LibraryTextRepositoryInterface $articles,
        private LibrarySectionTreeReader $sectionTree,
        private LibrarySlugService $slugs,
        private ArticleCoversInterface $covers,
        private ValidatorInterface $validator,
        private MetaTagsValidator $metaValidator,
    ) {
    }

    public function mayEditText(LibraryText $article): bool
    {
        return mb_strlen((string) $article->getAttribute('text')) < self::EDITABLE_TEXT_LENGTH;
    }

    /** @throws ArticleFormException */
    public function create(ArticleFormDTO $form, int $uploaderId, string $uploaderName): SavedArticleDTO
    {
        $text = $this->validatedText($form, null);

        $article = $this->articles->create([
            ...$this->fields($form, null),
            'text'        => (string) $text,
            'uploader'    => $uploaderName,
            'uploader_id' => $uploaderId,
            'time'        => time(),
        ]);

        return $this->withAttachments($article, $form);
    }

    /** @throws ArticleFormException */
    public function update(LibraryText $article, ArticleFormDTO $form): SavedArticleDTO
    {
        $text = $this->validatedText($form, $article);

        $fields = $this->fields($form, (int) $article->getKey());
        if ($text !== null) {
            $fields['text'] = $text;
        }
        $this->articles->update($article, $fields);

        return $this->withAttachments($article, $form);
    }

    /** @return array<string, mixed> */
    private function fields(ArticleFormDTO $form, ?int $id): array
    {
        $name = mb_substr(trim($form->name), 0, self::MAX_NAME);
        // The number of the article follows its address, so a typed one may repeat another.
        $slug = $form->slugLinked ? '' : $this->slugs->normalize($form->slug);

        $fields = [
            'cat_id'   => $form->sectionId,
            'name'     => $name,
            'slug'     => $slug !== '' ? $slug : $this->slugs->generateArticleSlug($name, $form->sectionId, $id),
            'announce' => mb_substr(trim($form->announce), 0, self::MAX_ANNOUNCE),
            'comments' => $form->comments ? 1 : 0,
        ];
        if ($form->published !== null) {
            // Whoever may set it has looked at the article: hidden or not, it leaves the queue.
            $fields['premod'] = 1;
            $fields['active'] = $form->published ? 1 : 0;
        } elseif ($id === null) {
            $fields['premod'] = 0;
            $fields['active'] = 1;
        }
        if ($form->views !== null) {
            $fields['count_views'] = max(0, $form->views);
        }
        if ($form->meta !== null) {
            $fields = [...$fields, ...$form->meta->toColumns()];
        }

        return $fields;
    }

    /**
     * The text to save, null to leave it as it is.
     *
     * @throws ArticleFormException
     */
    private function validatedText(ArticleFormDTO $form, ?LibraryText $article): ?string
    {
        $text = $form->text !== null ? trim($form->text) : null;
        $data = ['name' => trim($form->name)];
        $rules = ['name' => [new NotEmpty(__('You have not entered the name'))]];
        if ($text !== null) {
            $data['text'] = $text;
            $rules['text'] = [new NotEmpty(__('You have not entered text'))];
        }
        $result = $this->validator->validate($data, $rules);
        if ($form->meta !== null) {
            $result = $result->merge($this->metaValidator->validate($form->meta));
        }

        // An article left where it was is saved even if its section is gone: its author cannot choose another.
        $moved = $article === null || $form->sectionId !== (int) $article->getAttribute('cat_id');
        if ($moved && ! $this->sectionTree->read()->holdsArticles($form->sectionId)) {
            $result = $result->withError('section', __('Choose a section of articles'));
        }

        $result->throwIfInvalid(static fn (array $errors): ArticleFormException => new ArticleFormException($errors));

        return $text;
    }

    private function withAttachments(LibraryText $article, ArticleFormDTO $form): SavedArticleDTO
    {
        $id = (int) $article->getKey();
        $hashtags = new Hashtags($id);
        $hashtags->delTags();
        $hashtags->addTags(array_filter(array_map('trim', explode(',', $form->tags))));

        $coverSaved = true;
        if ($form->coverPath !== null) {
            try {
                $this->covers->replace($id, $form->coverPath);
            } catch (Throwable) {
                $coverSaved = false;
            }
        }

        return new SavedArticleDTO($article, $coverSaved);
    }
}
