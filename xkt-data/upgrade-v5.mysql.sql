SET @support_schema_step = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'support_conversations' AND COLUMN_NAME = 'human_requested'
), 'SELECT 1', 'ALTER TABLE support_conversations ADD COLUMN human_requested TINYINT NOT NULL DEFAULT 1');
PREPARE support_schema_step FROM @support_schema_step;
EXECUTE support_schema_step;
DEALLOCATE PREPARE support_schema_step;

SET @support_schema_step = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'support_messages' AND COLUMN_NAME = 'is_bot'
), 'SELECT 1', 'ALTER TABLE support_messages ADD COLUMN is_bot TINYINT NOT NULL DEFAULT 0');
PREPARE support_schema_step FROM @support_schema_step;
EXECUTE support_schema_step;
DEALLOCATE PREPARE support_schema_step;

SET @support_schema_step = IF(EXISTS (
    SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'support_conversations' AND INDEX_NAME = 'support_human_queue'
), 'SELECT 1', 'ALTER TABLE support_conversations ADD INDEX support_human_queue (human_requested, awaiting_reply, updated_at, id)');
PREPARE support_schema_step FROM @support_schema_step;
EXECUTE support_schema_step;
DEALLOCATE PREPARE support_schema_step;
