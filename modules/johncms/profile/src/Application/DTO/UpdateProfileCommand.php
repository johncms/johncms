<?php

declare(strict_types=1);

namespace Johncms\Modules\Profile\Application\DTO;

final readonly class UpdateProfileCommand
{
    public function __construct(
        public string $imname,
        public string $live,
        public int $dayb,
        public int $monthb,
        public int $yearofbirth,
        public string $about,
        public string $mibile,
        public string $mail,
        public int $mailvis,
        public string $telegram,
        public string $whatsapp,
        public string $www,
        public string $status,
        // Admin-only fields, applied only to an editor allowed to edit somebody else's profile
        public string $name,
        public int $karmaOff,
        public string $sex,
        public string $adminNotes,
    ) {
    }

    /**
     * The editable profile attributes.
     *
     * @return array<string, mixed>
     */
    public function toFormData(): array
    {
        return [
            'imname'      => $this->imname,
            'live'        => $this->live,
            'dayb'        => $this->dayb,
            'monthb'      => $this->monthb,
            'yearofbirth' => $this->yearofbirth,
            'about'       => $this->about,
            'mibile'      => $this->mibile,
            'mail'        => $this->mail,
            'mailvis'     => $this->mailvis,
            'telegram'    => $this->telegram,
            'whatsapp'    => $this->whatsapp,
            'www'         => $this->www,
            'status'      => $this->status,
            'name'        => $this->name,
            'karma_off'   => $this->karmaOff,
            'sex'         => $this->sex,
            'admin_notes' => $this->adminNotes,
        ];
    }
}
