-- Rebuild only applications while the initializer holds its SQLite migration lock.
CREATE TEMP TABLE saved_applications AS SELECT * FROM applications;
DROP TABLE applications;
CREATE TABLE applications (
    id INTEGER PRIMARY KEY,
    number TEXT NOT NULL UNIQUE,
    student_id INTEGER NOT NULL REFERENCES users(id),
    student_name TEXT NOT NULL,
    student_no TEXT NOT NULL,
    college TEXT NOT NULL DEFAULT '',
    class_name TEXT NOT NULL DEFAULT '',
    reason TEXT NOT NULL CHECK(reason IN ('lost', 'damaged', 'other')),
    phone TEXT NOT NULL CHECK(phone = '' OR length(phone) = 11 AND phone GLOB '1[3-9]*'
                             AND phone NOT GLOB '*[^0-9]*'),
    description TEXT NOT NULL DEFAULT '' CHECK(length(description) <= 500),
    status TEXT NOT NULL DEFAULT 'pending'
        CHECK(status IN ('pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed')),
    review_note TEXT NOT NULL DEFAULT '' CHECK(length(review_note) <= 500),
    pickup_at TEXT,
    pickup_location TEXT NOT NULL DEFAULT '' CHECK(length(pickup_location) <= 120),
    pickup_note TEXT NOT NULL DEFAULT '' CHECK(length(pickup_note) <= 500),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL CHECK(updated_at >= created_at),
    CHECK(status NOT IN ('pending', 'withdrawn') OR review_note = ''),
    CHECK(status != 'rejected' OR length(trim(review_note, ' ' || char(9, 10, 13))) > 0),
    CHECK(
        (status IN ('scheduled', 'completed', 'closed') AND pickup_at IS NOT NULL
         AND strftime('%Y-%m-%dT%H:%M', pickup_at, '+0 minutes') IS pickup_at
         AND length(trim(pickup_location, ' ' || char(9, 10, 13))) > 0)
        OR (status NOT IN ('scheduled', 'completed', 'closed') AND pickup_at IS NULL
            AND pickup_location = '' AND pickup_note = '')
    ),
    UNIQUE(id, student_id)
);
INSERT INTO applications SELECT * FROM saved_applications;
DROP TABLE saved_applications;
CREATE UNIQUE INDEX applications_single_active
    ON applications(student_id) WHERE status IN ('pending', 'approved', 'scheduled');
CREATE INDEX applications_student ON applications(student_id, id DESC);
CREATE INDEX applications_status ON applications(status, id DESC);
CREATE TRIGGER applications_pending_insert
BEFORE INSERT ON applications
WHEN NEW.status != 'pending'
  OR (SELECT role FROM users WHERE id = NEW.student_id) IS NOT 'student'
BEGIN
    SELECT RAISE(ABORT, 'application must start pending and belong to a student');
END;
CREATE TRIGGER applications_status_transition
BEFORE UPDATE OF status ON applications
WHEN NOT (
    (OLD.status = 'pending' AND NEW.status IN ('approved', 'rejected', 'withdrawn'))
    OR (OLD.status = 'approved' AND NEW.status = 'scheduled')
    OR (OLD.status = 'scheduled' AND NEW.status IN ('scheduled', 'completed', 'closed'))
)
BEGIN
    SELECT RAISE(ABORT, 'invalid application status transition');
END;
