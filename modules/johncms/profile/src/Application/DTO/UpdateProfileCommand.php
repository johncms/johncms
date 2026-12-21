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
        /** Null when the form did not carry it: the stored one is kept. */
        public ?string $sex,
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
            'sex'         => $this->sex,
        ];
    }
}
