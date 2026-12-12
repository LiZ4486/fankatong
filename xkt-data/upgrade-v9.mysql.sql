CREATE TABLE IF NOT EXISTS password_resets (
    student_id BIGINT NOT NULL PRIMARY KEY,
    code_hash BINARY(32) NOT NULL,
    expires_at BIGINT NOT NULL,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS admin_operation_logs (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id BIGINT NOT NULL,
    action VARCHAR(40) NOT NULL,
    target VARCHAR(100) NOT NULL,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX log_actor (admin_id, id),
    INDEX log_action (action, id),
    FOREIGN KEY (admin_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS announcements (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(60) NOT NULL,
    body TEXT NOT NULL,
    status ENUM('draft','published','withdrawn') NOT NULL,
    pinned TINYINT(1) NOT NULL DEFAULT 0,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by BIGINT NOT NULL,
    updated_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    published_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NULL,
    INDEX public_order (status, pinned, published_at, id),
    FOREIGN KEY (updated_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
