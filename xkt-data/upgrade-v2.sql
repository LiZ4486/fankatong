-- Managed by CardDb::initialize(): foreign_keys OFF on this connection,
-- BEGIN IMMEDIATE held, with schema version checked again under the lock.
-- The caller checks integrity / foreign keys before setting user_version and committing.
CREATE TABLE applications_v2 (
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
INSERT INTO applications_v2 (
    id, number, student_id, student_name, student_no, college, class_name, reason, phone, description,
    status, review_note, pickup_at, pickup_location, pickup_note, created_at, updated_at
)
SELECT id, number, student_id, student_name, student_no, college, class_name, reason, phone, description,
    status, review_note, pickup_at, pickup_location, pickup_note, created_at, updated_at
FROM applications;

CREATE TABLE application_events_v2 (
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
        OR (kind IN ('schedule', 'reschedule', 'request-reschedule', 'decline-reschedule') AND status = 'scheduled')
        OR (kind IN ('complete', 'feedback', 'respond-feedback') AND status = 'completed')
        OR (kind = 'withdraw' AND status = 'withdrawn')
        OR (kind = 'close' AND status = 'closed')
    )
);
INSERT INTO application_events_v2 (id, application_id, actor_id, kind, status, title, note, created_at)
SELECT id, application_id, actor_id, kind, status, title, note, created_at FROM application_events;

-- Keep child references pointed at the final table name. In particular,
-- notifications and its composite foreign key are not rebuilt or rewritten.
DROP TABLE application_events;
DROP TABLE applications;
ALTER TABLE applications_v2 RENAME TO applications;
ALTER TABLE application_events_v2 RENAME TO application_events;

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
CREATE INDEX application_events_history ON application_events(application_id, id);
CREATE TRIGGER application_events_actor
BEFORE INSERT ON application_events
WHEN (SELECT status FROM applications WHERE id = NEW.application_id) IS NOT NEW.status
  OR (NEW.kind IN ('submit', 'withdraw', 'request-reschedule', 'feedback') AND
      (SELECT student_id FROM applications WHERE id = NEW.application_id) IS NOT NEW.actor_id)
  OR (NEW.kind NOT IN ('submit', 'withdraw', 'request-reschedule', 'feedback') AND
      (SELECT role FROM users WHERE id = NEW.actor_id) IS NOT 'admin')
BEGIN
    SELECT RAISE(ABORT, 'event actor or status does not match application');
END;

CREATE TABLE reschedule_requests (
    id INTEGER PRIMARY KEY,
    application_id INTEGER NOT NULL REFERENCES applications(id),
    status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending', 'accepted', 'declined', 'cancelled')),
    note TEXT NOT NULL CHECK(length(note) BETWEEN 1 AND 500),
    response TEXT,
    created_at TEXT NOT NULL,
    resolved_at TEXT,
    CHECK(
        (status = 'pending' AND response IS NULL AND resolved_at IS NULL)
        OR (status != 'pending' AND response IS NOT NULL AND resolved_at IS NOT NULL AND resolved_at >= created_at)
    )
);
CREATE UNIQUE INDEX reschedule_requests_single_pending
    ON reschedule_requests(application_id) WHERE status = 'pending';
CREATE INDEX reschedule_requests_history ON reschedule_requests(application_id, id DESC);

CREATE TABLE application_feedback (
    application_id INTEGER PRIMARY KEY REFERENCES applications(id),
    rating INTEGER NOT NULL CHECK(typeof(rating) = 'integer' AND rating BETWEEN 1 AND 5),
    comment TEXT NOT NULL DEFAULT '' CHECK(length(comment) <= 500),
    reply TEXT CHECK(reply IS NULL OR length(reply) BETWEEN 1 AND 500),
    created_at TEXT NOT NULL,
    replied_at TEXT,
    CHECK(
        (reply IS NULL AND replied_at IS NULL)
        OR (reply IS NOT NULL AND replied_at IS NOT NULL AND replied_at >= created_at)
    )
);
