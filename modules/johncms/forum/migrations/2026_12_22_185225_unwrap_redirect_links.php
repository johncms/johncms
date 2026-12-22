<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    private const int CHUNK = 500;

    /** The address of a link through the page that warned about leaving the site, whatever the site was called then. */
    private const string WRAPPED_LINK = '~(\shref=)(["\'])(?:(?:https?:)?//[^/"\'\s<>]+)?/redirect/?\?url=([^"\'<>]*)\2~i';

    /**
     * The links of the posts lead where they say instead of through /redirect/?url=.
     *
     * The conversion of the BBCode wrote them so. Running over a post again finds nothing to
     * change, so an interrupted run simply starts over, and no transaction holds the whole forum.
     */
    public function up(): void
    {
        $lastId = 0;

        do {
            $rows = $this->db->select(
                'SELECT id, text FROM forum_messages WHERE id > ? AND text LIKE ? ORDER BY id LIMIT ' . self::CHUNK,
                [$lastId, '%/redirect%url=%']
            );

            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $text = (string) $row['text'];
                $direct = $this->unwrap($text);
                if ($direct !== $text) {
                    $this->db->execute('UPDATE forum_messages SET text = ? WHERE id = ?', [$direct, $lastId]);
                }
            }
        } while (count($rows) === self::CHUNK);
    }

    private function unwrap(string $html): string
    {
        return preg_replace_callback(
            self::WRAPPED_LINK,
            function (array $link): string {
                $target = $this->target(html_entity_decode($link[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                return $target === null
                    ? $link[0]
                    : $link[1] . $link[2] . htmlspecialchars($target, ENT_QUOTES, 'UTF-8') . $link[2];
            },
            $html
        ) ?? $html;
    }

    /** The address inside the wrapper, or null for one that is no address or could run a script. */
    private function target(string $encoded): ?string
    {
        // Some addresses were escaped for HTML before they were encoded.
        $target = trim(str_replace('&amp;', '&', urldecode($encoded)));
        if (
            preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//~i', $target) !== 1
            || preg_match('~^(?:javascript|vbscript|data):~i', $target) === 1
        ) {
            return null;
        }

        // Bytes of another encoding would not fit into the column; an address carries them encoded.
        $unsafe = mb_check_encoding($target, 'UTF-8') ? '~[\x00-\x20\x7F"<>\\\\]~' : '~[\x00-\x20\x7F-\xFF"<>\\\\]~';

        return preg_replace_callback($unsafe, static fn (array $byte): string => rawurlencode($byte[0]), $target);
    }
};
