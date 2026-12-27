<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules;

/**
 * What an operation on a module actually did, step by step.
 *
 * Installing is half a dozen things in a row — migrations, hooks, permissions, caches — and any of
 * them can be the one that failed. A boolean would leave the person guessing; this is what the
 * console prints and what the admin panel shows.
 */
final class ModuleOperationResult
{
    /** @var list<array{step: ModuleMessage, outcome: string, detail: ModuleMessage|null}> */
    private array $steps = [];

    private bool $failed = false;

    public function done(ModuleMessage $step, ?ModuleMessage $detail = null): self
    {
        $this->steps[] = ['step' => $step, 'outcome' => 'done', 'detail' => $detail];

        return $this;
    }

    public function skipped(ModuleMessage $step, ?ModuleMessage $detail = null): self
    {
        $this->steps[] = ['step' => $step, 'outcome' => 'skipped', 'detail' => $detail];

        return $this;
    }

    public function failed(ModuleMessage $step, ModuleMessage $reason): self
    {
        $this->steps[] = ['step' => $step, 'outcome' => 'failed', 'detail' => $reason];
        $this->failed = true;

        return $this;
    }

    /** Continues with the steps of another operation. */
    public function append(self $operation): self
    {
        $this->steps = [...$this->steps, ...$operation->steps];
        $this->failed = $this->failed || $operation->failed;

        return $this;
    }

    public function isSuccessful(): bool
    {
        return ! $this->failed;
    }

    /**
     * In English, for the log and the console.
     *
     * @return list<array{step: string, outcome: string, detail: string|null}>
     */
    public function steps(): array
    {
        return array_map(
            static fn (array $step): array => [
                'step'    => (string) $step['step'],
                'outcome' => $step['outcome'],
                'detail'  => $step['detail'] === null ? null : (string) $step['detail'],
            ],
            $this->steps
        );
    }

    /**
     * In the language of the administrator, for the panel.
     *
     * @return list<array{step: string, outcome: string, detail: string|null}>
     */
    public function translatedSteps(): array
    {
        return array_map(
            static fn (array $step): array => [
                'step'    => $step['step']->translated(),
                'outcome' => $step['outcome'],
                'detail'  => $step['detail']?->translated(),
            ],
            $this->steps
        );
    }

    /**
     * The reason it failed, for a caller that only needs the sentence.
     */
    public function error(): ?ModuleMessage
    {
        foreach ($this->steps as $step) {
            if ($step['outcome'] === 'failed') {
                return $step['detail'];
            }
        }

        return null;
    }
}
