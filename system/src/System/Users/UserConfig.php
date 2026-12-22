<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\System\Users;

#[\AllowDynamicProperties]
class UserConfig
{
    /** @var int Разрешить прямые Внешние ссылки */
    public $directUrl = 0;

    /** @var int Высота текстового поля ввода */
    public $fieldHeight = 3;

    /** @var int Ширина текстового поля ввода */
    public $fieldWidth = 40;

    /** @var int Размер списков */
    public $kmess = 10;

    /** @var string Выбранный пользователем язык */
    public $lng = '';

    /** @var string Тема оформления */
    public $skin = '';

    /** @var int Временной сдвиг */
    public $timeshift = 0;

    /** @var int Показать Youtube player */
    public $youtube = 1;

    /** @var int Whether others may mention the user: a mention notifies them and suggests their login */
    public $mentions = 1;

    /** @var int Whether guests may open the card of the user, on a site that shows the cards */
    public $publicProfile = 1;

    /**
     * @var int Whether that card tells the city, the gender, the "about myself" and the last visit.
     *          Off unless chosen: older accounts wrote them when only members could read a profile.
     */
    public $publicDetails = 0;

    /** What a new account starts with, where it differs from the defaults above. */
    public const array NEW_ACCOUNT = ['publicDetails' => 1];

    public function __construct(string $serializedArray = '')
    {
        if ($serializedArray !== '') {
            $this->assignValues(unserialize($serializedArray, ['allowed_classes' => false]));
        }
    }

    /**
     * What the user decided about guests. A reset of the settings keeps it: it must neither
     * publish a profile that was closed nor close one.
     *
     * @return array{publicProfile: bool, publicDetails: bool}
     */
    public function privacy(): array
    {
        return [
            'publicProfile' => (bool) $this->publicProfile,
            'publicDetails' => (bool) $this->publicDetails,
        ];
    }

    /**
     * @param mixed $data
     */
    private function assignValues($data): void
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $this->$key = $value;
            }
        }
    }
}
