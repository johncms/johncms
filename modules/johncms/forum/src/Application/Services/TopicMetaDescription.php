<?php

declare(strict_types=1);

namespace Johncms\Modules\Forum\Application\Services;

use Johncms\Content\DescriptionExcerpt;
use Johncms\Modules\Forum\Domain\Models\ForumTopic;
use Johncms\Modules\Forum\Domain\Repository\ForumConfigRepositoryInterface;
use Johncms\Modules\Forum\Domain\Repository\ForumMessageRepositoryInterface;

/**
 * The meta description of a topic.
 *
 * The description written for the topic itself wins. Otherwise the template of the forum
 * settings is filled in: #name# is the name of the topic, #text# the start of its first post
 * that is not deleted — or the name, when the post holds nothing but code, quotes or video.
 * The post is read only when the template asks for it.
 */
final readonly class TopicMetaDescription
{
    public const string NAME = '#name#';
    public const string TEXT = '#text#';

    public function __construct(
        private ForumConfigRepositoryInterface $config,
        private ForumMessageRepositoryInterface $messages,
        private DescriptionExcerpt $excerpt,
    ) {
    }

    public function of(ForumTopic $topic): string
    {
        $own = (string) $topic->meta_description;
        if ($own !== '') {
            return $own;
        }

        $template = (string) ($this->config->getSettings()['topic_description'] ?? '');
        $name = (string) $topic->name;

        // One pass over the template: a macro written by the author of the post stays as it is.
        return strtr($template, [
            self::NAME => $name,
            self::TEXT => str_contains($template, self::TEXT) ? $this->text($topic->id, $name) : '',
        ]);
    }

    private function text(int $topicId, string $name): string
    {
        $text = $this->messages->findFirstVisibleTextByTopicId($topicId);
        $excerpt = $text === null ? '' : $this->excerpt->of($text);

        return $excerpt !== '' ? $excerpt : $name;
    }
}
