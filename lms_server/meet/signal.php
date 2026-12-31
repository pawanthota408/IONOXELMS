<?php
/**
 * Ionoxe Meet — signaling endpoint.
 *
 * POST  { room_id, sender_id, target_id, type, payload, token }  -> store a signal
 * GET   ?room_id&peer_id&after_id&token                          -> fetch new signals
 *
 * Access is limited to an authenticated session that has actually entered the
 * room via room.php (a per-session room token is required).
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/meet.php';
date_default_timezone_set('Asia/Kolkata');

function meet_out($code, array $data)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!($conn instanceof mysqli)) {
    meet_out(503, ['status' => 'error', 'message' => 'Database unavailable']);
}

$identity = meet_current_identity();
if (!$identity) {
    meet_out(401, ['status' => 'error', 'message' => 'Not authenticated']);
}

$allowedTypes = ['join', 'offer', 'answer', 'ice', 'chat', 'state', 'leave', 'mute', 'kick', 'lock', 'mute-all'];
$maxPayload   = 200000; // 200 KB

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    if (strlen($raw) > $maxPayload) {
        meet_out(413, ['status' => 'error', 'message' => 'Signal too large']);
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        $data = $_POST;
    }

    $room  = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($data['room_id'] ?? ''));
    $token = (string) ($data['token'] ?? '');
    if ($room === '' || !meet_verify_room_token($room, $token)) {
        meet_out(403, ['status' => 'error', 'message' => 'Invalid or expired room session']);
    }

    $type = (string) ($data['type'] ?? '');
    if (!in_array($type, $allowedTypes, true)) {
        meet_out(400, ['status' => 'error', 'message' => 'Unsupported signal type']);
    }

    $clientId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($data['sender_id'] ?? ''));
    if ($clientId === '') {
        meet_out(400, ['status' => 'error', 'message' => 'Missing sender id']);
    }
    $sender = $identity['id'] . ':' . $clientId;

    $target = preg_replace('/[^A-Za-z0-9_:-]/', '', (string) ($data['target_id'] ?? ''));

    $payload = $data['payload'] ?? [];
    if (!is_array($payload)) {
        $payload = ['value' => $payload];
    }

    // Server-side sanitising: peers cannot spoof names or pad the DB.
    if ($type === 'chat') {
        $text = trim((string) ($payload['text'] ?? ''));
        $text = function_exists('mb_substr') ? mb_substr($text, 0, 1000) : substr($text, 0, 1000);
        if ($text === '') {
            meet_out(400, ['status' => 'error', 'message' => 'Empty message']);
        }
        $payload = ['name' => $identity['name'], 'text' => $text];
    } elseif ($type === 'state') {
        $payload = [
            'mic'     => !empty($payload['mic']),
            'cam'     => !empty($payload['cam']),
            'sharing' => !empty($payload['sharing']),
        ];
    } elseif ($type === 'join') {
        $payload = [
            'name' => $identity['name'],
            'role' => $identity['is_host'] ? 'host' : 'participant',
        ];
    }

    $isHost = meet_room_is_host($room);

    if (in_array($type, ['mute', 'kick', 'lock', 'mute-all'], true) && !$isHost) {
        meet_out(403, ['status' => 'error', 'message' => 'Host permission required']);
    }

    meet_ensure_tables($conn);

    if ($type === 'join') {
        $locked = false;
        $st = $conn->prepare("SELECT is_locked FROM meet_room_state WHERE room_id=? LIMIT 1");
        if ($st) {
            $st->bind_param('s', $room);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $locked = !empty($row['is_locked']);
            $st->close();
        }
        if ($locked && !$identity['is_host']) {
            meet_out(423, ['status' => 'error', 'code' => 'locked', 'message' => 'This class is locked by the host.']);
        }

        // Auto-mark attendance for students joining a scheduled class.
        if (!empty($identity['student_id'])) {
            $courseId = meet_room_course($room);
            if ($courseId > 0) {
                meet_mark_attendance($conn, (int) $identity['student_id'], $courseId);
            }
        }

        // Housekeeping belongs on join, not on every poll.
        $conn->query("DELETE FROM webrtc_signals WHERE created_at < (NOW() - INTERVAL 2 HOUR)");
    }

    if ($type === 'lock') {
        $locked = !empty($payload['locked']);
        $st = $conn->prepare("INSERT INTO meet_room_state (room_id, is_locked) VALUES (?, ?) ON DUPLICATE KEY UPDATE is_locked=VALUES(is_locked)");
        if ($st) {
            $flag = $locked ? 1 : 0;
            $st->bind_param('si', $room, $flag);
            $st->execute();
            $st->close();
        }
        $payload = ['locked' => (bool) $locked];
    }

    $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
    $st = $conn->prepare("INSERT INTO webrtc_signals (room_id, sender_id, target_id, type, payload) VALUES (?, ?, ?, ?, ?)");
    if (!$st) {
        meet_out(500, ['status' => 'error', 'message' => 'Could not write signal']);
    }
    $st->bind_param('sssss', $room, $sender, $target, $type, $encoded);
    if (!$st->execute()) {
        meet_out(500, ['status' => 'error', 'message' => 'Could not write signal']);
    }
    $id = $conn->insert_id;
    $st->close();

    meet_out(200, ['status' => 'success', 'id' => $id]);
}

/* ----------------------------- GET (poll) ----------------------------- */

$room   = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['room_id'] ?? ''));
$token  = (string) ($_GET['token'] ?? '');
$peerId = preg_replace('/[^A-Za-z0-9_:-]/', '', (string) ($_GET['peer_id'] ?? ''));
$after  = max(0, (int) ($_GET['after_id'] ?? 0));

if ($room === '' || !meet_verify_room_token($room, $token)) {
    meet_out(403, ['status' => 'error', 'message' => 'Invalid or expired room session']);
}
if ($peerId === '') {
    meet_out(400, ['status' => 'error', 'message' => 'Missing peer id']);
}

meet_ensure_tables($conn);

$signals = [];
$st = $conn->prepare("
    SELECT id, sender_id, target_id, type, payload
    FROM webrtc_signals
    WHERE room_id = ? AND id > ? AND sender_id != ?
      AND (target_id = '' OR target_id = ?)
    ORDER BY id ASC
    LIMIT 200
");
if ($st) {
    $st->bind_param('siss', $room, $after, $peerId, $peerId);
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $signals[] = $r;
    }
    $st->close();
}

echo json_encode(['status' => 'success', 'signals' => $signals], JSON_UNESCAPED_UNICODE);
