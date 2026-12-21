<?php

declare(strict_types=1);

namespace Tests\Unit\Users;

use Johncms\Users\Messenger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MessengerTest extends TestCase
{
    #[DataProvider('contacts')]
    public function testAContactIsStoredBare(Messenger $messenger, string $typed, ?string $stored): void
    {
        self::assertSame($stored, $messenger->normalize($typed));
    }

    /** @return iterable<string, array{Messenger, string, ?string}> */
    public static function contacts(): iterable
    {
        $telegram = Messenger::Telegram;
        yield 'telegram: nothing' => [$telegram, '  ', ''];
        yield 'telegram: with the sign' => [$telegram, '@John_Smith', 'John_Smith'];
        yield 'telegram: bare' => [$telegram, ' john_smith ', 'john_smith'];
        yield 'telegram: a link' => [$telegram, 'https://t.me/john_smith/', 'john_smith'];
        yield 'telegram: a link without a scheme' => [$telegram, 't.me/john_smith', 'john_smith'];
        yield 'telegram: too short' => [$telegram, '@abc', null];
        yield 'telegram: a phone' => [$telegram, '+79991234567', null];
        yield 'telegram: another site' => [$telegram, 'https://evil.test/john_smith', null];
        yield 'telegram: markup' => [$telegram, '"><script>', null];

        $whatsApp = Messenger::WhatsApp;
        yield 'whatsapp: nothing' => [$whatsApp, '', ''];
        yield 'whatsapp: with signs' => [$whatsApp, '+7 (999) 123-45-67', '79991234567'];
        yield 'whatsapp: with 00' => [$whatsApp, '0044 20 7946 0958', '442079460958'];
        yield 'whatsapp: a link' => [$whatsApp, 'https://wa.me/79991234567', '79991234567'];
        yield 'whatsapp: no country code' => [$whatsApp, '8 999 123-45-67', null];
        yield 'whatsapp: a name' => [$whatsApp, '@john.smith_1', 'john.smith_1'];
        yield 'whatsapp: a bare name' => [$whatsApp, 'john', 'john'];
        yield 'whatsapp: a link to a name' => [$whatsApp, 'https://wa.me/john.smith', 'john.smith'];
        yield 'whatsapp: a name without a letter' => [$whatsApp, '@123456', null];
        yield 'whatsapp: a name ending with a period' => [$whatsApp, '@john.', null];
        yield 'whatsapp: a name too long' => [$whatsApp, '@' . str_repeat('a', 36), null];
        yield 'whatsapp: a site' => [$whatsApp, 'www.example.com', null];
        yield 'whatsapp: another site' => [$whatsApp, 'https://evil.test/john', null];
        yield 'whatsapp: too short' => [$whatsApp, '+12345', null];
        yield 'whatsapp: too long' => [$whatsApp, '+1234567890123456', null];
        yield 'whatsapp: words' => [$whatsApp, '+7 call me', null];
    }

    public function testWhatIsShownIsTakenBack(): void
    {
        foreach ([[Messenger::Telegram, 'john_smith'], [Messenger::WhatsApp, '79991234567'], [Messenger::WhatsApp, 'john.smith']] as [$messenger, $stored]) {
            self::assertSame($stored, $messenger->normalize($messenger->display($stored)));
            self::assertSame($stored, $messenger->normalize($messenger->url($stored)));
            self::assertSame('', $messenger->display(''));
        }
    }
}
