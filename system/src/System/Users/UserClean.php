<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\System\Users;

use Johncms\Auth\AuthTables;
use Johncms\Cache\CacheInterface;
use Johncms\Comments\Application\CommentsService;
use Johncms\Database\TransactionManagerInterface;
use Johncms\EditorUploads\EditorUploads;
use Johncms\Reactions\Application\ReactionsService;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageRegistryInterface;
use PDO;
use Psr\Log\LoggerInterface;

class UserClean
{
    /**
     * @var PDO
     */
    private $db;

    /** @param iterable<UserMailCleanupInterface> $mailCleanup */
    public function __construct(
        PDO $db,
        private CommentsService $comments,
        private EditorUploads $editorUploads,
        private StorageRegistryInterface $disks,
        private TransactionManagerInterface $transactions,
        private CacheInterface $cache,
        private LoggerInterface $logger,
        private ReactionsService $reactions,
        private iterable $mailCleanup = [],
    ) {
        $this->db = $db;
    }

    public function removeUser(int $cleanId): void
    {
        // Удаляем историю нарушений
        $this->db->exec("DELETE FROM `cms_ban_users` WHERE `user_id` = '" . $cleanId . "'");
        // Удаляем историю IP
        $this->db->exec("DELETE FROM `cms_users_iphistory` WHERE `user_id` = '" . $cleanId . "'");
        // The authentication tables have no foreign keys, so what belongs to the account goes by hand
        foreach ([AuthTables::USER_ROLES, AuthTables::USER_IDENTITIES, AuthTables::AUTH_SESSIONS, AuthTables::PASSWORD_RESET_TOKENS] as $table) {
            $this->db->exec('DELETE FROM `' . $table . '` WHERE `user_id` = ' . $cleanId);
        }
        // The pictures uploaded from an editor and never sent belong to nobody else.
        $this->editorUploads->detachUser($cleanId);
        // The reactions of the account count no more under the objects of others.
        $this->reactions->deleteForUser($cleanId);
        // Удаляем пользователя
        $this->db->exec("DELETE FROM `users` WHERE `id` = '" . $cleanId . "'");
    }

    /**
     * Удаляем пользовательские альбомы
     *
     * @param $cleanId
     * @return void
     */
    public function removeAlbum(int $cleanId): void
    {
        $this->transactions->run(function () use ($cleanId): void {
            $diskNames = $this->db->query(
                'SELECT DISTINCT disk FROM cms_album_files WHERE disk IS NOT NULL AND user_id = ' . $cleanId
            )->fetchAll(PDO::FETCH_COLUMN);
            $diskNames = array_unique([$this->disks->defaultName(), 'albums', ...$diskNames]);
            $this->removeAlbumRecords($cleanId);

            $this->transactions->afterCommit(function () use ($cleanId, $diskNames): void {
                foreach ($diskNames as $diskName) {
                    try {
                        $this->disks->disk($diskName)->deleteDirectory('users/album/' . $cleanId);
                    } catch (StorageException $exception) {
                        $this->logger->error('Could not remove an account’s album files.', [
                            'user_id'   => $cleanId,
                            'exception' => $exception,
                        ]);
                    }
                }
                $this->cache->invalidateTags('counters');
            });
        });
    }

    private function removeAlbumRecords(int $cleanId): void
    {
        $photoIds = array_map('intval', $this->db->query("SELECT `id` FROM `cms_album_files` WHERE `user_id` = '" . $cleanId . "'")->fetchAll(PDO::FETCH_COLUMN));
        // The comments of the photos are the comments of the core, of the kind the album declares.
        $this->comments->deleteForSubjects('album', $photoIds);
        foreach ($photoIds as $photoId) {
            $this->db->exec("DELETE FROM `cms_album_downloads` WHERE `file_id` = '" . $photoId . "'");
            $this->db->exec("DELETE FROM `cms_album_views` WHERE `file_id` = '" . $photoId . "'");
            $this->db->exec("DELETE FROM `cms_album_votes` WHERE `file_id` = '" . $photoId . "'");
        }

        $this->db->exec("DELETE FROM `cms_album_cat` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_album_files` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_album_downloads` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_album_views` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_album_votes` WHERE `user_id` = '" . $cleanId . "'");
    }

    /**
     * Удаляем почту и контакты
     *
     * @param $cleanId
     * @return void
     */
    public function removeMail(int $cleanId): void
    {
        foreach ($this->mailCleanup as $cleanup) {
            $cleanup->removeMail($cleanId);
        }

        // Удаляем файлы юзера из почты
        $req = $this->db->query(
            "SELECT `file_name` FROM `cms_mail` WHERE (`user_id` = '" . $cleanId . "' OR `from_id` = '" . $cleanId . "') AND `file_name` != ''"
        );

        foreach ($req->fetchAll(PDO::FETCH_COLUMN) as $filename) {
            $this->disks->disk()->delete('mail/' . basename((string) $filename));
        }

        $this->db->exec("DELETE FROM `cms_mail` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_mail` WHERE `from_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_contact` WHERE `user_id` = '" . $cleanId . "'");
        $this->db->exec("DELETE FROM `cms_contact` WHERE `from_id` = '" . $cleanId . "'");
    }

    /**
     * Удаляем Карму
     *
     * @param $cleanId
     * @return void
     */
    public function removeKarma(int $cleanId): void
    {
        $this->db->exec("DELETE FROM `karma_users` WHERE `karma_user` = '" . $cleanId . "'");
    }

    public function cleanForum(int $cleanId): void
    {
        // Скрываем темы на форуме
        $this->db->exec(
            "UPDATE `forum_topic` SET `deleted` = '1', `deleted_by` = 'SYSTEM' WHERE `user_id` = '" . $cleanId . "'"
        );
        // Скрываем посты на форуме
        $this->db->exec(
            "UPDATE `forum_messages` SET `deleted` = '1', `deleted_by` = 'SYSTEM' WHERE `user_id` = '" . $cleanId . "'"
        );
        // What others wrote in the topics just hidden is seen no more: their counters follow.
        $this->db->exec(
            'UPDATE `users` SET `postforum` = (
                SELECT COUNT(*) FROM `forum_messages`
                INNER JOIN `forum_topic` ON `forum_topic`.`id` = `forum_messages`.`topic_id`
                WHERE `forum_messages`.`user_id` = `users`.`id`
                    AND (`forum_messages`.`deleted` IS NULL OR `forum_messages`.`deleted` <> 1)
                    AND (`forum_topic`.`deleted` IS NULL OR `forum_topic`.`deleted` <> 1)
            ) WHERE `id` IN (
                SELECT `forum_messages`.`user_id` FROM `forum_messages`
                INNER JOIN `forum_topic` ON `forum_topic`.`id` = `forum_messages`.`topic_id`
                WHERE `forum_topic`.`user_id` = ' . $cleanId . '
            )'
        );
        // Удаляем метки прочтения на Форуме
        $this->db->exec("DELETE FROM `cms_forum_rdm` WHERE `user_id` = '" . $cleanId . "'");
    }

    /**
     * Удаляем личную гостевую
     *
     * @param $cleanId
     * @return void
     */
    public function removeGuestbook(int $cleanId): void
    {
        // The guestbook of a profile is kept as the comments of the core under the account.
        $this->comments->deleteForSubjects('profile_guestbook', [$cleanId]);
    }

    /**
     * Удаляем все комментарии пользователя
     *
     * @param $cleanId
     * @return void
     */
    public function cleanComments(int $cleanId): void
    {
        $this->comments->deleteForUser($cleanId);
        // Удаляем посты из гостевой
        $this->db->exec("DELETE FROM `guest` WHERE `user_id` = '" . $cleanId . "'");
    }
}
