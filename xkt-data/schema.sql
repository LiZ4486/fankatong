CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY NOT NULL,
    value TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY,
    username TEXT NOT NULL UNIQUE CHECK(length(username) BETWEEN 1 AND 64),
    name TEXT NOT NULL CHECK(length(name) BETWEEN 1 AND 120),
    role TEXT NOT NULL CHECK(role IN ('student', 'admin')),
    college TEXT NOT NULL DEFAULT '',
    class_name TEXT NOT NULL DEFAULT '',
    phone TEXT NOT NULL DEFAULT '',
    password_salt BLOB NOT NULL CHECK(length(password_salt) = 16),
    password_hash BLOB NOT NULL CHECK(length(password_hash) = 32)
);
CREATE TABLE IF NOT EXISTS sessions (
    token_hash BLOB PRIMARY KEY NOT NULL CHECK(length(token_hash) = 32),
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    expires_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS sessions_expiry ON sessions(expires_at);
CREATE TABLE IF NOT EXISTS applications (
    id INTEGER PRIMARY KEY,
    number TEXT NOT NULL UNIQUE,
    student_id INTEGER NOT NULL REFERENCES users(id),
    student_name TEXT NOT NULL,
    student_no TEXT NOT NULL,
    college TEXT NOT NULL DEFAULT '',
    class_name TEXT NOT NULL DEFAULT '',
    reason TEXT NOT NULL CHECK(reason IN ('lost', 'damaged', 'other')),
    phone TEXT NOT NULL CHECK(length(phone) = 11 AND phone GLOB '1[3-9]*'
                             AND phone NOT GLOB '*[^0-9]*'),
    description TEXT NOT NULL DEFAULT '' CHECK(length(description) <= 500),
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK(status IN ('pending', 'approved', 'rejected', 'scheduled', 'completed')),
    review_note TEXT NOT NULL DEFAULT '' CHECK(length(review_note) <= 500),
    pickup_at TEXT,
    pickup_location TEXT NOT NULL DEFAULT '' CHECK(length(pickup_location) <= 120),
    pickup_note TEXT NOT NULL DEFAULT '' CHECK(length(pickup_note) <= 500),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL CHECK(updated_at >= created_at),
    CHECK(status != 'pending' OR review_note = ''),
    CHECK(status != 'rejected' OR length(trim(review_note, ' ' || char(9, 10, 13))) > 0),
    CHECK(
        (status IN ('scheduled', 'completed') AND pickup_at IS NOT NULL
         AND strftime('%Y-%m-%dT%H:%M', pickup_at, '+0 minutes') IS pickup_at
         AND length(trim(pickup_location, ' ' || char(9, 10, 13))) > 0)
        OR (status NOT IN ('scheduled', 'completed') AND pickup_at IS NULL
            AND pickup_location = '' AND pickup_note = '')
    ),
    UNIQUE(id, student_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS applications_single_active
    ON applications(student_id) WHERE status IN ('pending', 'approved', 'scheduled');
CREATE INDEX IF NOT EXISTS applications_student ON applications(student_id, id DESC);
CREATE INDEX IF NOT EXISTS applications_status ON applications(status, id DESC);
CREATE TRIGGER IF NOT EXISTS applications_pending_insert
BEFORE INSERT ON applications
WHEN NEW.status != 'pending'
  OR (SELECT role FROM users WHERE id = NEW.student_id) IS NOT 'student'
BEGIN
    SELECT RAISE(ABORT, 'application must start pending and belong to a student');
END;
CREATE TRIGGER IF NOT EXISTS applications_status_transition
BEFORE UPDATE OF status ON applications
WHEN NOT (
    (OLD.status = 'pending' AND NEW.status IN ('approved', 'rejected'))
    OR (OLD.status = 'approved' AND NEW.status = 'scheduled')
    OR (OLD.status = 'scheduled' AND NEW.status IN ('scheduled', 'completed'))
)
BEGIN
    SELECT RAISE(ABORT, 'invalid application status transition');
END;
CREATE TABLE IF NOT EXISTS application_events (
    id INTEGER PRIMARY KEY,
    application_id INTEGER NOT NULL REFERENCES applications(id),
    actor_id INTEGER NOT NULL REFERENCES users(id),
    kind TEXT NOT NULL,
    status TEXT NOT NULL,
    title TEXT NOT NULL CHECK(length(title) > 0),
    note TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    CHECK(
        (kind = 'submit' AND status = 'pending')
        OR (kind = 'review' AND status IN ('approved', 'rejected'))
        OR (kind IN ('schedule', 'reschedule') AND status = 'scheduled')
        OR (kind = 'complete' AND status = 'completed')
    )
);
CREATE INDEX IF NOT EXISTS application_events_history ON application_events(application_id, id);
CREATE TRIGGER IF NOT EXISTS application_events_actor
BEFORE INSERT ON application_events
WHEN (SELECT status FROM applications WHERE id = NEW.application_id) IS NOT NEW.status
  OR (NEW.kind = 'submit' AND
      (SELECT student_id FROM applications WHERE id = NEW.application_id) IS NOT NEW.actor_id)
  OR (NEW.kind != 'submit' AND (SELECT role FROM users WHERE id = NEW.actor_id) IS NOT 'admin')
BEGIN
    SELECT RAISE(ABORT, 'event actor or status does not match application');
END;
CREATE TABLE IF NOT EXISTS notifications (
    id INTEGER PRIMARY KEY,
    application_id INTEGER NOT NULL,
    student_id INTEGER NOT NULL,
    title TEXT NOT NULL CHECK(length(title) > 0),
    body TEXT NOT NULL,
    created_at TEXT NOT NULL,
    read_at TEXT CHECK(read_at IS NULL OR read_at >= created_at),
    FOREIGN KEY(application_id, student_id) REFERENCES applications(id, student_id)
);
CREATE INDEX IF NOT EXISTS notifications_student ON notifications(student_id, id DESC);
