<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Mail\Install;

use Johncms\Modules\Mail\Domain\Repository\LegacyMailImportRepositoryInterface;
use Johncms\Updates\SystemOperationContext;

class Installer extends \Johncms\Modules\Installer
{
    /**
     * Turns the letters of 9.x into conversations, with their attachments.
     *
     * The import resumes from where it stopped, so running the update again finishes an
     * interrupted one and adds nothing twice; once everything is imported it only checks that
     * nothing is left. The attachment directory of 9.x lies inside the document root, so it is
     * deleted once every letter has been imported.
     * The mail stays closed until the update completes, so no new message mixes into the history.
     */
    public function update(string $from, string $to): void
    {
        $report = di(LegacyMailImportRepositoryInterface::class)->run();
        if (array_sum($report) === 0) {
            return;
        }

        di(SystemOperationContext::class)->report(sprintf(
            'Legacy mail: %d imported; skipped %d system, %d spam, %d with unknown or the same users; '
            . '%d attachments missing, %d with a different size; %d had a subject; %d old files deleted.',
            $report['imported'],
            $report['system'],
            $report['spam'],
            $report['unknown_users'],
            $report['missing_files'],
            $report['size_mismatch'],
            $report['legacy_subject'],
            $report['removed_files'],
        ));
    }

    public function uninstall(): void
    {
    }
}
