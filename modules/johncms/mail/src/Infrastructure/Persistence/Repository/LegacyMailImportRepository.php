<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Infrastructure\Persistence\Repository;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Query\Builder;
use Johncms\Files\FilePathLockInterface;
use Johncms\Files\FileStore;
use Johncms\Files\StoredFileDTO;
use Johncms\Modules\Mail\Domain\Repository\DialogRepositoryInterface;
use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use RuntimeException;
use Throwable;

final readonly class LegacyMailImportRepository implements LegacyMailImportRepositoryInterface
{
    public function __construct(
        private DialogRepositoryInterface $dialogs,
        private FileStore $files,
        private FilePathLockInterface $locks,
    ) {
    }

    public function run(): array
    {
        return $this->locks->synchronized('mail', 'legacy-import', $this->importBatches(...));
    }

    /** @return array<string, int> */
    private function importBatches(): array
    {
        $checkpoint = Capsule::table('mail_import_checkpoint')->where('id', 1)->first();
        $time = (int) ($checkpoint->last_legacy_time ?? 0);
        $id = (int) ($checkpoint->last_legacy_id ?? 0);
        $report = $checkpoint === null ? [
            'imported'       => 0,
            'system'         => 0,
            'spam'           => 0,
            'unknown_users'  => 0,
            'missing_files'  => 0,
            'size_mismatch'  => 0,
            'legacy_subject' => 0,
        ] : json_decode(json: (string) $checkpoint->report, associative: true, flags: JSON_THROW_ON_ERROR);

        do {
            $batch = Capsule::table('cms_mail')
                ->where(static function (Builder $query) use ($time, $id): void {
                    $query->where('time', '>', $time)->orWhere(static function (Builder $sameTime) use ($time, $id): void {
                        $sameTime->where('time', $time)->where('id', '>', $id);
                    });
                })
                ->orderBy('time')
                ->orderBy('id')
                ->limit(250)
                ->get();

            $participants = $batch->pluck('user_id')->merge($batch->pluck('from_id'))->unique()->all();
            $known = $participants === [] ? [] : array_fill_keys(
                Capsule::table('users')->whereIn('id', $participants)->pluck('id')->all(),
                true,
            );
            foreach ($batch as $row) {
                $time = (int) $row->time;
                $id = (int) $row->id;
                $report = $this->importRow($row, $report, $known, $time, $id);
            }
        } while ($batch->isNotEmpty());

        return $report;
    }

    /**
     * @param array<string, int> $report
     * @param array<int, true> $known
     * @return array<string, int>
     */
    private function importRow(object $row, array $report, array $known, int $time, int $id): array
    {
        $author = (int) $row->user_id;
        $recipient = (int) $row->from_id;
        $file = null;
        $category = match (true) {
            (bool) $row->sys => 'system',
            (bool) $row->spam => 'spam',
            $author === $recipient || ! isset($known[$author], $known[$recipient]) => 'unknown_users',
            default => 'imported',
        };
        $report[$category]++;
        if ($category === 'imported' && (string) $row->them !== '') {
            $report['legacy_subject']++;
        }

        if ($category === 'imported' && (string) $row->file_name !== '') {
            $file = $this->importAttachment((string) $row->file_name);
            if ($file === null) {
                $report['missing_files']++;
            } elseif ($file->size !== (int) $row->size) {
                $report['size_mismatch']++;
            }
        }

        try {
            Capsule::connection()->transaction(function () use ($row, $report, $category, $file, $author, $recipient, $time, $id): void {
                if ($category === 'imported') {
                    $this->recordMessage($row, $author, $recipient, $time, $id, $file?->id);
                }
                Capsule::table('mail_import_checkpoint')->updateOrInsert(['id' => 1], [
                    'last_legacy_time' => $time,
                    'last_legacy_id'   => $id,
                    'report'           => json_encode($report, JSON_THROW_ON_ERROR),
                ]);
            });
        } catch (Throwable $exception) {
            if ($file !== null) {
                $this->files->delete($file->id);
            }

            throw $exception;
        }

        return $report;
    }

    private function recordMessage(object $row, int $author, int $recipient, int $time, int $legacyId, ?int $fileId): void
    {
        $messageId = $this->dialogs->append($author, $recipient, (string) $row->text, $time, $fileId);
        Capsule::table('mail_messages')->where('id', $messageId)->update([
            'legacy_id'      => $legacyId,
            'download_count' => max(0, (int) $row->count),
        ]);

        $dialogId = $this->dialogs->dialogIdFor($author, $recipient);
        if ($dialogId === null) {
            throw new RuntimeException('Unable to find the imported dialogue.');
        }
        if ($row->read) {
            $this->dialogs->markRead($dialogId, $recipient, $messageId);
        }
        $hiddenFor = (int) $row->delete;
        if ($hiddenFor === $author || $hiddenFor === $recipient) {
            $other = $hiddenFor === $author ? $recipient : $author;
            $this->dialogs->hide($hiddenFor, $other, $messageId);
        }
    }

    private function importAttachment(string $name): ?StoredFileDTO
    {
        $name = basename($name);
        $path = UPLOAD_PATH . 'mail/' . $name;
        if (! is_file($path)) {
            return null;
        }

        $expected = hash_file('sha256', $path);
        $file = $this->files->storeLocalFile(localPath: $path, directory: 'attachments', name: $name, disk: 'mail');

        try {
            $copy = $this->files->openStream($file->id);
            if ($copy === null) {
                throw new RuntimeException('Unable to read the imported mail attachment.');
            }
            try {
                $hash = hash_init('sha256');
                $bytes = hash_update_stream($hash, $copy->stream);
                if ($expected === false || $bytes !== $file->size || hash_final($hash) !== $expected) {
                    throw new RuntimeException('Mail attachment failed checksum or size verification: ' . $name);
                }
            } finally {
                fclose($copy->stream);
            }
        } catch (Throwable $exception) {
            $this->files->delete($file->id);

            throw $exception;
        }

        return $file;
    }
}
