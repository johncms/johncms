<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\UseCases;

use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;
use Johncms\Users\LegacyProfileUrl;

/**
 * Rewrites the links of the posts to the old addresses of the profiles (/profile/?user=5) with the
 * current ones. Only the address of a link changes: an address written as text, in an example of
 * code for one, stays, and so does a link to another site.
 */
final readonly class ConvertProfileLinksUseCase
{
    private const int CHUNK = 500;

    private const string LINK = '~(<a\s(?:[^>]*\s)?href=)(["\'])((?:https?:)?//[^/"\'\s<>?#]+)?(/[^"\'\s<>?#]*)\?([^"\'<>#]*)(?:#[^"\'<>]*)?\2~i';

    public function __construct(private ForumMessageRepositoryInterface $messages)
    {
    }

    /**
     * @param list<string> $hosts The names of this site. Links without a host are always its own.
     * @return array{posts: int, links: int}
     */
    public function execute(array $hosts, bool $dryRun): array
    {
        $hosts = array_map($this->host(...), $hosts);
        $posts = 0;
        $links = 0;
        $lastId = 0;

        do {
            $texts = $this->messages->getTextsContaining('user=', $lastId, self::CHUNK);
            foreach ($texts as $id => $text) {
                $lastId = $id;
                [$converted, $count] = $this->convert($text, $hosts);
                // A post edited in the meantime is left for the next run.
                if ($count > 0 && ($dryRun || $this->messages->replaceText($id, $text, $converted))) {
                    $posts++;
                    $links += $count;
                }
            }
        } while (count($texts) === self::CHUNK);

        return ['posts' => $posts, 'links' => $links];
    }

    /**
     * @param list<string> $hosts
     * @return array{string, int}
     */
    private function convert(string $html, array $hosts): array
    {
        $count = 0;
        $converted = preg_replace_callback(
            self::LINK,
            function (array $link) use ($hosts, &$count): string {
                [$whole, $start, $quote, $origin, $path, $encodedQuery] = $link;
                if (
                    ($origin !== '' && ! in_array($this->host($origin), $hosts, true))
                    || ! in_array(rtrim($path, '/'), LegacyProfileUrl::PATHS, true)
                ) {
                    return $whole;
                }

                parse_str(html_entity_decode($encodedQuery, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $query);
                $url = LegacyProfileUrl::resolve($query);
                if ($url === null) {
                    return $whole;
                }
                $count++;

                return $start . $quote . $url . $quote;
            },
            $html
        );

        return $converted === null ? [$html, 0] : [$converted, $count];
    }

    /** The host of an address or a bare name, "www." aside. */
    private function host(string $address): string
    {
        return (string) preg_replace('~^(?:https?:)?(?://)?(?:www\.)?([^/:]*).*$~is', '$1', strtolower(trim($address)));
    }
}
