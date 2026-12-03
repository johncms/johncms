<?php

declare(strict_types=1);

namespace Johncms\Modules\Mail\Application\UseCases;

use Illuminate\Support\Collection;
use Johncms\Auth\CurrentUser;
use Johncms\Modules\Mail\Application\DTO\ContactItemDTO;
use Johncms\Modules\Mail\Domain\Models\Contact;
use Johncms\Modules\Mail\Domain\Repository\ContactRepositoryInterface;
use Johncms\Utils\DateFormatterInterface;

final readonly class GetContactListUseCase
{
    /** A user seen within this many seconds counts as online, as everywhere on the site. */
    private const int ONLINE_WINDOW = 300;

    public function __construct(
        private ContactRepositoryInterface $contactRepository,
        private CurrentUser $currentUser,
        private DateFormatterInterface $dates,
    ) {
    }

    public function count(): int
    {
        return $this->contactRepository->countContactList($this->currentUser->id());
    }

    /** @return list<ContactItemDTO> */
    public function getPage(int $limit, int $offset): array
    {
        return $this->map($this->contactRepository->getContactList($this->currentUser->id(), $limit, $offset));
    }

    /** @return list<ContactItemDTO> */
    public function getBlocklist(): array
    {
        return $this->map($this->contactRepository->getBlocklist($this->currentUser->id()));
    }

    /**
     * @param Collection<int, Contact> $contacts
     * @return list<ContactItemDTO>
     */
    private function map(Collection $contacts): array
    {
        $items = [];
        foreach ($contacts as $contact) {
            $user = $contact->contactUser;
            if ($user === null) {
                continue;
            }

            $items[] = new ContactItemDTO(
                id: $user->id,
                name: $user->name,
                online: $user->lastdate > time() - self::ONLINE_WINDOW,
                since: $this->dates->day((int) $contact->time),
            );
        }

        return $items;
    }
}
