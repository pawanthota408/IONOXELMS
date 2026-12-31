<?php
/**
 * Ionoxe Meet — shared helpers for the built-in WebRTC live class system.
 *
 * Safe to include from the student portal, trainer portal, admin/verticle pages
 * and the meet room itself. It does not open a database connection; callers pass
 * their existing mysqli handle where needed.
 */

if (!function_exists('meet_site_base')) {
    /**
     * Absolute base URL of the LMS (always ends with a slash).
     * Uses SITE_URL when defined, otherwise derives it from the current request.
     */
    function meet_site_base()
    {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        if (defined('SITE_URL') && SITE_URL) {
            $base = rtrim(SITE_URL, '/') . '/';
            return $base;
        }
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
        $root   = preg_replace('#/(meet|trainer|api|verticle)(/.*)?$#', '/', $script);
        if (!is_string($root) || $root === $script) {
            $root = rtrim(str_replace('\\', '/', dirname($script)), '/') . '/';
        }
        $base = $scheme . '://' . $host . $root;
        return $base;
    }
}

if (!function_exists('meet_is_internal_link')) {
    /**
     * A schedule is hosted on the built-in Ionoxe Meet when it has no external
     * link, or when the link uses the "ionoxe:" marker.
     */
    function meet_is_internal_link($link)
    {
        $link = trim((string) $link);
        return $link === '' || strncasecmp($link, 'ionoxe:', 7) === 0;
    }
}

if (!function_exists('meet_schedule_room')) {
    function meet_schedule_room($schedule_id)
    {
        return 'ionoxe-schedule-' . (int) $schedule_id;
    }
}

if (!function_exists('meet_room_url')) {
    function meet_room_url($room, $absolute = true)
    {
        $path = 'meet/room.php?room=' . urlencode((string) $room);
        return $absolute ? meet_site_base() . $path : $path;
    }
}

if (!function_exists('meet_schedule_url')) {
    /**
     * Resolve the join URL for a schedule row. External links pass through;
     * internal classes get a signed-in room URL.
     */
    function meet_schedule_url($schedule_id, $link = '', $absolute = true)
    {
        $link = trim((string) $link);
        if (!meet_is_internal_link($link)) {
            return $link;
        }
        return meet_room_url(meet_schedule_room($schedule_id), $absolute);
    }
}

if (!function_exists('meet_entry_secret')) {
    /**
     * Secret used to sign room-entry links (used by the Android app and any
     * link opened outside an existing PHP session). Set MEET_ENTRY_SECRET in
     * config.php, or rely on this stable fallback.
     */
    function meet_entry_secret()
    {
        if (defined('MEET_ENTRY_SECRET') && trim((string) MEET_ENTRY_SECRET) !== '') {
            return (string) MEET_ENTRY_SECRET;
        }
        $parts = [];
        if (defined('SITE_URL')) {
            $parts[] = (string) SITE_URL;
        }
        if (defined('DB_NAME')) {
            $parts[] = (string) DB_NAME;
        }
        if (defined('DB_PASS')) {
            $parts[] = (string) DB_PASS;
        }
        return hash('sha256', 'ionoxe-meet-entry|' . implode('|', $parts));
    }
}

if (!function_exists('meet_b64url_encode')) {
    function meet_b64url_encode($data)
    {
        return rtrim(strtr(base64_encode((string) $data), '+/', '-_'), '=');
    }
}

if (!function_exists('meet_b64url_decode')) {
    function meet_b64url_decode($data)
    {
        $data = (string) $data;
        $pad  = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}

if (!function_exists('meet_make_entry_token')) {
    /**
     * Create a signed, time-limited room-entry token for a student. The token
     * binds the student identity to a single room so it cannot be replayed on
     * another class.
     */
    function meet_make_entry_token($student_id, $name, $room, $ttl = 43200)
    {
        $student_id = (int) $student_id;
        $room       = (string) $room;
        if ($student_id <= 0 || $room === '') {
            return '';
        }
        $name = trim((string) $name);
        $payload = [
            'sid'  => $student_id,
            'name' => $name !== '' ? $name : 'Student',
            'room' => $room,
            'iat'  => time(),
            'exp'  => time() + max(60, (int) $ttl),
        ];
        $body = meet_b64url_encode(json_encode($payload, JSON_UNESCAPED_UNICODE));
        $sig  = meet_b64url_encode(hash_hmac('sha256', $body, meet_entry_secret(), true));
        return $body . '.' . $sig;
    }
}

if (!function_exists('meet_verify_entry_token')) {
    /**
     * Verify an entry token for the given room. Returns the payload array on
     * success, or null when the signature, expiry or room does not match.
     */
    function meet_verify_entry_token($token, $room)
    {
        if (!is_string($token) || strpos($token, '.') === false) {
            return null;
        }
        [$body, $sig] = explode('.', $token, 2);
        $expected = meet_b64url_encode(hash_hmac('sha256', $body, meet_entry_secret(), true));
        if (!hash_equals($expected, $sig)) {
            return null;
        }
        $decoded = meet_b64url_decode($body);
        if ($decoded === '') {
            return null;
        }
        $payload = json_decode($decoded, true);
        if (!is_array($payload) || empty($payload['sid']) || (int) $payload['sid'] <= 0) {
            return null;
        }
        if (empty($payload['exp']) || time() > (int) $payload['exp']) {
            return null;
        }
        if ((string) ($payload['room'] ?? '') !== (string) $room) {
            return null;
        }
        return $payload;
    }
}

if (!function_exists('meet_apply_entry_identity')) {
    /**
     * Turn a verified entry token into a student session, so the page and
     * signal.php can authenticate the WebView request.
     */
    function meet_apply_entry_identity($payload)
    {
        if (!is_array($payload) || empty($payload['sid'])) {
            return false;
        }
        $_SESSION['student_id'] = (int) $payload['sid'];
        $_SESSION['name']       = (string) ($payload['name'] ?? 'Student');
        $_SESSION['role']       = 'student';
        return true;
    }
}

if (!function_exists('meet_schedule_entry_url')) {
    /**
     * Join URL for a schedule. External links pass through unchanged; built-in
     * classes get a room URL carrying a signed entry token for this student.
     */
    function meet_schedule_entry_url($student_id, $name, $schedule_id, $link = '', $absolute = true, $ttl = 43200)
    {
        $link = trim((string) $link);
        if (!meet_is_internal_link($link)) {
            return $link;
        }
        $room  = meet_schedule_room($schedule_id);
        $url   = meet_room_url($room, $absolute);
        $token = meet_make_entry_token($student_id, $name, $room, $ttl);
        if ($token !== '') {
            $url .= (strpos($url, '?') === false ? '?' : '&') . 'entry=' . urlencode($token);
        }
        return $url;
    }
}

if (!function_exists('meet_current_identity')) {
    /**
     * Current logged-in person, normalised across the student / trainer /
     * verticle-admin session conventions.
     *
     * @return array|null
     */
    function meet_current_identity()
    {
        if (!empty($_SESSION['student_id']) && (int) $_SESSION['student_id'] > 0) {
            $sid  = (int) $_SESSION['student_id'];
            $name = $_SESSION['name'] ?? $_SESSION['student_name'] ?? 'Student';
            return [
                'id'         => 'student-' . $sid,
                'student_id' => $sid,
                'user_id'    => null,
                'name'       => trim((string) $name) !== '' ? trim((string) $name) : 'Student',
                'role'       => 'student',
                'is_host'    => false,
            ];
        }

        if (!empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0) {
            $uid      = (int) $_SESSION['user_id'];
            $role     = (string) ($_SESSION['role'] ?? 'staff');
            $hostRoles = ['trainer', 'director', 'manager', 'admin', 'verticle', 'vertical', 'superadmin'];
            $name     = $_SESSION['name'] ?? 'Staff';
            return [
                'id'         => 'staff-' . $uid,
                'student_id' => null,
                'user_id'    => $uid,
                'name'       => trim((string) $name) !== '' ? trim((string) $name) : 'Staff',
                'role'       => $role,
                'is_host'    => in_array(strtolower($role), $hostRoles, true),
            ];
        }

        return null;
    }
}

if (!function_exists('meet_home_url')) {
    function meet_home_url($identity)
    {
        $base = meet_site_base();
        if (!$identity) {
            return $base . 'index.php';
        }
        if (!empty($identity['student_id'])) {
            return $base . 'dashboard.php';
        }
        if (strtolower((string) $identity['role']) === 'trainer') {
            return $base . 'trainer/dashboard.php';
        }
        return $base . 'verticle/dashboard.php';
    }
}

if (!function_exists('meet_room_token')) {
    /**
     * Per-room, per-session token. The room page embeds it and signal.php
     * requires it for every read/write, so a room id alone is not enough.
     */
    function meet_room_token($room)
    {
        if (empty($_SESSION['meet_tokens'][$room])) {
            try {
                $_SESSION['meet_tokens'][$room] = bin2hex(random_bytes(16));
            } catch (Exception $e) {
                $_SESSION['meet_tokens'][$room] = sha1(uniqid('', true));
            }
        }
        return $_SESSION['meet_tokens'][$room];
    }
}

if (!function_exists('meet_verify_room_token')) {
    function meet_verify_room_token($room, $token)
    {
        $expected = $_SESSION['meet_tokens'][$room] ?? '';
        return is_string($token) && $expected !== '' && hash_equals($expected, $token);
    }
}

if (!function_exists('meet_set_room_host')) {
    function meet_set_room_host($room, $isHost)
    {
        $_SESSION['meet_host_rooms'][$room] = (bool) $isHost;
    }
}

if (!function_exists('meet_room_is_host')) {
    function meet_room_is_host($room)
    {
        return !empty($_SESSION['meet_host_rooms'][$room]);
    }
}

if (!function_exists('meet_set_room_course')) {
    function meet_set_room_course($room, $courseId)
    {
        $_SESSION['meet_course'][$room] = (int) $courseId;
    }
}

if (!function_exists('meet_room_course')) {
    function meet_room_course($room)
    {
        return (int) ($_SESSION['meet_course'][$room] ?? 0);
    }
}

if (!function_exists('meet_ensure_tables')) {
    function meet_ensure_tables($conn)
    {
        static $done = false;
        if ($done || !($conn instanceof mysqli)) {
            return;
        }
        $done = true;
        $conn->query("CREATE TABLE IF NOT EXISTS webrtc_signals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id VARCHAR(100) NOT NULL,
            sender_id VARCHAR(96) NOT NULL,
            target_id VARCHAR(96) DEFAULT '',
            type VARCHAR(32) NOT NULL,
            payload LONGTEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_room_id (room_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Older deployments created webrtc_signals without targeted routing.
        $col = $conn->query("SHOW COLUMNS FROM webrtc_signals LIKE 'target_id'");
        if ($col && $col->num_rows === 0) {
            $conn->query("ALTER TABLE webrtc_signals ADD COLUMN target_id VARCHAR(96) NOT NULL DEFAULT '' AFTER sender_id");
        }

        $conn->query("CREATE TABLE IF NOT EXISTS meet_room_state (
            room_id VARCHAR(100) NOT NULL PRIMARY KEY,
            is_locked TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('meet_mark_attendance')) {
    /**
     * Mark a student present for today's class. Reuses the existing attendance
     * table so the current attendance pages / app show it automatically.
     */
    function meet_mark_attendance($conn, $student_id, $course_id)
    {
        if (!($conn instanceof mysqli) || $student_id <= 0 || $course_id <= 0) {
            return;
        }
        $today = date('Y-m-d');
        $ins = $conn->prepare("
            INSERT INTO attendance (student_id, course_id, date, status, created_at)
            VALUES (?, ?, ?, 'present', NOW())
            ON DUPLICATE KEY UPDATE status='present', created_at=NOW()
        ");
        if (!$ins) {
            return;
        }
        $ins->bind_param('iis', $student_id, $course_id, $today);
        $ins->execute();
        $ins->close();
    }
}

if (!function_exists('meet_ice_servers')) {
    /**
     * ICE servers for the browser. Configure TURN in config.php (or via env)
     * when calling from behind strict NAT / mobile networks.
     */
    function meet_ice_servers()
    {
        $servers = [];

        $stun = defined('MEET_STUN_URL') ? trim((string) MEET_STUN_URL) : 'stun:stun.l.google.com:19302';
        if ($stun !== '') {
            $servers[] = ['urls' => $stun];
        }

        if (defined('MEET_TURN_URL') && trim((string) MEET_TURN_URL) !== '') {
            $urls = array_filter(array_map('trim', explode(',', (string) MEET_TURN_URL)));
            foreach ($urls as $url) {
                $entry = ['urls' => $url];
                if (defined('MEET_TURN_USERNAME') && MEET_TURN_USERNAME !== '') {
                    $entry['username'] = MEET_TURN_USERNAME;
                }
                if (defined('MEET_TURN_CREDENTIAL') && MEET_TURN_CREDENTIAL !== '') {
                    $entry['credential'] = MEET_TURN_CREDENTIAL;
                }
                $servers[] = $entry;
            }
        }

        return $servers;
    }
}
