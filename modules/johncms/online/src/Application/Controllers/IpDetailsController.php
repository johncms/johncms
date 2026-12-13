<?php

declare(strict_types=1);

namespace Johncms\Modules\Online\Application\Controllers;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Http\Request;
use Johncms\Modules\Admin\Application\UseCases\GetIpWhoisUseCase;
use Johncms\Modules\Admin\Domain\Exceptions\IpRegistryUnavailableException;
use Johncms\Modules\Admin\Domain\ValueObjects\IpRegistration;
use Johncms\NavChain;
use Johncms\Security\RequestRateLogInterface;
use Johncms\Utils\UserAgentParser;
use Johncms\View\RendererInterface;
use Symfony\Component\HttpFoundation\Response;

final readonly class IpDetailsController
{
    private const USER_AGENT_LIMIT = 10;

    public function __construct(
        private RequestRateLogInterface $requestLog,
        private GetIpWhoisUseCase $whois,
        private AccessCheckerInterface $accessChecker,
        private NavChain $navChain,
        private RendererInterface $renderer,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $ip = filter_var(trim($request->queryParam('ip')), FILTER_VALIDATE_IP);
        $title = __('IP details');
        $this->navChain->add(__('IP Activity'), '/online/ip/');
        [$state, $registration] = $ip === false ? ['invalid', null] : $this->lookup($ip);

        return new Response(
            content: $this->renderer->render(
                $request->isXmlHttpRequest() ? '@online/public/components/ip-details.twig' : '@online/public/ip-details.twig',
                [
                    'title'        => $title,
                    'page_title'   => $title,
                    'ip'           => $ip === false ? '' : $ip,
                    'state'        => $state,
                    'registration' => $registration,
                    'user_agents'  => $ip === false ? [] : $this->userAgents($ip),
                ]
            ),
            status:  $ip === false ? Response::HTTP_BAD_REQUEST : Response::HTTP_OK,
            headers: ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store'],
        );
    }

    /** @return list<array{value: string, summary: string}> */
    private function userAgents(string $ip): array
    {
        return array_map(
            static fn (string $agent): array => ['value' => $agent, 'summary' => UserAgentParser::summarize($agent)],
            $this->requestLog->recentUserAgents($ip, self::USER_AGENT_LIMIT)
        );
    }

    /** @return array{string, ?IpRegistration} */
    private function lookup(string $ip): array
    {
        if (! $this->accessChecker->allows(CorePermissions::USERS_ORIGIN_VIEW)) {
            return ['restricted', null];
        }

        if (! $this->whois->isPublic($ip)) {
            return ['private', null];
        }

        try {
            $registration = $this->whois->execute($ip);

            return [$registration === null ? 'unknown' : 'found', $registration];
        } catch (IpRegistryUnavailableException) {
            return ['unavailable', null];
        }
    }
}
