<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

/**
 * The text of a notification of reactions: the smiley of the latest member, then who reacted, in the
 * words of the event — one member, two, or the latest one and how many more.
 */
$reactionNotice = static function (array $fields, callable $one, callable $two, callable $many): string {
    $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $names = array_map(static fn (mixed $user): string => $escape(is_array($user) ? ($user['name'] ?? '') : ''), (array) ($fields['users'] ?? []));
    $count = max(1, (int) ($fields['count'] ?? count($names)));
    $place = $escape($fields['place_title'] ?? '');

    $text = match (true) {
        $count === 1                       => $one($names[0] ?? '', $place),
        $count === 2 && count($names) >= 2 => $two($names[0], $names[1], $place),
        default                            => $many($count - 1, $names[0] ?? '', $place),
    };
    $picture = ($fields['picture'] ?? '') === '' ? '' : '<img src="' . $escape($fields['picture']) . '" alt="" class="site-reaction-notice__picture"> ';

    return '<a href="' . $escape($fields['url'] ?? '/') . '" class="site-reaction-notice">' . $picture . '<span>' . $text . '</span></a>';
};

return [
    // Шаблоны уведомлений для модуля форума
    'forum' => [
        'name'   => d__('system', 'Forum'),
        'events' => [
            'new_message' => [
                'name'    => d__('system', 'New reply on the forum'),
                'message' => static function ($fields = []) {
                    if (! empty($fields['post_id']) && ! empty($fields['topic_id'])) {
                        $post_page = \Johncms\Modules\Forum\Application\ForumUtils::getPostPage((int) $fields['post_id'], (int) $fields['topic_id']);
                        $post_page .= '#post_' . $fields['post_id'];
                    } else {
                        $post_page = '/forum/';
                    }

                    return d__('system', '<a href="%s">User <b>%s</b> responded to your message in the topic %s</a>', $post_page, $fields['user_name'], $fields['topic_name']) .
                        '<div class="text-muted small mt-1">' . $fields['message'] . '</div>';
                },
            ],
        ],
    ],
    // The fields of an answer are stored as plain text and escaped here.
    'comments' => [
        'name'   => d__('system', 'Comments'),
        'events' => [
            'reply' => [
                'name'    => d__('system', 'An answer to your comment'),
                'message' => static function (array $fields = []): string {
                    $escape = static fn(string $key): string => htmlspecialchars((string) ($fields[$key] ?? ''), ENT_QUOTES, 'UTF-8');

                    return '<a href="' . $escape('reply_url') . '">'
                        . sprintf(d__('system', '<b>%s</b> answered your comment: %s'), $escape('user_name'), $escape('subject_title'))
                        . '</a>'
                        . ($escape('message') === '' ? '' : '<div class="text-muted small mt-1">' . $escape('message') . '</div>');
                },
            ],
        ],
    ],
    // Somebody wrote @login of the recipient. The fields are plain text and escaped here.
    'mentions' => [
        'name'   => d__('system', 'Mentions'),
        'events' => array_fill_keys(
            ['forum_post', 'comment', 'guestbook'],
            [
                'name'    => d__('system', 'You were mentioned'),
                'message' => static function (array $fields = []): string {
                    $escape = static fn(string $key): string => htmlspecialchars((string) ($fields[$key] ?? ''), ENT_QUOTES, 'UTF-8');

                    return '<a href="' . $escape('url') . '">'
                        . sprintf(d__('system', '<b>%s</b> mentioned you: %s'), $escape('user_name'), $escape('place_title'))
                        . '</a>'
                        . ($escape('message') === '' ? '' : '<div class="text-muted small mt-1">' . $escape('message') . '</div>');
                },
            ],
        ),
    ],
    // The fields of an answer are stored as plain text and escaped here.
    'guestbook' => [
        'name'   => d__('system', 'Guestbook'),
        'events' => [
            'reply' => [
                'name'    => d__('system', 'An answer to your message in the guestbook'),
                'message' => static function (array $fields = []): string {
                    $escape = static fn(string $key): string => htmlspecialchars((string) ($fields[$key] ?? ''), ENT_QUOTES, 'UTF-8');
                    $text = empty($fields['admin_club'])
                        ? d__('system', '<b>%s</b> answered your message in the guestbook')
                        : d__('system', '<b>%s</b> answered your message in the admin club');

                    return '<a href="' . $escape('reply_url') . '">' . sprintf($text, $escape('user_name')) . '</a>'
                        . ($escape('message') === '' ? '' : '<div class="text-muted small mt-1">' . $escape('message') . '</div>');
                },
            ],
        ],
    ],
    // Members reacted to an object of the recipient; one notification gathers them until it is read.
    // The fields are plain text and escaped by $reactionNotice: the latest members first, how many
    // there are, the smiley of the latest one, where the object is and its address.
    'reactions' => [
        'name'   => d__('system', 'Reactions'),
        'events' => [
            'forum_post' => [
                'name'    => d__('system', 'Reactions to your posts'),
                'message' => static fn (array $fields = []): string => $reactionNotice(
                    $fields,
                    static fn (string $name, string $place): string => d__('system', '<b>%s</b> reacted to your post in the topic %s', $name, $place),
                    static fn (string $first, string $second, string $place): string => d__('system', '<b>%s</b> and <b>%s</b> reacted to your post in the topic %s', $first, $second, $place),
                    static fn (int $more, string $name, string $place): string => dn__(
                        'system',
                        '<b>%2$s</b> and %1$d more reacted to your post in the topic %3$s',
                        '<b>%2$s</b> and %1$d more reacted to your post in the topic %3$s',
                        $more,
                        $more,
                        $name,
                        $place,
                    ),
                ),
            ],
            'comment' => [
                'name'    => d__('system', 'Reactions to your comments'),
                'message' => static fn (array $fields = []): string => $reactionNotice(
                    $fields,
                    static fn (string $name, string $place): string => d__('system', '<b>%s</b> reacted to your comment: %s', $name, $place),
                    static fn (string $first, string $second, string $place): string => d__('system', '<b>%s</b> and <b>%s</b> reacted to your comment: %s', $first, $second, $place),
                    static fn (int $more, string $name, string $place): string => dn__(
                        'system',
                        '<b>%2$s</b> and %1$d more reacted to your comment: %3$s',
                        '<b>%2$s</b> and %1$d more reacted to your comment: %3$s',
                        $more,
                        $more,
                        $name,
                        $place,
                    ),
                ),
            ],
            'guestbook' => [
                'name'    => d__('system', 'Reactions to your messages in the guestbook'),
                'message' => static fn (array $fields = []): string => $reactionNotice(
                    $fields,
                    static fn (string $name, string $place): string => d__('system', '<b>%s</b> reacted to your message in the guestbook', $name),
                    static fn (string $first, string $second, string $place): string => d__('system', '<b>%s</b> and <b>%s</b> reacted to your message in the guestbook', $first, $second),
                    static fn (int $more, string $name, string $place): string => dn__(
                        'system',
                        '<b>%2$s</b> and %1$d more reacted to your message in the guestbook',
                        '<b>%2$s</b> and %1$d more reacted to your message in the guestbook',
                        $more,
                        $more,
                        $name,
                    ),
                ),
            ],
        ],
    ],
    'karma' => [
        'name'   => d__('system', 'Karma'),
        'events' => [
            'new_vote' => [
                'name'    => d__('system', 'New vote in karma'),
                'message' => d__('system', 'User <b>#user_name#</b> voted in <a href="#karma_url#">your karma</a>.') .
                    '<div><b>#vote_points#</b> #message#</div>',
            ],
        ],
    ],
];
