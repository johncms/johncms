<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\Controllers\System;

use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Http\View\ViewResponse;
use Johncms\Modules\Admin\Application\Services\SystemUpdateSteps;
use Johncms\Modules\Admin\Application\UseCases\RunSystemUpdateStepUseCase;
use Johncms\NavChain;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Finishes the update of the site after its files have been replaced: one button, no console. */
final readonly class SystemUpdateController
{
    private const string URL = '/admin/update';

    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private SystemUpdateSteps $steps,
        private RunSystemUpdateStepUseCase $runStep,
    ) {
    }

    public function index(): ViewResponse
    {
        $title = __('System update');
        $this->navChain->add(__('Maintenance'), '/admin/maintenance');
        $this->navChain->add($title);

        return new ViewResponse('@admin/system-update.twig', [
            'title'       => $title,
            'page_title'  => $title,
            'sys_menu'    => ['maintenance' => true],
            'update'      => $this->steps->overview(),
            'form_action' => self::URL . '/run',
            'status_url'  => self::URL . '/status',
        ]);
    }

    public function run(Request $request): never
    {
        // The session file stays locked while the request holds it, and every other page of the
        // administrator, the status of this very update included, would wait for minutes.
        $this->session->save();

        // The work goes on when the browser or the web server gives up waiting. A hosting that
        // forbids changing the limit stops it anyway, and the next run continues.
        $ignoredAbort = ignore_user_abort(true);
        set_time_limit(0);

        try {
            $this->runStep->execute($request->body('command'));
        } finally {
            ignore_user_abort((bool) $ignoredAbort);
        }

        redirect(self::URL);
    }

    public function status(): JsonResponse
    {
        return new JsonResponse(['running' => $this->steps->isRunning()], headers: ['Cache-Control' => 'no-store']);
    }
}
