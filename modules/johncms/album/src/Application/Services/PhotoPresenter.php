<?php

declare(strict_types=1);

namespace Johncms\Modules\Album\Application\Services;

use Johncms\Modules\Album\Application\DTO\PhotoDetailDTO;
use Twig\Markup;
use Johncms\Modules\Album\Application\DTO\PhotoViewDTO;
use Johncms\Modules\Album\Domain\Enums\AlbumImageVariant;
use Johncms\Modules\Album\Domain\Models\AlbumPhoto;
use Johncms\Smilies\SmiliesRendererInterface;
use Johncms\Utils\DateFormatterInterface;
use Johncms\Utils\PlainTextFormatter;

/**
 * Builds presentation data for album photos (formerly the Albums\Photo accessors).
 */
final readonly class PhotoPresenter
{
    private const int TITLE_LIMIT = 80;
    private const int PREVIEW_TEXT_LIMIT = 100;

    public function __construct(
        private DateFormatterInterface $dateFormatter,
        private SmiliesRendererInterface $smiliesRenderer,
        private AlbumDiscussionAccess $discussion,
    ) {
    }

    public function present(AlbumPhoto $photo): PhotoViewDTO
    {
        $showDiscussion = $this->discussion->allowsReading();
        $latestComment = $photo->latest_comment_at !== null ? strtotime($photo->latest_comment_at . ' UTC') : false;

        return new PhotoViewDTO(
            id: $photo->id,
            userName: $photo->user->name ?? '',
            albumName: $photo->album->name ?? '',
            previewText: $this->previewText($photo->description),
            previewPicture: AlbumImages::url($photo->id, AlbumImageVariant::Tile),
            previewLarge: AlbumImages::url($photo->id, AlbumImageVariant::TileLarge),
            detailUrl: '/album/photo/' . $photo->id,
            userAlbumsUrl: '/album/user/' . $photo->user_id,
            userAlbumUrl: '/album/' . $photo->album_id,
            commentsUrl: $showDiscussion ? '/album/photo/' . $photo->id . '/comments' : '',
            commCount: $showDiscussion ? $photo->comm_count : 0,
            views: $photo->views,
            metrics: [
                'new'             => ['icon' => 'clock', 'value' => $this->dateFormatter->day($photo->time)],
                'recent-comments' => ['icon' => 'clock', 'value' => $latestComment !== false ? $this->dateFormatter->day($latestComment) : ''],
                'comments'        => ['icon' => 'message-square', 'value' => $showDiscussion ? $photo->comm_count : 0],
                'my-comments'     => ['icon' => 'message-square', 'value' => $showDiscussion ? $photo->comm_count : 0],
                'views'           => ['icon' => 'eye', 'value' => $photo->views],
                'downloads'       => ['icon' => 'download', 'value' => $photo->downloads],
                'votes'           => ['icon' => 'thumbs-up', 'value' => $photo->rating],
                'worst'           => ['icon' => 'thumbs-down', 'value' => $photo->rating],
            ],
        );
    }

    public function presentDetail(
        AlbumPhoto $photo,
        bool $canVote,
        bool $canComment,
        bool $canManage,
        bool $isOwner,
    ): PhotoDetailDTO {
        $description = trim($photo->description);
        $title = $this->title($photo);

        return new PhotoDetailDTO(
            id: $photo->id,
            userId: $photo->user_id,
            albumId: $photo->album_id,
            userName: $photo->user->name ?? '',
            albumName: $photo->album->name ?? '',
            picture: AlbumImages::url($photo->id, AlbumImageVariant::Original),
            previewPicture: AlbumImages::url($photo->id, AlbumImageVariant::Fit),
            title: $title,
            width: $photo->width,
            height: $photo->height,
            // Escaped by the plain text formatter and given the smiley images, so it is markup.
            formattedDescription: new Markup(
                $description === $title ? '' : $this->smiliesRenderer->render(PlainTextFormatter::toHtml($description)),
                'UTF-8'
            ),
            displayDate: $this->dateFormatter->format($photo->time),
            views: $photo->views,
            downloads: $photo->downloads,
            rating: $photo->rating,
            votePlus: $photo->vote_plus,
            voteMinus: $photo->vote_minus,
            commCount: $photo->comm_count,
            canVote: $canVote,
            canComment: $canComment,
            canManage: $canManage,
            isOwner: $isOwner,
            userAlbumsUrl: '/album/user/' . $photo->user_id,
            userAlbumUrl: '/album/' . $photo->album_id,
            commentsUrl: '/album/photo/' . $photo->id . '/comments',
            downloadUrl: '/album/photo/' . $photo->id . '/download',
            likeUrl: '/album/photo/' . $photo->id . '/vote/plus',
            dislikeUrl: '/album/photo/' . $photo->id . '/vote/minus',
            editUrl: '/album/photo/' . $photo->id . '/edit',
            moveUrl: '/album/photo/' . $photo->id . '/move',
            deleteUrl: '/album/photo/' . $photo->id . '/delete',
            addToProfileUrl: '/album/photo/' . $photo->id . '/profile',
        );
    }

    /**
     * The heading of a photo page: the first line of its description when it is short, else
     * the first sentence of that line, else the name of the album. A heading is never cut off
     * mid-word; the description below the photo always holds the whole text.
     */
    public function title(AlbumPhoto $photo): string
    {
        $description = trim($photo->description);
        $firstLine = trim(substr($description, 0, strcspn($description, "\r\n")));
        if ($firstLine !== '' && mb_strlen($firstLine) <= self::TITLE_LIMIT) {
            return $firstLine;
        }

        if (preg_match('/^(.+?[.!?…])\s/u', $firstLine, $sentence) === 1 && mb_strlen($sentence[1]) <= self::TITLE_LIMIT) {
            return rtrim($sentence[1], '.');
        }

        return sprintf(__('Photo from %s'), $photo->album->name);
    }

    /** @return array{url: string, preview: string, description: string}|null */
    public function thumbnail(AlbumPhoto $photo): ?array
    {
        $preview = AlbumImages::url($photo->id, AlbumImageVariant::Tile);
        if ($photo->img_name === '') {
            return null;
        }

        return [
            'url'         => '/album/photo/' . $photo->id,
            'preview'     => $preview,
            'description' => $this->previewText($photo->description),
        ];
    }

    private function previewText(string $description): string
    {
        // Return the raw (unescaped) preview text — templates escape it on output.
        $text = trim($description);
        if (mb_strlen($text) > self::PREVIEW_TEXT_LIMIT) {
            $text = mb_substr($text, 0, self::PREVIEW_TEXT_LIMIT - 3) . '...';
        }

        return $text;
    }
}
