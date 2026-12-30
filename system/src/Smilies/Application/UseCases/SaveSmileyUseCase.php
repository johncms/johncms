<?php

declare(strict_types=1);

namespace Johncms\Smilies\Application\UseCases;

use Johncms\Database\TransactionManagerInterface;
use Johncms\Http\UploadedFileDTO;
use Johncms\Smilies\Application\DTO\SmileyFormDTO;
use Johncms\Smilies\Application\Exceptions\SmileyFormException;
use Johncms\Smilies\Domain\Smiley;
use Johncms\Smilies\Domain\SmileyFilesInterface;
use Johncms\Smilies\Domain\SmileyPictureException;
use Johncms\Smilies\Domain\SmileyRepositoryInterface;
use Johncms\Smilies\SmileyCodeFormat;
use Johncms\Smilies\SmiliesMap;
use Throwable;

/**
 * Changes a smiley. The main code that is replaced stays with it as one of the others: the texts
 * written with it, the reactions and the sets of the members keep working.
 */
final readonly class SaveSmileyUseCase
{
    public const int MAX_OTHER_CODES = 20;

    public function __construct(
        private SmileyRepositoryInterface $repository,
        private SmileyFilesInterface $files,
        private SmiliesMap $map,
        private TransactionManagerInterface $transactions,
    ) {
    }

    /** @throws SmileyFormException */
    public function execute(Smiley $smiley, SmileyFormDTO $form): void
    {
        $formerMain = $smiley->mainCode();
        $main = SmileyCodeFormat::normalize($form->code);
        $others = array_map(SmileyCodeFormat::normalize(...), $form->otherCodes);
        if ($main !== $formerMain && $formerMain !== '') {
            $others[] = $formerMain;
        }
        $others = array_values(array_diff(array_unique(array_filter($others, static fn (string $code): bool => $code !== '')), [$main]));

        $errors = array_filter([
            'code'        => $main === '' ? [d__('system', 'The code is needed')] : $this->codeErrors($smiley, [$main]),
            'other_codes' => count($others) > self::MAX_OTHER_CODES
                ? [sprintf(d__('system', 'A smiley may have %d other codes at most'), self::MAX_OTHER_CODES)]
                : $this->codeErrors($smiley, $others),
            'set'         => $this->repository->findSet($form->setId) === null ? [d__('system', 'Choose the category')] : [],
        ]);
        if ($errors !== []) {
            throw new SmileyFormException($errors);
        }

        $formerPath = $smiley->path;
        $formerFiles = array_filter([$smiley->path, $smiley->still]);
        $path = $form->picture === null ? $formerPath : $this->storePicture($form->picture);

        try {
            $this->transactions->run(function () use ($smiley, $form, $main, $others, $path, $formerPath, $formerFiles): void {
                $this->repository->updateSmiley($smiley, $form->setId, $path, $form->active);
                $this->repository->replaceCodes($smiley->id, $main, $others);
                $this->map->refresh();
                if ($path !== $formerPath) {
                    $this->transactions->afterCommit(fn () => $this->files->delete($formerFiles));
                }
            });
        } catch (Throwable $exception) {
            if ($path !== $formerPath) {
                $this->files->delete([$path]);
            }

            throw $exception;
        }
    }

    /**
     * A code the smiley has already is not checked: one that came from a folder may be written in a
     * way the form would not take.
     *
     * @param list<string> $codes
     * @return list<string>
     */
    private function codeErrors(Smiley $smiley, array $codes): array
    {
        $errors = [];
        foreach (array_diff($codes, [$smiley->mainCode(), ...$smiley->otherCodes()]) as $code) {
            if (! SmileyCodeFormat::isValid($code)) {
                $errors[] = sprintf(d__('system', '%s cannot be a code: write a name between colons, such as :cat:, or a short sign after a colon, such as :D'), $code);
            } elseif ($this->map->isTaken($code, $smiley->path)) {
                $errors[] = sprintf(d__('system', 'The code %s belongs to another smiley'), $code);
            }
        }

        return $errors;
    }

    /** @throws SmileyFormException */
    private function storePicture(UploadedFileDTO $picture): string
    {
        try {
            if ($picture->isValid()) {
                return $this->files->add($picture->tmpPath);
            }
        } catch (SmileyPictureException) {
            // Told below, the same as a file the server did not take.
        }

        throw new SmileyFormException(['picture' => [sprintf(
            d__('system', 'The picture was not taken: a GIF, PNG, JPG or WebP file is needed, up to %1$d × %1$d pixels and %2$s'),
            SmileyFilesInterface::MAX_SIDE,
            format_size(SmileyFilesInterface::MAX_BYTES),
        )]]);
    }
}
