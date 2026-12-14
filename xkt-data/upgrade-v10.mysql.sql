CREATE TABLE IF NOT EXISTS registration_codes (
    student_key BINARY(32) PRIMARY KEY,
    code_hash BINARY(32) NOT NULL,
    expires_at BIGINT NOT NULL,
    INDEX registration_expiry (expires_at)
) ENGINE=InnoDB;
