<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\UseCases;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\SecureToken;
use Johncms\Mail\Queue\MailQueueInterface;
use Johncms\Mail\Queue\QueuedEmailDTO;
use Johncms\Modules\Profile\Application\DTO\UpdateProfileCommand;
use Johncms\Modules\Profile\Application\Exceptions\EditProfileException;
use Johncms\Modules\Profile\Domain\Repository\ProfileUserRepositoryInterface;
use Johncms\System\i18n\Translator;
use Johncms\Users\Birthday;
use Johncms\Users\Gender;
use Johncms\Users\Messenger;
use Johncms\Users\User;
use Johncms\Validator\Rules\EmailAddress;
use Johncms\Validator\Rules\InArray;
use Johncms\Validator\Rules\ModelNotExists;
use Johncms\Validator\Rules\StringLength;
use Johncms\Validator\ValidatorInterface;

final readonly class UpdateProfileUseCase
{
    public function __construct(
        private ProfileUserRepositoryInterface $profileUserRepository,
        private Translator $translator,
        private AccessCheckerInterface $accessChecker,
        private ValidatorInterface $validator,
        private MailQueueInterface $mailQueue,
    ) {
    }

    public function execute(UpdateProfileCommand $command, User $profileUser): void
    {
        $config = config('johncms');
        $isAdmin = $this->accessChecker->allows(CorePermissions::USERS_PROFILE_EDIT);

        $formData = $command->toFormData();

        if ($command->sex === null) {
            unset($formData['sex']);
        }

        // Everything a visitor may leave blank says so explicitly: under the new null policy a
        // field carrying a rule is required unless the rule allows an empty value.
        $validationRules = [
            'imname'      => [new StringLength(max: 100, allowEmpty: true)],
            'live'        => [new StringLength(max: 100, allowEmpty: true)],
            'about'       => [new StringLength(max: 5000, allowEmpty: true)],
            'status'      => [new StringLength(max: 50, allowEmpty: true)],
            'mibile'      => [new StringLength(max: 50, allowEmpty: true)],
            'www'         => [new StringLength(max: 50, allowEmpty: true)],
            'mail'        => [
                new ModelNotExists(
                    model: User::class,
                    field: 'mail',
                    // Somebody else's address is taken; an empty one belongs to nobody.
                    exclude: static function ($query) use ($profileUser) {
                        return $query->where('mail', '!=', '')->where('id', '!=', $profileUser->id);
                    },
                    allowEmpty: true,
                ),
            ],
        ];

        // When email confirmation is enabled, the address becomes mandatory and its host has to
        // resolve — the DNS check Symfony has no equivalent for.
        if (! empty($config['user_email_confirmation'])) {
            $validationRules['mail'][] = new EmailAddress(checkMxRecord: true);
        }

        if ($command->sex !== null) {
            $validationRules['sex'] = [new InArray(haystack: Gender::values(), allowEmpty: true)];
        }

        $result = $this->validator->validate($formData, $validationRules);
        $birthdayError = (new Birthday($command->dayb, $command->monthb, $command->yearofbirth))->error();
        if ($birthdayError !== null) {
            $result = $result->withError('birthday', $birthdayError);
        }
        foreach (Messenger::cases() as $messenger) {
            $contact = $messenger->normalize($formData[$messenger->value]);
            if ($contact === null) {
                $result = $result->withError($messenger->value, $messenger->error());
                continue;
            }
            $formData[$messenger->value] = $contact;
        }

        $result->throwIfInvalid(
            static fn (array $errors): EditProfileException => new EditProfileException($errors)
        );

        // For regular users changing their email, defer the change until it is confirmed by email
        if (! empty($config['user_email_confirmation']) && $profileUser->mail !== $formData['mail'] && ! $isAdmin) {
            $newEmail = $formData['mail'];
            $confirmationCode = SecureToken::generate();

            $formData['new_email'] = $newEmail;
            $formData['mail'] = $profileUser->mail;
            $formData['confirmation_code'] = $confirmationCode;

            $this->sendEmailChangeMessages($profileUser, $newEmail, $confirmationCode, $config['homeurl'] ?? '');
        }

        $this->profileUserRepository->updateProfile($profileUser->id, $formData);
    }

    private function sendEmailChangeMessages(User $profileUser, string $newEmail, string $confirmationCode, string $homeUrl): void
    {
        $link = $homeUrl . '/confirm-email/' . $profileUser->id . '/' . $confirmationCode;

        $this->mailQueue->push(
            new QueuedEmailDTO(
                template: '@theme/emails/confirm-email-change.twig',
                locale: $this->translator->getLocale(),
                recipient: $newEmail,
                recipientName: $profileUser->name,
                subject: __('Confirm email change'),
                priority: 1,
                variables: [
                    'user_name'       => $profileUser->name,
                    'link_to_confirm' => $link,
                ],
            )
        );

        // Notify the current address that an email change procedure has started
        if (! empty($profileUser->mail)) {
            $this->mailQueue->push(
                new QueuedEmailDTO(
                    template: '@theme/emails/changed-email-notification.twig',
                    locale: $this->translator->getLocale(),
                    recipient: $profileUser->mail,
                    recipientName: $profileUser->name,
                    subject: __('The procedure for changing the email address was started'),
                    priority: 1,
                    variables: [
                        'user_name' => $profileUser->name,
                        'new_email' => $newEmail,
                    ],
                )
            );
        }
    }
}
