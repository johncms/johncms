<?php

declare(strict_types=1);

use Johncms\Database\Migrations\Migration;

return new class extends Migration {
    /**
     * The files name the section of their topic and its category again. A topic moved to another
     * section used to leave its files behind, and they were listed and deleted with the old one.
     *
     * The files of a topic that is gone stay as they are.
     */
    public function up(): void
    {
        $this->db->execute(
            'UPDATE cms_forum_files SET
                cat = (
                    SELECT COALESCE(forum_sections.parent, 0)
                    FROM forum_topic
                    INNER JOIN forum_sections ON forum_sections.id = forum_topic.section_id
                    WHERE forum_topic.id = cms_forum_files.topic
                ),
                subcat = (SELECT forum_topic.section_id FROM forum_topic WHERE forum_topic.id = cms_forum_files.topic)
            WHERE EXISTS (
                SELECT 1
                FROM forum_topic
                INNER JOIN forum_sections ON forum_sections.id = forum_topic.section_id
                WHERE forum_topic.id = cms_forum_files.topic
                    AND (forum_sections.id <> cms_forum_files.subcat OR COALESCE(forum_sections.parent, 0) <> cms_forum_files.cat)
            )'
        );
    }
};
