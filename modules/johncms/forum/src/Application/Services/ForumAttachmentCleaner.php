<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Modules\Forum\Domain\Repository\ForumFileRepositoryInterface;
use Johncms\Modules\Forum\Domain\Storage\ForumAttachmentStorageInterface;
use Johncms\Storage\StorageException;
use Psr\Log\LoggerInterface;

/**
 * Takes the attachments of deleted posts off the disk. Called once their rows are gone for good:
 * a file deleted earlier would be lost to a post whose deletion failed.
 *
 * A name some row still points at is left alone: old posts share a file now and then.
 */
final readonly class ForumAttachmentCleaner
{
    public function __construct(
        private ForumFileRepositoryInterface $files,
        private ForumAttachmentStorageInterface $attachments,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $filenames
     */
    public function deleteUnused(array $filenames): void
    {
        $filenames = array_values(array_unique($filenames));

        foreach (array_diff($filenames, $this->files->filterKnownNames($filenames)) as $filename) {
            try {
                $this->attachments->delete($filename);
            } catch (StorageException $exception) {
                // The posts are gone already, and the other files are still to go. What is left
                // is what forum:cleanup-orphan-files picks up.
                $this->logger->error('Could not remove a forum attachment from its disk.', [
                    'filename'  => $filename,
                    'exception' => $exception,
                ]);
            }
        }
    }
}
