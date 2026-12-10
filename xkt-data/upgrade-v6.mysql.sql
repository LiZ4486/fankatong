SET @notifications_fk = (
    SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications'
        AND REFERENCED_TABLE_NAME = 'applications' AND UPDATE_RULE <> 'CASCADE'
    LIMIT 1
);
SET @notifications_fk_change = IF(@notifications_fk IS NULL, 'SELECT 1', CONCAT(
    'ALTER TABLE notifications DROP FOREIGN KEY `', REPLACE(@notifications_fk, '`', '``'), '`, ',
    'ADD CONSTRAINT notifications_application_owner FOREIGN KEY (application_id, student_id) ',
    'REFERENCES applications(id, student_id) ON UPDATE CASCADE'
));
PREPARE notifications_fk_change FROM @notifications_fk_change;
EXECUTE notifications_fk_change;
DEALLOCATE PREPARE notifications_fk_change;
