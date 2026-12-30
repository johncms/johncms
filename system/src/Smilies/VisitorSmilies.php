<?php

declare(strict_types=1);

namespace Johncms\Smilies;

use Johncms\Auth\Authorization\AccessCheckerInterface;
use Johncms\Auth\Authorization\CorePermissions;
use Johncms\Auth\CurrentUser;
use Johncms\System\i18n\Translator;

/**
 * The smilies the editor offers to the visitor of the request: their own set, the staff smilies
 * if they may use them, the names of the sets in their language.
 *
 * The version names that list: it changes when a smiley or a set changes, when the
 * visitor changes their set, their rights or their language. The editor asks for the list with
 * the version in its address, so the browser keeps the answer and asks again only for a new one.
 */
final readonly class VisitorSmilies
{
    public const string URL = '/smilies/picker';

    /** Raised when the shape of the answer changes, so that no browser keeps the old one. */
    private const int FORMAT = 3;

    public function __construct(
        private SmileyPicker $picker,
        private CurrentUser $currentUser,
        private AccessCheckerInterface $accessChecker,
        private Translator $translator,
    ) {
    }

    /**
     * @return list<SmileySetDTO>
     */
    public function sets(): array
    {
        return $this->picker->sets(withAdminSmilies: $this->withAdminSmilies(), own: $this->own());
    }

    /**
     * The smilies of the visitor's own set that they may use now.
     *
     * @param list<string>|null $keys Another set to look up instead (SmileyCodeFormat::toKey()).
     * @return list<SmileyDTO>
     */
    public function picked(?array $keys = null): array
    {
        $first = $this->picker->sets(withAdminSmilies: $this->withAdminSmilies(), own: $keys ?? $this->own())[0] ?? null;

        return $first?->id === SmileyPicker::OWN ? $first->smilies : [];
    }

    public function version(): string
    {
        $fingerprint = $this->picker->fingerprint(withAdminSmilies: $this->withAdminSmilies(), own: $this->own());

        return substr(hash('xxh3', self::FORMAT . '|' . $this->translator->getLocale() . '|' . $fingerprint), 0, 12);
    }

    /** The address the editor asks for the list at. */
    public function url(): string
    {
        return self::URL . '?v=' . $this->version();
    }

    private function withAdminSmilies(): bool
    {
        return $this->accessChecker->allows(CorePermissions::SMILIES_ADMIN_USE);
    }

    /**
     * @return list<string>
     */
    private function own(): array
    {
        if (! $this->currentUser->isValid() || ! is_array($this->currentUser->user()->smileys)) {
            return [];
        }

        return array_values(array_filter($this->currentUser->user()->smileys, is_string(...)));
    }
}
