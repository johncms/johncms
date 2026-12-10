<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Http\View\ViewResponse;
use Johncms\Http\Pagination\Pagination;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Modules\Profile\Application\DTO\BanHistoryDTO;
use Johncms\Modules\Profile\Application\Exceptions\ProfileAccessForbiddenException;
use Johncms\Modules\Profile\Application\Exceptions\ProfileNotFoundException;
use Johncms\Modules\Profile\Application\UseCases\GetBanFormContextUseCase;
use Johncms\Modules\Profile\Application\UseCases\GetBanHistoryUseCase;
use Johncms\Modules\Profile\Application\Services\ProfileBreadcrumb;
use Johncms\NavChain;
use Johncms\Http\Request;
use Johncms\Http\Session;
use Johncms\Users\Bans\BanAccess;
use Johncms\Users\Bans\BanException;
use Johncms\Users\Bans\BanManager;
use Johncms\Users\Bans\BanNotFoundException;
use Johncms\Users\User;
use Symfony\Component\HttpFoundation\Response;

final readonly class BanController
{
    public function __construct(
        private NavChain $navChain,
        private ProfileBreadcrumb $profileBreadcrumb,
        private Session $session,
        private CurrentUser $currentUser,
        private BanAccess $banAccess,
        private GetBanHistoryUseCase $getBanHistoryUseCase,
        private GetBanFormContextUseCase $getBanFormContextUseCase,
        private BanManager $bans,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
    ) {
    }

    public function history(int $id): ViewResponse
    {
        try {
            $pagination = $this->paginationFactory->create($this->getBanHistoryUseCase->count($id));

            $pageRedirect = $this->paginationGuard->redirect($pagination);
            if ($pageRedirect !== null) {
                redirect($pageRedirect->url, $pageRedirect->status);
            }

            $dto = $this->getBanHistoryUseCase->getPage($id, $pagination->getPerPage(), $pagination->getOffset());
        } catch (ProfileNotFoundException $e) {
            return $this->renderError($e->getMessage());
        }

        return $this->renderHistory($id, $dto, $pagination);
    }

    public function createForm(int $id): ViewResponse
    {
        try {
            $target = $this->getBanFormContextUseCase->execute($id);
        } catch (ProfileNotFoundException $e) {
            return $this->renderError($e->getMessage());
        } catch (ProfileAccessForbiddenException $e) {
            return $this->renderError($e->getMessage(), 403);
        }

        return $this->renderForm($target);
    }

    public function create(Request $request, int $id): ViewResponse
    {
        try {
            $target = $this->getBanFormContextUseCase->execute($id);
        } catch (ProfileNotFoundException $e) {
            return $this->renderError($e->getMessage());
        } catch (ProfileAccessForbiddenException $e) {
            return $this->renderError($e->getMessage(), 403);
        }

        try {
            $this->bans->apply(
                $target,
                $request->bodyInt('term'),
                $request->bodyInt('time'),
                $request->bodyInt('timeval'),
                $request->body('reason', ''),
            );
        } catch (BanException $e) {
            return $this->renderResult($e->getMessage(), 'alert-danger', '/profile/' . $id);
        }

        $this->session->flash('profile.view.message', __('User banned'));
        redirect('/profile/' . $id);
    }


    public function cancel(int $id, int $banId): ViewResponse
    {
        if ($error = $this->liftGuard($id)) {
            return $error;
        }

        try {
            $ban = $this->bans->findActive($id, $banId);
        } catch (BanNotFoundException) {
            return $this->renderError(__('Wrong data'));
        } catch (BanException $e) {
            return $this->renderError($e->getMessage());
        }

        $this->bans->lift($ban);

        $this->session->flash('profile.bans.message', __('Ban terminated'));
        redirect('/profile/' . $id . '/bans');
    }


    public function delete(int $id, int $banId): ViewResponse
    {
        if ($error = $this->destroyGuard($id)) {
            return $error;
        }

        try {
            $ban = $this->bans->find($id, $banId);
        } catch (BanNotFoundException) {
            return $this->renderError(__('Wrong data'));
        }

        $this->bans->delete($ban);

        $this->session->flash('profile.bans.message', __('Ban deleted'));
        redirect('/profile/' . $id . '/bans');
    }


    public function clear(int $id): ViewResponse
    {
        if ($error = $this->destroyGuard($id)) {
            return $error;
        }

        $this->bans->clearHistory($id);

        $this->session->flash('profile.bans.message', __('Violations history cleared'));
        redirect('/profile/' . $id . '/bans');
    }

    private function renderHistory(int $profileId, BanHistoryDTO $dto, Pagination $pagination): ViewResponse
    {
        $title = __('Violations History');

        $this->profileBreadcrumb->add($profileId, $dto->userName);
        $this->navChain->add($title);

        return new ViewResponse(
            '@profile/public/ban-history.twig',
            [
                'title'             => $title,
                'page_title'        => $title,
                'user_name'         => $dto->userName,
                'items'             => $dto->items,
                'total'             => $pagination->getTotal(),
                'pagination'        => $pagination->hasPages() ? $pagination->render() : null,
                'clear_history_url' => $dto->clearHistoryUrl,
                'back_url'          => $dto->backUrl,
                'success_message'   => $this->session->getFlash('profile.bans.message'),
            ]
        );
    }

    private function renderForm(User $target): ViewResponse
    {
        $title = __('Ban the User');

        $this->profileBreadcrumb->add($target->id, $target->name);
        $this->navChain->add($title);

        return new ViewResponse(
            '@profile/public/ban.twig',
            [
                'field_height' => $this->currentUser->user()->config->fieldHeight,
                'title'        => $title,
                'page_title'   => $title,
                'form_action'  => '/profile/' . $target->id . '/bans/new',
                'back_url'     => '/profile/' . $target->id,
                'user_login'   => $target->name,
            ]
        );
    }


    private function renderResult(string $message, string $type, string $backUrl, ?string $title = null): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'    => $title ?? __('Ban the User'),
                'type'     => $type,
                'message'  => $message,
                'back_url' => $backUrl,
            ]
        );
    }

    private function renderError(string $message, int $statusCode = 200): ViewResponse
    {
        return new ViewResponse(
            '@theme/pages/result.twig',
            [
                'title'   => __('Ban the User'),
                'type'    => 'alert-danger',
                'message' => $message,
            ],
            $statusCode
        );
    }

    private function liftGuard(int $targetId): ?ViewResponse
    {
        if (! $this->banAccess->mayLift($targetId)) {
            return $this->renderError(__('Wrong data'), 403);
        }

        return null;
    }

    private function destroyGuard(int $targetId): ?ViewResponse
    {
        if (! $this->banAccess->mayDestroy($targetId)) {
            return $this->renderError(__('Wrong data'), 403);
        }

        return null;
    }
}
