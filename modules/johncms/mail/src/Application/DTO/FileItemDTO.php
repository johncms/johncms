<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\DTO;

/** A file that came with a message of the current user's conversations. */
final readonly class FileItemDTO
{
    public function __construct(
        public int $messageId,
        public int $authorId,
        public string $authorName,
        /** The other participant of the conversation the file came in. */
        public int $peerId,
        public string $peerName,
        public string $fileName,
        public int $fileSize,
        public int $downloadCount,
    ) {
    }
}
