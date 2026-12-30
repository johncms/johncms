<?php

declare(strict_types=1);

namespace Johncms\Smilies\Domain;

use Illuminate\Database\Eloquent\Collection;

interface SmileyRepositoryInterface
{
    /**
     * Every set in its order, with the number of its smilies.
     *
     * @return Collection<int, SmileySet>
     */
    public function getSets(): Collection;

    /**
     * Every set in its order, with its smilies and their codes, the hidden ones included.
     *
     * @return Collection<int, SmileySet>
     */
    public function getSetsWithSmilies(): Collection;

    public function findSet(int $id): ?SmileySet;

    /** @param array<string, string> $names By the code of the language. */
    public function createSet(array $names, bool $staff, bool $active): SmileySet;

    /** @param array<string, string> $names By the code of the language; the former ones are replaced. */
    public function updateSet(SmileySet $set, array $names, bool $staff, bool $active): void;

    /** @param list<int> $ids The sets in the order they are to stand. */
    public function saveOrder(array $ids): void;

    /** Deletes the set, its smilies and their codes; the files are not touched. */
    public function deleteSet(int $id): void;

    public function countSmilies(int $setId): int;

    /**
     * With their codes.
     *
     * @return Collection<int, Smiley>
     */
    public function getSmilies(int $setId, ?int $limit = null, int $offset = 0): Collection;

    /**
     * Of the given smilies, those of the set, with their codes.
     *
     * @param list<int> $ids
     * @return Collection<int, Smiley>
     */
    public function getSmiliesByIds(int $setId, array $ids): Collection;

    public function findSmiley(int $id): ?Smiley;

    /**
     * @param list<string> $otherCodes
     * @param string|null  $still      The path of the same picture without the motion.
     */
    public function addSmiley(int $setId, string $path, string $code, array $otherCodes = [], ?string $still = null): Smiley;

    /** A new picture takes the place of the still one as well. */
    public function updateSmiley(Smiley $smiley, int $setId, string $path, bool $active): void;

    /**
     * @param string       $main   The code the editor inserts.
     * @param list<string> $others
     */
    public function replaceCodes(int $smileyId, string $main, array $others): void;

    /** @param list<int> $ids */
    public function setActive(array $ids, bool $active): void;

    /** @param list<int> $ids */
    public function moveSmilies(array $ids, int $setId): void;

    /** @param list<int> $ids */
    public function deleteSmilies(array $ids): void;

    public function isImported(string $source): bool;

    public function markImported(string $source): void;
}
