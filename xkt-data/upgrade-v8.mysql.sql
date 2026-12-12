CREATE TABLE IF NOT EXISTS student_roster (
    staged TINYINT UNSIGNED NOT NULL,
    student_key BINARY(32) NOT NULL,
    profile_key BINARY(32) NOT NULL,
    PRIMARY KEY (staged, student_key)
) ENGINE=InnoDB;
