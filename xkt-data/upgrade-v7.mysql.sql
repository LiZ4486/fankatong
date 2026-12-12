CREATE TABLE IF NOT EXISTS security_rate_limits (
    bucket_key BINARY(32) PRIMARY KEY,
    window_ends BIGINT UNSIGNED NOT NULL,
    attempt_count SMALLINT UNSIGNED NOT NULL,
    INDEX security_limits_expiry (window_ends)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
