<?php

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\UseCases;

use Johncms\Comments\Application\CommentsService;
use Johncms\Modules\Library\Application\Comments\LibraryCommentSubject;
use Johncms\Modules\Library\Domain\Repository\LibraryTextRepositoryInterface;
use Johncms\Modules\Library\Domain\Storage\ArticleCoversInterface;

/**
 * Deletes articles of the library with the comments, tags, votes and covers of each.
 */
final readonly class DeleteArticlesUseCase
{
    public function __construct(
        private CommentsService $comments,
        private ArticleCoversInterface $covers,
        private LibraryTextRepositoryInterface $articles,
    ) {
    }

    /** @param list<int> $ids */
    public function execute(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->comments->deleteForSubjects(LibraryCommentSubject::TYPE, $ids);
        foreach ($ids as $id) {
            $this->covers->delete($id);
        }
        $this->articles->deleteMany($ids);
    }
}
