<?php

declare(strict_types=1);

namespace Johncms\Modules\Admin\Application\UseCases;

use Johncms\Auth\Events\AuthEvent;
use Johncms\Auth\External\ExternalIdentityProviderRegistry;
use Johncms\Modules\Admin\Application\DTO\AuthLogRowDTO;
use Johncms\Modules\Admin\Domain\Repository\AuthLogRepositoryInterface;
use Johncms\Modules\Admin\Domain\ValueObjects\AuthLogFilter;

/**
 * The sign-in log, as the admin panel reads it.
 */
final readonly class GetAuthLogUseCase
{
    public function __construct(
        private AuthLogRepositoryInterface $repository,
        private ExternalIdentityProviderRegistry $providers,
    ) {
    }

    public function count(AuthLogFilter $filter, ?int $now = null): int
    {
        return $this->repository->count($filter, $now ?? time());
    }

    /**
     * @return list<AuthLogRowDTO>
     */
    public function getPage(AuthLogFilter $filter, int $limit, int $offset, ?int $now = null): array
    {
        $entries = $this->repository->get($filter, $now ?? time(), $limit, $offset);
        $names = $this->repository->namesOf($this->idsOf($entries->all()));

        return array_map(
            fn (AuthEvent $entry): AuthLogRowDTO => new AuthLogRowDTO(
                id: $entry->id,
                createdAt: $entry->created_at,
                event: $entry->event,
                // An unknown key is shown as it is: a module may log its own events, and a
                // deleted module must not turn the log into an error page.
                label: $entry->type()?->label() ?? $entry->event,
                userId: $entry->user_id,
                userName: $entry->user_id === null ? null : ($names[$entry->user_id] ?? null),
                actorId: $entry->actor_id,
                actorName: $entry->actor_id === null ? null : ($names[$entry->actor_id] ?? null),
                ip: $entry->ip,
                userAgent: $entry->user_agent,
                details: $this->flatten($entry->context ?? []),
            ),
            $entries->all()
        );
    }

    /**
     * The name of the account the log is narrowed to, for the chip that says so; null for an
     * account that is gone.
     */
    public function userName(int $userId): ?string
    {
        return $this->repository->namesOf([$userId])[$userId] ?? null;
    }

    /**
     * @param list<AuthEvent> $entries
     *
     * @return list<int>
     */
    private function idsOf(array $entries): array
    {
        $ids = [];

        foreach ($entries as $entry) {
            foreach ([$entry->user_id, $entry->actor_id] as $id) {
                if ($id !== null) {
                    $ids[$id] = $id;
                }
            }
        }

        return array_values($ids);
    }

    /**
     * The context is free-form, so it is shown as it was written rather than being interpreted —
     * save for the service of a sign-in, which is named the way the visitor saw it.
     *
     * @param array<string, mixed> $context
     *
     * @return list<string>
     */
    private function flatten(array $context): array
    {
        $lines = [];

        foreach ($context as $key => $value) {
            if ($key === 'provider' && is_string($value)) {
                // A service whose module is gone keeps its key.
                $lines[] = sprintf(__('Service: %s'), $this->providers->get($value)?->label() ?? $value);

                continue;
            }

            $lines[] = $key . ': ' . (is_scalar($value) ? (string) $value : json_encode($value));
        }

        return $lines;
    }
}
