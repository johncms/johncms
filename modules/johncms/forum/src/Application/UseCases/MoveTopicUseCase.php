<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Modules\Forum\Application\Exceptions\ForumNotFoundException;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumSectionRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumTopicRepositoryInterface;

final readonly class MoveTopicUseCase
{
    public function __construct(
        private ForumTopicRepositoryInterface $topicRepository,
        private ForumSectionRepositoryInterface $sectionRepository,
        private ForumFileRepositoryInterface $fileRepository,
        private TransactionManagerInterface $transactions,
    ) {
    }

    public function execute(ForumTopic $topic, int $targetSectionId): void
    {
        $targetSection = $this->sectionRepository->findById($targetSectionId);
        if ($targetSection === null || $targetSection->section_type !== 1) {
            throw new ForumNotFoundException('Section not found.');
        }

        $topic->section_id = $targetSection->id;
        $this->transactions->run(function () use ($topic, $targetSection): void {
            $this->topicRepository->save($topic);
            $this->fileRepository->moveTopicFiles($topic->id, (int) $targetSection->parent, $targetSection->id);
        });
    }
}
