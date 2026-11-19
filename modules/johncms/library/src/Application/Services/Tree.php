<?php

/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

declare(strict_types=1);

namespace Johncms\Modules\Library\Application\Services;

use Johncms\NavChain;
use PDO;

class Tree
{
    private array $result = [];

    private int $start_id;

    private PDO $db;

    public function __construct(int $id)
    {
        $this->start_id = $id;
        $this->db       = di(PDO::class);
    }

    public function getChildsDir(int $parent = 0): self
    {
        $parent = (int) ($parent === 0 ? $this->start_id : $parent);
        $stmt   = $this->db->prepare('SELECT `id` FROM `library_cats` WHERE `parent` = ? AND `dir` = 1');
        $stmt->execute([$parent]);
        if ($stmt->rowCount()) {
            while ($child = $stmt->fetch()) {
                $this->result[] = $child['id'];
                $this->getChildsDir($child['id']);
            }
        }

        return $this;
    }

    public function processNavPanel(int $id = 0): self
    {
        $id   = (int) ($id === 0 ? $this->start_id : $id);
        $stmt = $this->db->prepare('SELECT `id`, `name`, `parent` FROM `library_cats` WHERE `id` = ? LIMIT 1');
        $stmt->execute([$id]);
        $parent       = $stmt->fetch();
        $this->result[] = ['id' => $parent['id'], 'name' => $parent['name']];
        if ($parent['parent'] !== 0) {
            $this->processNavPanel($parent['parent']);
        } else {
            krsort($this->result);
        }

        return $this;
    }

    /**
     * Puts the path collected by processNavPanel() into the breadcrumbs.
     */
    public function printNavPanel(): void
    {
        $navChain    = di(NavChain::class);
        $pathService = di(LibraryCategoryPathService::class);

        foreach ($this->result() as $value) {
            $navChain->add($value['name'], $pathService->getCategoryUrlById($value['id']) ?? '/library/');
        }
    }

    public function result(): array
    {
        return $this->result;
    }
}
