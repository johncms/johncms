<?php

declare(strict_types=1);

namespace Johncms\Modules\Guestbook\Application\Controllers;

use Johncms\EditorUploads\EditorUploadBindException;
use Johncms\Mentions\Exceptions\MentionLimitException;
use Johncms\Mentions\MentionGuard;
use Johncms\Modules\Guestbook\Application\Exceptions\GuestbookAccessDeniedException;
use Johncms\Modules\Guestbook\Application\Exceptions\GuestbookEntryNotFoundException;
use Johncms\Modules\Guestbook\Application\UseCases\EditGuestbookEntryUseCase;
use Johncms\Modules\Guestbook\Application\UseCases\EnsureGuestbookEntryManageAccessUseCase;
use Johncms\Modules\Guestbook\Application\UseCases\GetGuestbookEntryContextUseCase;
use Johncms\Modules\Guestbook\Application\Services\GuestbookPaths;
use Johncms\Http\Request;
use Johncms\Http\View\ViewResponse;
use Johncms\Http\Session;
use Johncms\NavChain;
use Johncms\System\Utility\EditorContentNormalizer;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class EditEntryController
{
    public function __construct(
        private Session $session,
        private NavChain $navChain,
        private EditorContentNormalizer $editorContentNormalizer,
        private GetGuestbookEntryContextUseCase $contextUseCase,
        private EnsureGuestbookEntryManageAccessUseCase $manageAccessUseCase,
        private EditGuestbookEntryUseCase $editUseCase,
        private ValidatorInterface $validator,
        private MentionGuard $mentionGuard,
    ) {
    }

    public function __invoke(Request $request, bool $adminClub = false): ViewResponse
    {
        $baseUrl = GuestbookPaths::feed($adminClub);

        $id = $request->queryInt('id');
        $errors = [];
        try {
            $entry = $this->contextUseCase->execute($id, $adminClub);
            $this->manageAccessUseCase->execute($entry);
        } catch (GuestbookEntryNotFoundException) {
            pageNotFound();
        } catch (GuestbookAccessDeniedException) {
            return new ViewResponse(
                '@theme/pages/result.twig',
                [
                    'title'    => __('Edit message'),
                    'message'  => __('Wrong data'),
                    'type'     => 'alert-danger',
                    'back_url' => $baseUrl,
                ],
                Response::HTTP_FORBIDDEN
            );
        }

        $text = $this->editorContentNormalizer->trimEdgeEmptyBlocks(
            $request->body('message', (string) $entry->text)
        );

        if ($request->getMethod() === 'POST') {
            $result = $this->validator->validate(
                ['message' => $text],
                ['message' => [new StringLength(min: 4, max: 16000)]]
            );
            try {
                $this->mentionGuard->check($text);
            } catch (MentionLimitException $exception) {
                $result = $result->withError('message', $exception->getMessage());
            }
            $errors = $result->getErrors();
            if ($result->isValid()) {
                try {
                    $this->editUseCase->execute($entry, $text);
                    $this->session->flash($baseUrl . 'message', __('The message was saved'));
                    redirect($baseUrl);
                } catch (GuestbookEntryNotFoundException) {
                    pageNotFound();
                } catch (EditorUploadBindException $exception) {
                    $errors = ['message' => [$exception->getMessage()]];
                }
            }
        }

        $this->navChain->add($adminClub ? __('Admin Club') : __('Guestbook'), $baseUrl);
        $this->navChain->add(__('Edit message'));

        return new ViewResponse(
            '@guestbook/public/edit.twig',
            [
                'title'       => __('Edit message'),
                'page_title'  => __('Edit message'),
                'form_action' => $baseUrl . 'edit?id=' . $id,
                'back_url'    => $baseUrl . '#guestbook-entry-' . $id,
                'author'      => $entry->name,
                'text'        => $text,
                'errors'      => $errors,
            ]
        );
    }
}
