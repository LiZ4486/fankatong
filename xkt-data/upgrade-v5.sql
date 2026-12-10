ALTER TABLE support_conversations ADD COLUMN human_requested INTEGER NOT NULL DEFAULT 1 CHECK(human_requested IN (0, 1));
ALTER TABLE support_messages ADD COLUMN is_bot INTEGER NOT NULL DEFAULT 0 CHECK(is_bot IN (0, 1));
