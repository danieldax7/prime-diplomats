-- PRIME DIPLOMATS: per-admin read state for notifications.
-- Safe to run more than once. Does not touch the existing `notifications` table or its rows.
CREATE TABLE IF NOT EXISTS notification_reads (
    admin_id        BIGINT UNSIGNED NOT NULL,
    notification_id BIGINT UNSIGNED NOT NULL,
    read_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (admin_id, notification_id),
    KEY idx_notification_reads_notification (notification_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
