<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Johncms\Http\MessageLinkResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class MessageLinkResponseTest extends TestCase
{
    public function testLeadsPermanentlyToTheMessageOnItsPage(): void
    {
        $response = new MessageLinkResponse('/guestbook/?page=2#guestbook-entry-5');

        self::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        self::assertSame('/guestbook/?page=2#guestbook-entry-5', $response->headers->get('Location'));
    }

    public function testIsNeverStored(): void
    {
        $cacheControl = (string) (new MessageLinkResponse('/forum/topic-1/#post-1'))->headers->get('Cache-Control');

        self::assertStringContainsString('no-store', $cacheControl, 'The page depends on the visitor and moves as the feed grows.');
        self::assertStringContainsString('private', $cacheControl);
    }
}
