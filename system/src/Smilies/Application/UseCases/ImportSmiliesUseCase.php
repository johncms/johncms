<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Smilies\Application\DTO\SmileyImportSourceDTO;
use Johncms\Smilies\Application\SmileyImportSources;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyPictureException;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmiliesMap;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills the smilies from the folders, each folder once: a set the administrator has changed or
 * deleted since is left alone by every later update of the site.
 */
final readonly class ImportSmiliesUseCase
{
    public function __construct(
        private SmileyImportSources $sources,
        private SmileyRepositoryInterface $repository,
        private SmileyFilesInterface $files,
        private SmiliesMap $map,
        private TransactionManagerInterface $transactions,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(): void
    {
        $new = array_filter($this->sources->keys(), fn (string $key): bool => ! $this->repository->isImported($key));
        if ($new === []) {
            return;
        }

        // The kept map may be of another database: one restored from a copy, or filled by hand.
        $this->map->refresh();
        $sources = array_filter($this->sources->all(), static fn (SmileyImportSourceDTO $source): bool => in_array($source->key, $new, true));
        $codes = $this->codes($sources);
        $paths = [];

        try {
            foreach ($codes as $file => $code) {
                try {
                    $paths[$file] = $this->files->add($file, limited: false);
                } catch (SmileyPictureException $exception) {
                    // One broken picture must not stop the update of the site.
                    $this->logger->warning('A smiley was not imported.', ['file' => $file, 'exception' => $exception]);
                }
            }

            $this->transactions->run(function () use ($sources, $codes, $paths): void {
                foreach ($sources as $source) {
                    $files = array_intersect_key($source->files, $paths);
                    // Nothing to take yet: the next update looks into the folder again.
                    if ($files === []) {
                        continue;
                    }

                    $set = $this->repository->createSet($source->names, $source->staff, true);
                    foreach (array_keys($files) as $file) {
                        $this->repository->addSmiley($set->id, $paths[$file], $codes[$file]);
                    }
                    $this->repository->markImported($source->key);
                }
                $this->map->refresh();
            });
        } catch (Throwable $exception) {
            $this->files->delete($paths);

            throw $exception;
        }
    }

    /**
     * Gives every picture a code of its own. The same name in several folders used to draw the
     * picture of the last one, and still does; the others get a number. A smiley of the staff gives
     * way to those of everyone, which most of the texts hold.
     *
     * @param array<SmileyImportSourceDTO> $sources
     * @return array<string, string> By the path of the file.
     */
    private function codes(array $sources): array
    {
        $wanted = [];
        foreach ([true, false] as $staff) {
            $group = [];
            foreach ($sources as $source) {
                if ($source->staff === $staff) {
                    $group += $source->files;
                }
            }
            // The folders were read by their names, and the later one replaced the earlier.
            ksort($group);
            $wanted += $group;
        }

        $codes = [];
        $used = [];
        $clashing = [];
        foreach (array_reverse($wanted, true) as $file => $code) {
            if (isset($used[$code]) || $this->map->isTaken($code)) {
                $clashing[$file] = $code;
            } else {
                $codes[$file] = $code;
                $used[$code] = true;
            }
        }
        // After the rest, so that a number never takes the code another picture came with.
        foreach ($clashing as $file => $code) {
            $free = SmileyCodeFormat::firstFree($code, fn (string $candidate): bool => isset($used[$candidate]) || $this->map->isTaken($candidate));
            $codes[$file] = $free;
            $used[$free] = true;
        }

        return $codes;
    }
}
