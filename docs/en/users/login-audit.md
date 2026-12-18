---
source: 62b93a0bff
---

# Login log (audit)

Everything that changes account access is recorded in the `auth_events` table: logins and failures, password changes and resets, session termination, and role grants and revocations. The log answers the question “what happened to this account, and who did it?” No such record was kept before 10.0.

View the log in the administration area at `/admin/auth-log`. The screen requires the `admin.auth_log.view` permission (granted to the `admin` role by default). You can filter the list by user and event type.

## What is recorded

| Column | Contents |
|---|---|
| `user_id` | The account involved; empty if a login was attempted with a nonexistent username |
| `actor_id` | Who did it, if not the account owner: an administrator or someone who logged in as the user |
| `event` | Event key, for example `login.success` |
| `ip`, `user_agent` | Where the request came from |
| `context` | Arbitrary event details: reason for failure, entered username, role slug |
| `created_at` | When it happened |

Core event keys: `login.success`, `login.failed`, `logout`, `password.changed`,
`password.reset.requested`, `password.reset.completed`, `session.revoked`, `role.granted`,
`role.revoked`, and for [external services](external-login.md) `oauth.login`, `oauth.register`,
`oauth.linked`, `oauth.unlinked`. The details of a service event show the name of the service
("Service: GitHub") rather than its key.

Attempts rejected by throttling are not recorded. They result from failures that are already recorded; otherwise, the table could be filled by a simple brute-force attempt.

## On the dashboard

The “Security” block on the administration dashboard summarizes the log for the past day: the number of rejected logins, the addresses with the most failures (each address links to the log filtered by that address), and recent staff logins — accounts with an active role. It also shows how many bans are active and how many were issued that day.

If 10 or more login attempts are rejected from one address in a day, the “Needs attention” block shows “Addresses that may be guessing passwords” and the number of such addresses. A few password typos during the day do not reach the threshold.

Only users with the `admin.auth_log.view` permission can see information from the log on the dashboard. Other users see only bans in the “Security” block.

## Recording an event from a module

Inject the logger through its interface:

```php
use Johncms\Auth\Events\AuthEventLoggerInterface;

final readonly class BanUserUseCase
{
    public function __construct(private AuthEventLoggerInterface $eventLogger)
    {
    }

    public function execute(int $userId): void
    {
        // ...
        $this->eventLogger->log('shop.subscription.revoked', $userId, ['plan' => 'gold']);
    }
}
```

The first argument can be an `AuthEventType` or your own string. The core does not validate module keys and displays them in the log as provided. The logger fills in the IP, User-Agent, and `actor_id`; do not pass them manually.

## Retention period

The `auth:cleanup` task removes old records along with expired sessions. By default, the log is kept for 180 days (`--event-retention-days`), much longer than sessions: audits are read when investigating an incident, which can happen months later.
