<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Comments;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Identity;
use Johncms\Comments\CommentAudienceInterface;
use Johncms\Comments\CommentSubjectDTO;
use Johncms\Comments\CommentSubjectInterface;
use Johncms\Modules\Library\Application\Controllers\ArticleController;
use Johncms\Modules\Library\Application\Services\ArticleTextRenderer;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryCategoryPathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Application\Services\Tree;
use Johncms\Modules\Library\Domain\Repository\LibrarySettingsRepositoryInterface;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;

/**
 * An article of the library, discussed through the comments of the core under the last page of its
 * text, where the reader ends; the address of the discussion and every action in it lead there.
 *
 * An article awaiting moderation is discussed by the moderators only. The one who uploaded it
 * removes the comments under it; the ban of the library closes its discussions too. An article
 * whose comments were switched off is still read with what it has, and takes no new ones; so is
 * every article while the settings of the library keep the comments off.
 */
final readonly class LibraryCommentSubject implements CommentSubjectInterface, CommentAudienceInterface
{
    public const string TYPE = 'library';

    /** The full ban, the ban of the comments and the ban of the library. */
    private const array BANS = [1, 10, 15];

    public function __construct(
        private AccessCheckerInterface $access,
        private LibraryTextRepositoryInterface $articles,
        private LibraryArticlePathService $articlePaths,
        private LibraryCategoryPathService $categoryPaths,
        private ArticleTextRenderer $textRenderer,
        private LibrarySettingsRepositoryInterface $settings,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function find(int $id): ?CommentSubjectDTO
    {
        $article = $this->articles->findById($id);
        if ($article === null || (! $article->getAttribute('premod') && ! $this->access->allows(LibraryPermissions::MODERATE))) {
            return null;
        }

        $url = $this->articlePaths->getArticleUrl($article);
        $ownerId = (int) $article->getAttribute('uploader_id');
        $name = (string) $article->getAttribute('name');

        return new CommentSubjectDTO(
            type: self::TYPE,
            id: $id,
            title: $name,
            url: $url,
            discussionUrl: '/library/article/' . $id . '/comments',
            ownerId: $ownerId > 0 ? $ownerId : null,
            open: $this->settings->commentsEnabled() && $article->getAttribute('comments'),
            ownerCanDelete: true,
            bans: self::BANS,
            breadcrumbs: [
                ['name' => d__('library', 'Library'), 'url' => '/library/'],
                ...$this->sections((int) $article->getAttribute('cat_id')),
                ['name' => $name, 'url' => $url],
            ],
            embeddedIn: $this->lastPartUrl($url, (string) $article->getAttribute('text')),
        );
    }

    public function visibleTo(Identity $identity, int $id): bool
    {
        $article = $this->articles->findById($id);

        return $article !== null
            && ($article->getAttribute('premod') || $this->access->allowsFor($identity, LibraryPermissions::MODERATE));
    }

    public function hiddenIds(): array
    {
        return $this->access->allows(LibraryPermissions::MODERATE) ? [] : $this->articles->getUnpublishedIds();
    }

    public function commentsChanged(int $id, int $delta): void
    {
        $this->articles->changeCommentCount($id, $delta);
    }

    public function discussionViewed(CommentSubjectDTO $subject): void
    {
        // Nothing is marked as unread for the uploader of an article.
    }

    /** The page of the text the discussion is shown under. */
    public function lastPartUrl(string $articleUrl, string $text): string
    {
        $parts = $this->textRenderer->countPages($text);

        return $parts > 1 ? $articleUrl . '?' . ArticleController::PART . '=' . $parts : $articleUrl;
    }

    /**
     * @return list<array{name: string, url: string}>
     */
    private function sections(int $sectionId): array
    {
        if ($sectionId < 1) {
            return [];
        }

        $sections = [];
        foreach ((new Tree($sectionId))->processNavPanel()->result() as $section) {
            $sections[] = [
                'name' => (string) $section['name'],
                'url'  => $this->categoryPaths->getCategoryUrlById((int) $section['id']) ?? '/library/',
            ];
        }

        return $sections;
    }
}
