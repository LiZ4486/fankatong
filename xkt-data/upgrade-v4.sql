CREATE TABLE support_conversations (
    id INTEGER PRIMARY KEY,
    visitor_hash TEXT NOT NULL UNIQUE,
    source_key TEXT NOT NULL,
    awaiting_reply INTEGER NOT NULL DEFAULT 1 CHECK(awaiting_reply IN (0, 1)),
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);
CREATE INDEX support_source ON support_conversations(source_key, created_at);
CREATE INDEX support_queue ON support_conversations(awaiting_reply, updated_at, id);

CREATE TABLE support_messages (
    id INTEGER PRIMARY KEY,
    conversation_id INTEGER NOT NULL REFERENCES support_conversations(id) ON DELETE CASCADE,
    admin_id INTEGER REFERENCES users(id),
    body TEXT NOT NULL CHECK(length(body) BETWEEN 1 AND 1000),
    created_at TEXT NOT NULL
);
CREATE INDEX support_message_order ON support_messages(conversation_id, id);
