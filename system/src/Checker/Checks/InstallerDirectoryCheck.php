<?php

declare(strict_types=1);

namespace Johncms\Checker\Checks;

use Johncms\Checker\CheckProfile;
use Johncms\Checker\CheckSeverity;
use Johncms\Checker\CheckStatus;
use Johncms\Checker\DTO\CheckDefinitionDTO;
use Johncms\Checker\DTO\CheckResultDTO;
use Johncms\Checker\SystemCheckInterface;

/**
 * The installer stays closed on an installed site, but it is public code that has no use there,
 * and every update unpacked over the site brings it back. Shown on the dashboard as well, so the
 * reminder outlives the last step of the installation.
 */
final readonly class InstallerDirectoryCheck implements SystemCheckInterface
{
    public function __construct(private string $installerPath = PUBLIC_PATH . 'install')
    {
    }

    public static function definition(): CheckDefinitionDTO
    {
        return new CheckDefinitionDTO(
            id: 'security.installer',
            name: d__('system', 'Installer directory'),
            group: d__('system', 'Security'),
            icon: 'shield',
            profiles: [CheckProfile::Page, CheckProfile::Dashboard],
            order: 82,
        );
    }

    public function run(): array
    {
        $present = is_dir($this->installerPath);

        return [new CheckResultDTO(
            'security.installer',
            self::definition()->name,
            $present ? 'public/install/' : d__('system', 'Removed'),
            $present ? CheckStatus::Failed : CheckStatus::Passed,
            CheckSeverity::Warning,
            d__('system', 'The site is already installed, so the installer is not needed. Delete the public/install/ directory; it comes back with every update unpacked over the site.'),
        )];
    }
}
