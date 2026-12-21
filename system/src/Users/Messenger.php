<?php

declare(strict_types=1);

namespace Johncms\Users;

/**
 * The messengers an account may be reached in, named as the columns of users. What is stored is the
 * bare name or number a link is built from: a visitor may type it with its signs, or paste the link.
 */
enum Messenger: string
{
    case Telegram = 'telegram';
    case WhatsApp = 'whatsapp';

    public function title(): string
    {
        return match ($this) {
            self::Telegram => 'Telegram',
            self::WhatsApp => 'WhatsApp',
        };
    }

    /** What is stored for what was typed: an empty string for nothing, null when it is no contact of the messenger. */
    public function normalize(string $typed): ?string
    {
        $typed = trim($typed);
        if ($typed === '') {
            return '';
        }

        return match ($this) {
            self::Telegram => $this->telegramName($typed),
            self::WhatsApp => $this->whatsAppNumber($typed) ?? $this->whatsAppName($typed),
        };
    }

    public function error(): string
    {
        return match ($this) {
            self::Telegram => d__('system', 'Enter a Telegram username, for example @username'),
            self::WhatsApp => d__('system', 'Enter a WhatsApp username, for example @username, or a number with the country code, for example +12025550123'),
        };
    }

    /** The stored contact as a visitor reads and types it. */
    public function display(string $stored): string
    {
        return match (true) {
            $stored === ''                                   => '',
            $this === self::WhatsApp && ctype_digit($stored) => '+' . $stored,
            default                                          => '@' . $stored,
        };
    }

    public function url(string $stored): string
    {
        return match ($this) {
            self::Telegram => 'https://t.me/' . rawurlencode($stored),
            self::WhatsApp => 'https://wa.me/' . rawurlencode($stored),
        };
    }

    private function telegramName(string $typed): ?string
    {
        $name = preg_replace('~^(?:(?:https?://)?(?:www\.)?(?:t|telegram)\.me/|@)~i', '', $typed);

        return preg_match('~^([a-z][a-z0-9_]{3,31})/?$~iD', (string) $name, $match) === 1 ? $match[1] : null;
    }

    /** The number is asked for with its country code: a link to a local one leads to a stranger. */
    private function whatsAppNumber(string $typed): ?string
    {
        if (preg_match('~^(?:https?://)?wa\.me/\+?(\d+)/?$~iD', $typed, $match) === 1) {
            $number = $match[1];
        } elseif (preg_match('~^(?:\+|00)[\d\s().-]+$~D', $typed) === 1) {
            $number = (string) preg_replace('~^00|\D~', '', $typed);
        } else {
            return null;
        }

        return preg_match('~^[1-9]\d{6,14}$~D', $number) === 1 ? $number : null;
    }

    /** A username holds a letter, which tells it from a number, and does not pass for the address of a site. */
    private function whatsAppName(string $typed): ?string
    {
        $name = (string) preg_replace('~^(?:(?:https?://)?wa\.me/|@)|/$~i', '', $typed);
        $valid = preg_match('~^(?=.*[a-z])[a-z0-9_][a-z0-9_.]{1,33}[a-z0-9_]$~iD', $name) === 1
            && preg_match('~\.\.|^www\.|\.(?:com|net|org|edu|gov)$~iD', $name) !== 1;

        return $valid ? $name : null;
    }
}
