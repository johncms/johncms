<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Modules\Admin\Application\DTO\ReactionSettingsDTO;
use Johncms\Modules\Admin\Domain\Exceptions\ConfigWriteException;
use Johncms\Modules\Admin\Domain\Repository\SystemConfigRepositoryInterface;
use Johncms\Reactions\ReactionCatalog;
use Johncms\Reactions\ReactionSettings;

/**
 * Keeps the settings of the reactions. Only the smilies a member could put are kept, each once and
 * no more than the picker holds; the numbers stay between one and that size.
 */
final readonly class UpdateReactionSettingsUseCase
{
    public function __construct(
        private SystemConfigRepositoryInterface $configRepository,
        private ReactionCatalog $catalog,
    ) {
    }

    /**
     * @throws ConfigWriteException
     */
    public function execute(ReactionSettingsDTO $dto): void
    {
        $candidates = $this->catalog->candidates();
        $allowed = array_values(array_unique(array_filter($dto->allowed, static fn (string $code): bool => isset($candidates[$code]))));

        $config = $this->configRepository->getJohncms();
        $config['reactions'] = [
            'enabled'       => $dto->enabled,
            'allowed'       => array_slice($allowed, 0, ReactionSettings::MAX_ALLOWED),
            'max_kinds'     => $this->clamp($dto->maxKinds),
            'visible_chips' => $this->clamp($dto->visibleChips),
        ];

        $this->configRepository->saveJohncms($config);
    }

    private function clamp(int $value): int
    {
        return max(1, min(ReactionSettings::MAX_ALLOWED, $value));
    }
}
