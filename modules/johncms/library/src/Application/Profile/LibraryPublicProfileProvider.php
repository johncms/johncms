<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Profile;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Library\Application\Services\LibraryArticlePathService;
use Johncms\Modules\Library\Application\Services\LibraryPermissions;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\View\Profile\PublicProfileBlock;
use Johncms\View\Profile\PublicProfileList;
use Johncms\View\Profile\PublicProfileProviderInterface;

/**
 * The articles of a member in the card guests see.
 */
final readonly class LibraryPublicProfileProvider implements PublicProfileProviderInterface
{
    private const int ARTICLES = 10;

    public function __construct(
        private AccessCheckerInterface $accessChecker,
        private LibraryTextRepositoryInterface $articles,
        private LibraryArticlePathService $paths,
        private DateFormatterInterface $dates,
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function publicProfile(int $userId): ?PublicProfileBlock
    {
        if (! $this->accessChecker->allows(LibraryPermissions::VIEW)) {
            return null;
        }

        $links = [];
        foreach ($this->articles->getPublishedByAuthor($userId, self::ARTICLES) as $article) {
            $links[] = [
                'title' => (string) $article->getAttribute('name'),
                'url'   => $this->paths->getArticleUrl($article),
                'date'  => $this->dates->day((int) $article->getAttribute('time')),
                'text'  => $this->excerpt->of((string) $article->getAttribute('announce'))
                    ?: $this->excerpt->of((string) $article->getAttribute('beginning')),
            ];
        }
        if ($links === []) {
            return null;
        }

        $count = $this->articles->countPublishedByAuthor($userId);

        return new PublicProfileBlock(
            written: $count,
            figures: [
                [
                    'label' => dn__('library', 'library article', 'library articles', $count),
                    'short' => dn__('library', 'article', 'articles', $count),
                    'count' => $count,
                ],
            ],
            lists:   [new PublicProfileList(title: d__('library', 'Articles in the library'), icon: 'book-open', links: $links)],
            weight:  20,
        );
    }
}
