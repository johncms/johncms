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
 * Fills the smilies from the shipped sets and the former folders, each once: a set the
 * administrator has changed or deleted since is left alone by every later update of the site.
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
        $aliases = $this->aliases($sources, $codes);
        $stillOf = array_merge(...array_map(static fn (SmileyImportSourceDTO $source): array => $source->stills, array_values($sources)));
        $paths = [];
        $stills = [];

        try {
            foreach (array_keys($codes) as $file) {
                try {
                    $paths[$file] = $this->files->add($file, limited: false);
                    if (isset($stillOf[$file])) {
                        $stills[$file] = $this->files->add($stillOf[$file], limited: false);
                    }
                } catch (SmileyPictureException $exception) {
                    // One broken picture must not stop the update of the site.
                    $this->logger->warning('A smiley was not imported.', ['file' => $file, 'exception' => $exception]);
                }
            }

            $this->transactions->run(function () use ($sources, $codes, $aliases, $paths, $stills): void {
                foreach ($sources as $source) {
                    $files = array_intersect_key($source->files, $paths);
                    // Nothing to take yet: the next update looks into the folder again.
                    if ($files === []) {
                        continue;
                    }

                    $set = $this->repository->createSet($source->names, $source->staff, $source->active);
                    foreach (array_keys($files) as $file) {
                        $this->repository->addSmiley($set->id, $paths[$file], $codes[$file], $aliases[$file] ?? [], $stills[$file] ?? null);
                    }
                    $this->repository->markImported($source->key);
                }
                $this->map->refresh();
            });
        } catch (Throwable $exception) {
            $this->files->delete([...array_values($paths), ...array_values($stills)]);

            throw $exception;
        }
    }

    /**
     * Gives every picture a code of its own. The same name in several folders used to draw the
     * picture of the last one, and still does; the others get a number. A smiley of the staff gives
     * way to those of everyone, which most of the texts hold, and a shipped one to those the site
     * has: its texts were written with them.
     *
     * @param array<SmileyImportSourceDTO> $sources
     * @return array<string, string> By the path of the file.
     */
    private function codes(array $sources): array
    {
        $wanted = [];
        foreach ($sources as $source) {
            if ($source->shipped) {
                $wanted += $source->files;
            }
        }
        foreach ([true, false] as $staff) {
            $group = [];
            foreach ($sources as $source) {
                if (! $source->shipped && $source->staff === $staff) {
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

    /**
     * The former codes the shipped smilies take over, without those another picture of the site draws.
     *
     * @param array<SmileyImportSourceDTO> $sources
     * @param array<string, string>        $codes The main codes, by the path of the file.
     * @return array<string, list<string>> By the path of the file.
     */
    private function aliases(array $sources, array $codes): array
    {
        $used = array_flip($codes);
        $aliases = [];
        foreach ($sources as $source) {
            foreach ($source->aliases as $file => $wanted) {
                $aliases[$file] = array_values(array_filter(
                    $wanted,
                    fn (string $code): bool => ! isset($used[$code]) && ! $this->map->isTaken($code),
                ));
            }
        }

        return $aliases;
    }
}
