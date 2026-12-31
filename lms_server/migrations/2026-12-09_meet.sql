-- Ionoxe Meet (built-in WebRTC live classes)
-- Run once on the LMS database. The application also creates these lazily with
-- CREATE TABLE IF NOT EXISTS, so running this file is optional but recommended.

CREATE TABLE IF NOT EXISTS webrtc_signals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room_id VARCHAR(100) NOT NULL,
    sender_id VARCHAR(96) NOT NULL,
    target_id VARCHAR(96) DEFAULT '',
    type VARCHAR(32) NOT NULL,
    payload LONGTEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_room_id (room_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS meet_room_state (
    room_id VARCHAR(100) NOT NULL PRIMARY KEY,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- No change is needed to training_schedules:
--   * an empty meeting_link means "use the built-in Ionoxe Meet room"
--   * the room id is derived from the schedule id: ionoxe-schedule-<id>
--   * external Zoom / Google Meet links continue to work unchanged.
--
-- Attendance: joining a scheduled room automatically marks the student present
-- for that course/date in the existing `attendance` table.
--
-- TURN (recommended for mobile / strict NAT): configure MEET_TURN_URL,
-- MEET_TURN_USERNAME and MEET_TURN_CREDENTIAL in lms_server/config.php
-- (or as environment variables) pointing at a coturn / managed TURN server.
