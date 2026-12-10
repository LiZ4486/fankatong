CREATE TABLE IF NOT EXISTS support_conversations (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    visitor_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    source_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    awaiting_reply TINYINT NOT NULL DEFAULT 1,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX support_source (source_key, created_at),
    INDEX support_queue (awaiting_reply, updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS support_messages (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT NOT NULL,
    admin_id BIGINT DEFAULT NULL,
    body VARCHAR(1000) NOT NULL,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX support_message_order (conversation_id, id),
    FOREIGN KEY (conversation_id) REFERENCES support_conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
