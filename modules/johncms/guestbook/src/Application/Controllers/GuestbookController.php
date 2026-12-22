<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Controllers;

use Johncms\Auth\CurrentUser;
use Johncms\Captcha\CaptchaManager;
use Johncms\EditorUploads\EditorUploadBindException;
use Johncms\Http\CanonicalUrlBuilder;
use Johncms\Http\PageMeta;
use Johncms\Http\Pagination\PaginationFactory;
use Johncms\Http\Pagination\PaginationGuard;
use Johncms\Mentions\Exceptions\MentionLimitException;
use Johncms\Mentions\MentionGuard;
use Johncms\Modules\Guestbook\Application\Access\GuestbookAccess;
use Johncms\Modules\Guestbook\Application\DTO\CreateGuestbookEntryDTO;
use Johncms\Modules\Guestbook\Application\Forms\GuestbookForm;
use Johncms\Modules\Guestbook\Application\UseCases\CreateGuestbookEntryUseCase;
use Johncms\Modules\Guestbook\Application\UseCases\ListGuestbookEntriesUseCase;
use Johncms\NavChain;
use Johncms\Http\Environment;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Http\Session;
use Johncms\Validator\ValidatorInterface;

final readonly class GuestbookController
{
    public function __construct(
        private NavChain $navChain,
        private Session $session,
        private Environment $environment,
        private CurrentUser $currentUser,
        private GuestbookAccess $access,
        private ListGuestbookEntriesUseCase $guestbookEntries,
        private CreateGuestbookEntryUseCase $createEntry,
        private CaptchaManager $captcha,
        private GuestbookForm $form,
        private PaginationFactory $paginationFactory,
        private PaginationGuard $paginationGuard,
        private ValidatorInterface $validator,
        private MentionGuard $mentionGuard,
        private CanonicalUrlBuilder $canonicalUrls,
    ) {
    }

    public function __invoke(Request $request, bool $adminClub = false): ViewResponse
    {
        $pageTitle = $adminClub ? __('Admin Club') : __('Guestbook');
        $baseUrl = GuestbookPaths::feed($adminClub);
        $this->navChain->add($pageTitle, $baseUrl);

        if (! $this->access->canRead($adminClub)) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => $pageTitle,
                    'message'  => __('Guestbook is closed'),
                    'type'     => 'alert-danger',
                    'back_url' => '/',
                ]
            );
        }

        $errors = $this->session->getFlash($baseUrl . 'errors') ?? [];

        if ($request->getMethod() === 'POST' && $this->access->canWrite()) {
            $formData = $this->form->getFormData($request);
            $result = $this->validator->validate($formData, $this->form->getValidationRules());
            try {
                $this->mentionGuard->check((string) $formData['message']);
            } catch (MentionLimitException $exception) {
                $result = $result->withError('message', $exception->getMessage());
            }
            $errors = $result->getErrors();
            if ($result->isValid()) {
                try {
                    $entry = $this->createEntry->execute(
                        new CreateGuestbookEntryDTO(
                            adminClub: $adminClub,
                            name:      $this->currentUser->isValid() ? $this->currentUser->user()->name : $formData['name'],
                            text:      $formData['message'],
                            ip:        $this->environment->getIp(false),
                            userAgent: $this->environment->getUserAgent(),
                            replyTo:   $request->bodyInt('reply_to'),
                        )
                    );
                    $this->session->flash($baseUrl . 'guestbook_added', $entry->id);
                    $this->session->flash($baseUrl . 'message', __('Your message was added successfully'));
                    redirect($baseUrl);
                } catch (EditorUploadBindException $exception) {
                    $errors = ['message' => [$exception->getMessage()]];
                }
            }
        }

        $pagination = $this->paginationFactory->create(total: $this->guestbookEntries->count($adminClub), fragment: 'guestbook-feed');

        if ($request->getMethod() !== 'POST') {
            $pageRedirect = $this->paginationGuard->redirect($pagination);
            if ($pageRedirect !== null) {
                redirect($pageRedirect->url, $pageRedirect->status);
            }
        }

        $meta = new PageMeta($pageTitle, $pagination->getCurrentPage());

        $canonical = $this->canonicalUrls->buildPaginated($request, $baseUrl, $pagination->getCurrentPage());

        $posts = $this->guestbookEntries->getPage($adminClub, $pagination->getPerPage(), $pagination->getOffset());
        $showCaptcha = $this->access->canWrite() && ! $this->currentUser->isValid();
        $message = $this->session->getFlash($baseUrl . 'message');
        $refreshCaptcha = $request->getMethod() === 'POST' || $message !== null;
        $challenge = $showCaptcha && (! $request->isXmlHttpRequest() || $refreshCaptcha)
            ? $this->captcha->challenge(GuestbookForm::CAPTCHA_SCOPE)
            : null;

        return new ViewResponse(
            $request->isXmlHttpRequest() ? '@guestbook/public/live.twig' : '@guestbook/public/index.twig',
            [
                'title'           => $meta->title,
                'page_title'      => $pageTitle,
                'description'     => $meta->description,
                'canonical'       => $canonical,
                // A new entry moves the older ones to other pages, so a later page never keeps the
                // text a search engine found on it; an empty feed has nothing to index.
                'noindex'         => $pagination->getCurrentPage() > 1 || $pagination->getTotal() === 0,
                'posts'           => $posts,
                'messages_total'  => $pagination->getTotal(),
                'summary'         => $adminClub
                    ? __('Project team chat. Discuss work-related matters here.')
                    : __('Public project chat. Be kind to each other and avoid flooding.'),
                'form_action'     => $baseUrl . ($pagination->getCurrentPage() > 1 ? '?page=' . $pagination->getCurrentPage() : ''),
                'clear_action'    => $baseUrl . 'clean',
                'pagination'      => $pagination->hasPages() ? $pagination->render(withRange: true) : null,
                'can_write'       => $this->access->canWrite(),
                'can_clear'       => $this->access->canClear(),
                'errors'          => $errors,
                'form_data'       => $this->form->getFormData($request),
                // A form sent back with an error still answers the entry it answered.
                'answered'        => $request->getMethod() === 'POST'
                    ? $this->guestbookEntries->findAnswered($adminClub, $request->bodyInt('reply_to'))
                    : null,
                'captcha'         => $challenge,
                'message'         => $message,
                'added'           => $this->session->getFlash($baseUrl . 'guestbook_added'),
                'refresh_captcha' => $refreshCaptcha && ($challenge === null || $challenge->provider === 'image'),
            ]
        );
    }
}
