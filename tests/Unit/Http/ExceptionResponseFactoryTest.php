<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Gettext\Translator;
use Gettext\TranslatorFunctions;
use Johncms\Exceptions\HttpRedirectException;
use Johncms\Exceptions\MethodNotAllowedException;
use Johncms\Exceptions\PageNotFoundException;
use Johncms\Http\ExceptionResponseFactory;
use Johncms\View\RendererInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests for the factory that turns control-flow exceptions into responses.
 */
final class ExceptionResponseFactoryTest extends TestCase
{
    protected function setUp(): void
    {
        // d__() is only declared once a translator is registered.
        TranslatorFunctions::register(new Translator());
    }

    public function testRedirectExceptionBecomesARedirectResponse(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->fromRedirect(new HttpRedirectException('/forum/', 301));

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/forum/', $response->getTargetUrl());
        self::assertSame('/forum/', $response->headers->get('Location'));
    }

    public function testMethodNotAllowedExceptionBecomesA405WithAnAllowHeader(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->fromMethodNotAllowed(new MethodNotAllowedException(['GET', 'HEAD']));

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        self::assertSame('GET, HEAD', $response->headers->get('Allow'));
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        self::assertSame('Method Not Allowed', $response->getContent());
    }

    public function testMethodNotAllowedWithoutKnownMethodsSendsNoAllowHeader(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->fromMethodNotAllowed(new MethodNotAllowedException());

        self::assertSame(Response::HTTP_METHOD_NOT_ALLOWED, $response->getStatusCode());
        self::assertFalse($response->headers->has('Allow'));
    }

    public function testBadRequestResponse(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->badRequest();

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
    }

    public function testInternalServerErrorHidesTheDetailsUnlessTheyAreAllowed(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->internalServerError(new RuntimeException('secret failure'), false);

        self::assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $response->getStatusCode());
        self::assertSame('Internal Server Error', $response->getContent());
        self::assertStringNotContainsString('secret failure', (string) $response->getContent());
    }

    public function testInternalServerErrorEscapesTheDetailsWhenTheyAreAllowed(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));

        $response = $factory->internalServerError(new RuntimeException('<script>alert(1)</script>'), true);

        $content = (string) $response->getContent();
        self::assertStringContainsString('&lt;script&gt;', $content);
        self::assertStringNotContainsString('<script>', $content);
    }

    public function testPostCommitFailureExplainsThatTheOriginalOperationMustNotBeRepeated(): void
    {
        $factory = new ExceptionResponseFactory($this->createMock(RendererInterface::class), $this->createMock(LoggerInterface::class));
        $response = $factory->internalServerError(new \Johncms\Database\AfterCommitException([new RuntimeException('secret details')]), false);
        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('was committed', (string) $response->getContent());
        self::assertStringContainsString('do not repeat', (string) $response->getContent());
        self::assertStringNotContainsString('secret details', (string) $response->getContent());
    }

    public function testPageNotFoundExceptionIsRenderedWithStatus404(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->expects(self::once())
            ->method('render')
            ->with('@theme/pages/errors/404.twig', [
                'title'      => 'Custom title',
                'heading'    => 'Custom title',
                'message'    => 'Custom message',
                'back_url'   => '/downloads/',
                'back_label' => 'Downloads',
            ])
            ->willReturn('rendered 404');

        $factory = new ExceptionResponseFactory($render, $this->createMock(LoggerInterface::class));

        $response = $factory->fromPageNotFound(
            (new PageNotFoundException('Custom message'))->setTitle('Custom title')->setBackLink('/downloads/', 'Downloads')
        );

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertSame('rendered 404', $response->getContent());
    }

    public function testEmptyTitleAndMessageAreReplacedWithDefaults(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->expects(self::once())
            ->method('render')
            ->with(
                '@theme/pages/errors/404.twig',
                [
                    'title'      => 'ERROR: 404 Not Found',
                    'heading'    => 'Page not found',
                    'message'    => 'You are looking for something that doesn\'t exist or may have moved',
                    'back_url'   => '',
                    'back_label' => '',
                ]
            )
            ->willReturn('rendered 404');

        $factory = new ExceptionResponseFactory($render, $this->createMock(LoggerInterface::class));

        $response = $factory->fromPageNotFound(new PageNotFoundException());

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testCustomTemplateIsUsed(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->expects(self::once())
            ->method('render')
            ->with('@theme/pages/result.twig', self::anything())
            ->willReturn('rendered page');

        $factory = new ExceptionResponseFactory($render, $this->createMock(LoggerInterface::class));

        $response = $factory->fromPageNotFound(
            (new PageNotFoundException())->setTemplate('@theme/pages/result.twig')
        );

        self::assertSame('rendered page', $response->getContent());
    }

    /**
     * A theme may override the error page, and a broken override must not cost the 404 status.
     */
    public function testABrokenErrorTemplateStillAnswers404(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->method('render')->willThrowException(new RuntimeException('broken template'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $factory = new ExceptionResponseFactory($render, $logger);

        $response = $factory->fromPageNotFound(
            (new PageNotFoundException('<b>Gone</b>'))->setTitle('Not Found')
        );

        $content = (string) $response->getContent();

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertStringContainsString('Not Found', $content);
        self::assertStringContainsString('&lt;b&gt;Gone&lt;/b&gt;', $content);
        self::assertStringNotContainsString('<b>Gone</b>', $content);
    }

    public function testACsrfFailureRendersA403Page(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->expects(self::once())
            ->method('render')
            ->with('@theme/pages/errors/403.twig', self::anything())
            ->willReturn('rendered 403');

        $factory = new ExceptionResponseFactory($render, $this->createMock(LoggerInterface::class));

        $response = $factory->csrfTokenMismatch(wantsJson: false);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('rendered 403', $response->getContent());
    }

    /**
     * The Vue components read response.data.message, so an XHR must not be answered with a page.
     */
    public function testACsrfFailureOfAnXhrIsAnsweredWithJson(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->expects(self::never())->method('render');

        $factory = new ExceptionResponseFactory($render, $this->createMock(LoggerInterface::class));

        $response = $factory->csrfTokenMismatch(wantsJson: true);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('application/json', $response->headers->get('Content-Type'));

        $payload = json_decode((string) $response->getContent(), true);

        self::assertIsArray($payload);
        self::assertArrayHasKey('message', $payload);
        self::assertNotSame('', $payload['message']);
    }

    public function testABroken403TemplateStillAnswers403(): void
    {
        $render = $this->createMock(RendererInterface::class);
        $render->method('render')->willThrowException(new RuntimeException('broken template'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $factory = new ExceptionResponseFactory($render, $logger);

        self::assertSame(Response::HTTP_FORBIDDEN, $factory->csrfTokenMismatch(wantsJson: false)->getStatusCode());
    }
}
