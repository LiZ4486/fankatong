SET @account_step = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'users' AND COLUMN_NAME = 'deleted_at'
), 'SELECT 1', 'ALTER TABLE users ADD COLUMN deleted_at CHAR(19) CHARACTER SET ascii DEFAULT NULL');
PREPARE account_step FROM @account_step;
EXECUTE account_step;
DEALLOCATE PREPARE account_step;
