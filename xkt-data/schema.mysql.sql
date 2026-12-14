CREATE TABLE IF NOT EXISTS settings (
    `key` VARCHAR(64) NOT NULL PRIMARY KEY,
    value TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(64) NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL,
    role ENUM('student', 'admin') NOT NULL,
    college VARCHAR(255) NOT NULL DEFAULT '',
    class_name VARCHAR(255) NOT NULL DEFAULT '',
    phone VARCHAR(32) NOT NULL DEFAULT '',
    password_salt BINARY(16) NOT NULL,
    password_hash BINARY(32) NOT NULL,
    deleted_at CHAR(19) CHARACTER SET ascii DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS sessions (
    token_hash BINARY(32) NOT NULL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    expires_at BIGINT NOT NULL,
    INDEX sessions_expiry (expires_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS applications (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    number VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    student_id BIGINT NOT NULL,
    student_name VARCHAR(120) NOT NULL,
    student_no VARCHAR(64) NOT NULL,
    college VARCHAR(255) NOT NULL DEFAULT '',
    class_name VARCHAR(255) NOT NULL DEFAULT '',
    reason ENUM('lost', 'damaged', 'other') NOT NULL,
    phone CHAR(11) CHARACTER SET ascii NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    status ENUM('pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed') NOT NULL DEFAULT 'pending',
    review_note VARCHAR(500) NOT NULL DEFAULT '',
    pickup_at CHAR(16) CHARACTER SET ascii COLLATE ascii_bin,
    pickup_location VARCHAR(120) NOT NULL DEFAULT '',
    pickup_note VARCHAR(500) NOT NULL DEFAULT '',
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    active_student_id BIGINT GENERATED ALWAYS AS (
        CASE WHEN status IN ('pending', 'approved', 'scheduled') THEN student_id ELSE NULL END
    ) STORED,
    UNIQUE KEY applications_single_active (active_student_id),
    UNIQUE KEY applications_owner (id, student_id),
    INDEX applications_student (student_id, id),
    INDEX applications_status (status, id),
    FOREIGN KEY (student_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS application_events (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT NOT NULL,
    actor_id BIGINT NOT NULL,
    kind VARCHAR(32) NOT NULL,
    status ENUM('pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed') NOT NULL,
    title VARCHAR(120) NOT NULL,
    note TEXT NOT NULL,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    INDEX application_events_history (application_id, id),
    FOREIGN KEY (application_id) REFERENCES applications(id),
    FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT NOT NULL,
    student_id BIGINT NOT NULL,
    title VARCHAR(120) NOT NULL,
    body TEXT NOT NULL,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    read_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin,
    INDEX notifications_student (student_id, id),
    FOREIGN KEY (application_id, student_id) REFERENCES applications(id, student_id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS reschedule_requests (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    application_id BIGINT NOT NULL,
    status ENUM('pending', 'accepted', 'declined', 'cancelled') NOT NULL DEFAULT 'pending',
    note VARCHAR(500) NOT NULL,
    response TEXT,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    resolved_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin,
    pending_application_id BIGINT GENERATED ALWAYS AS (
        CASE WHEN status = 'pending' THEN application_id ELSE NULL END
    ) STORED,
    UNIQUE KEY reschedule_requests_single_pending (pending_application_id),
    INDEX reschedule_requests_history (application_id, id),
    FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS application_feedback (
    application_id BIGINT NOT NULL PRIMARY KEY,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(500) NOT NULL DEFAULT '',
    reply VARCHAR(500),
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    replied_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin,
    FOREIGN KEY (application_id) REFERENCES applications(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS support_conversations (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    visitor_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    source_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    awaiting_reply TINYINT NOT NULL DEFAULT 1,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    updated_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    human_requested TINYINT NOT NULL DEFAULT 1,
    INDEX support_source (source_key, created_at),
    INDEX support_human_queue (human_requested, awaiting_reply, updated_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS support_messages (
    id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT NOT NULL,
    admin_id BIGINT DEFAULT NULL,
    body VARCHAR(1000) NOT NULL,
    created_at CHAR(19) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_bot TINYINT NOT NULL DEFAULT 0,
    INDEX support_message_order (conversation_id, id),
    FOREIGN KEY (conversation_id) REFERENCES support_conversations(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS security_rate_limits (
    bucket_key BINARY(32) PRIMARY KEY,
    window_ends BIGINT UNSIGNED NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL,
    INDEX security_limits_expiry (window_ends)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS student_roster (
    staged TINYINT UNSIGNED NOT NULL,
    student_key BINARY(32) NOT NULL,
    profile_key BINARY(32) NOT NULL,
    PRIMARY KEY (staged, student_key)
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS registration_codes (
    student_key BINARY(32) PRIMARY KEY,
    code_hash BINARY(32) NOT NULL,
    expires_at BIGINT NOT NULL,
    INDEX registration_expiry (expires_at)
) ENGINE=InnoDB;
