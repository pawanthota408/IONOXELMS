<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/meet.php';
date_default_timezone_set('Asia/Kolkata');

$room = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['room'] ?? ''));
if ($room === '') {
    $room = 'ionoxe-live-1';
}
$room = substr($room, 0, 100);

// A signed entry link (dashboard / Android app) can bootstrap a session even
// when the browser or WebView has no LMS cookie yet.
if (!empty($_GET['entry']) && !meet_current_identity()) {
    $entry = meet_verify_entry_token((string) $_GET['entry'], $room);
    if ($entry) {
        meet_apply_entry_identity($entry);
    }
}

$identity = meet_current_identity();
if (!$identity) {
    header('Location: ../index.php');
    exit;
}
if (!($conn instanceof mysqli)) {
    http_response_code(503);
    exit('The class service is temporarily unavailable.');
}

$schedule    = null;
$courseId    = 0;
$roomTitle   = 'Ionoxe Live Class';
$trainerName = '';

if (preg_match('/^ionoxe-schedule-(\d+)$/', $room, $m)) {
    $scheduleId = (int) $m[1];
    $stmt = $conn->prepare("
        SELECT ts.*, c.title AS course_title, t.name AS trainer_name
        FROM training_schedules ts
        LEFT JOIN courses c ON ts.course_id = c.id
        LEFT JOIN trainers t ON ts.trainer_id = t.id
        WHERE ts.id = ? LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param('i', $scheduleId);
        $stmt->execute();
        $schedule = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$schedule) {
        http_response_code(404);
        exit('This live class could not be found.');
    }

    $courseId    = (int) $schedule['course_id'];
    $roomTitle   = $schedule['course_title'] ?: 'Ionoxe Live Class';
    $trainerName = $schedule['trainer_name'] ?: '';

    if (!empty($identity['student_id'])) {
        $allowed = false;
        $en = $conn->prepare("SELECT 1 FROM enrollments WHERE student_id=? AND course_id=? LIMIT 1");
        if ($en) {
            $sid = (int) $identity['student_id'];
            $en->bind_param('ii', $sid, $courseId);
            $en->execute();
            $en->store_result();
            $allowed = $en->num_rows > 0;
            $en->close();
        }
        if (!$allowed) {
            http_response_code(403);
            exit('You are not enrolled in this class.');
        }
    } elseif (strtolower((string) $identity['role']) === 'trainer') {
        if (!empty($schedule['trainer_id']) && (int) $schedule['trainer_id'] !== (int) $identity['user_id']) {
            http_response_code(403);
            exit('This class is assigned to another trainer.');
        }
    }
}

$isHost   = !empty($identity['is_host']);
$token    = meet_room_token($room);
$ice      = meet_ice_servers();
$peerBase = $identity['id'];
$display  = $identity['name'];

meet_set_room_host($room, $isHost);
meet_set_room_course($room, $courseId);

if (!empty($identity['student_id'])) {
    $backUrl = '../dashboard.php';
} elseif (strtolower((string) $identity['role']) === 'trainer') {
    $backUrl = '../trainer/dashboard.php';
} else {
    $backUrl = '../verticle/dashboard.php';
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ionoxe Meet — <?= htmlspecialchars($roomTitle, ENT_QUOTES, 'UTF-8') ?></title>
<style>
    :root {
        --bg: #0b1220;
        --panel: #131c2e;
        --panel-2: #1b2740;
        --line: #2a3853;
        --text: #eef2f8;
        --muted: #9aa8bd;
        --brand: #16a34a;
        --brand-2: #22c55e;
        --danger: #dc2626;
        --warn: #f59e0b;
    }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body {
        margin: 0; background: var(--bg); color: var(--text);
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        display: flex; flex-direction: column; height: 100vh; overflow: hidden;
    }
    button { font: inherit; }
    .topbar {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 10px 16px; background: var(--panel); border-bottom: 1px solid var(--line);
        flex-wrap: wrap;
    }
    .brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .logo {
        width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center;
        background: linear-gradient(135deg, var(--brand), var(--brand-2)); font-weight: 800; color: #04120a;
    }
    .brand-text { min-width: 0; }
    .brand-title { font-weight: 700; font-size: 15px; line-height: 1.1; }
    .brand-sub { color: var(--muted); font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 52vw; }
    .top-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .pill {
        border: 1px solid var(--line); background: var(--panel-2); color: var(--muted);
        padding: 5px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
    }
    .pill.live { color: #d1fae5; border-color: #14532d; background: #052e1b; }
    .pill.lock { color: #fde68a; border-color: #78350f; background: #3b2506; display: none; }
    .btn {
        border: 1px solid var(--line); background: var(--panel-2); color: var(--text);
        padding: 8px 13px; border-radius: 9px; cursor: pointer; font-size: 13px; font-weight: 600;
    }
    .btn:hover { filter: brightness(1.12); }
    .btn.brand { background: var(--brand); border-color: var(--brand); color: #fff; }
    .btn.danger { background: var(--danger); border-color: var(--danger); color: #fff; }
    .btn.off { background: #4b5563; border-color: #4b5563; }
    .btn[disabled] { opacity: .5; cursor: not-allowed; }

    .layout { flex: 1; display: flex; min-height: 0; }
    .stage { flex: 1; display: flex; flex-direction: column; min-width: 0; }
    .videos {
        flex: 1; display: grid; gap: 12px; padding: 14px; overflow-y: auto;
        grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
        align-content: center;
    }
    .tile {
        position: relative; background: #050b15; border: 1px solid var(--line);
        border-radius: 14px; overflow: hidden; aspect-ratio: 16 / 9; min-height: 150px;
    }
    .tile video { width: 100%; height: 100%; object-fit: cover; display: block; }
    .tile .tag {
        position: absolute; left: 10px; bottom: 10px; max-width: calc(100% - 20px);
        background: rgba(5, 11, 21, .78); border: 1px solid rgba(255,255,255,.08);
        padding: 4px 9px; border-radius: 8px; font-size: 12px; font-weight: 600;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .tile .you { position: absolute; right: 10px; bottom: 10px; font-size: 11px; color: var(--brand-2); font-weight: 700; }
    .empty-stage { color: var(--muted); text-align: center; padding: 30px; }

    .side {
        width: 320px; max-width: 38vw; background: var(--panel); border-left: 1px solid var(--line);
        display: flex; flex-direction: column; min-height: 0;
    }
    .side-section { padding: 12px 14px; border-bottom: 1px solid var(--line); }
    .side-title { font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--muted); margin-bottom: 8px; }
    #participants { display: flex; flex-direction: column; gap: 5px; max-height: 190px; overflow-y: auto; }
    .prow { display: flex; align-items: center; gap: 7px; font-size: 13px; }
    .pdot { width: 7px; height: 7px; border-radius: 50%; background: var(--brand-2); flex: none; }
    .pdot.off { background: var(--danger); }
    .pname { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .pflags { color: var(--muted); font-size: 11px; }
    .mini { border: 1px solid var(--line); background: var(--panel-2); color: var(--text); border-radius: 6px; padding: 2px 6px; font-size: 10px; cursor: pointer; }
    .mini.danger { border-color: #7f1d1d; background: #3b0d0d; color: #fecaca; }

    .chat { flex: 1; display: flex; flex-direction: column; min-height: 0; }
    .chat-msgs { flex: 1; overflow-y: auto; padding: 12px 14px; display: flex; flex-direction: column; gap: 8px; font-size: 13px; }
    .msg strong { color: #86efac; font-weight: 700; }
    .msg span { word-break: break-word; }
    .chat-input { display: flex; gap: 8px; padding: 10px; border-top: 1px solid var(--line); }
    .chat-input input {
        flex: 1; min-width: 0; background: var(--bg); border: 1px solid var(--line);
        color: var(--text); border-radius: 8px; padding: 9px 11px; outline: none;
    }
    .chat-input input:focus { border-color: var(--brand); }

    .controls {
        display: flex; align-items: center; justify-content: center; gap: 10px; flex-wrap: wrap;
        padding: 11px 14px; background: var(--panel); border-top: 1px solid var(--line);
    }
    .controls .spacer { flex: 1; }

    #toasts { position: fixed; top: 14px; left: 50%; transform: translateX(-50%); z-index: 60; display: flex; flex-direction: column; gap: 8px; align-items: center; pointer-events: none; }
    .toast { background: #0f172a; border: 1px solid var(--line); color: var(--text); padding: 9px 14px; border-radius: 10px; font-size: 13px; box-shadow: 0 10px 30px rgba(0,0,0,.35); animation: fade .2s ease; }
    @keyframes fade { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: none; } }

    .overlay { position: fixed; inset: 0; z-index: 70; background: rgba(3, 8, 17, .88); display: none; place-items: center; padding: 20px; }
    .overlay.show { display: grid; }
    .overlay-card { background: var(--panel); border: 1px solid var(--line); border-radius: 16px; padding: 24px; max-width: 420px; text-align: center; }
    .overlay-card h2 { margin: 0 0 8px; font-size: 20px; }
    .overlay-card p { color: var(--muted); margin: 0 0 18px; line-height: 1.5; }

    #audioHint { display: none; position: absolute; left: 50%; top: 70px; transform: translateX(-50%); z-index: 20; }
    #audioHint.show { display: inline-block; }

    @media (max-width: 900px) {
        .layout { flex-direction: column; }
        .side { width: 100%; max-width: none; border-left: none; border-top: 1px solid var(--line); max-height: 42vh; }
        .videos { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); padding: 10px; }
        .brand-sub { max-width: 70vw; }
    }
</style>
</head>
<body>

<div class="topbar">
    <div class="brand">
        <div class="logo">I</div>
        <div class="brand-text">
            <div class="brand-title">Ionoxe Meet</div>
            <div class="brand-sub"><?= htmlspecialchars($roomTitle, ENT_QUOTES, 'UTF-8') ?><?= $trainerName ? ' · ' . htmlspecialchars($trainerName, ENT_QUOTES, 'UTF-8') : '' ?></div>
        </div>
    </div>
    <div class="top-actions">
        <span class="pill live">● LIVE</span>
        <span class="pill" id="pcountPill">1 in room</span>
        <span class="pill lock" id="lockBadge">🔒 Locked</span>
        <button class="btn" onclick="copyInvite()">Copy invite</button>
        <button class="btn danger" onclick="leaveRoom(false)">Leave</button>
    </div>
</div>

<div class="layout">
    <div class="stage">
        <button id="audioHint" class="btn brand" onclick="unlockAudio()">🔊 Tap to enable sound</button>
        <div class="videos" id="videos">
            <div class="tile" id="localTile">
                <video id="localVideo" autoplay muted playsinline></video>
                <div class="tag" id="localTag"><?= htmlspecialchars($display, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="you">You<?= $isHost ? ' · Host' : '' ?></div>
            </div>
        </div>
        <div class="controls">
            <button class="btn brand" id="micBtn" onclick="toggleMic()">Mic On</button>
            <button class="btn brand" id="camBtn" onclick="toggleCam()">Cam On</button>
            <button class="btn" id="shareBtn" onclick="toggleShare()">Share Screen</button>
            <?php if ($isHost): ?>
                <button class="btn" onclick="muteAll()">Mute All</button>
                <button class="btn" id="lockBtn" onclick="toggleLock()">Lock Room</button>
            <?php endif; ?>
            <span class="spacer"></span>
            <button class="btn danger" onclick="leaveRoom(false)">Leave Class</button>
        </div>
    </div>

    <aside class="side">
        <div class="side-section">
            <div class="side-title">Participants</div>
            <div id="participants"></div>
        </div>
        <div class="side-section chat" style="border-bottom:none;">
            <div class="side-title" style="margin-bottom:6px;">Live Chat</div>
            <div class="chat-msgs" id="chatMsgs"></div>
            <div class="chat-input">
                <input id="chatText" placeholder="Type a message..." autocomplete="off">
                <button class="btn brand" onclick="sendChat()">Send</button>
            </div>
        </div>
    </aside>
</div>

<div id="toasts"></div>

<div class="overlay" id="lockOverlay">
    <div class="overlay-card">
        <h2>Class is locked</h2>
        <p>The host has locked this room. Please ask your trainer to unlock it, then try again.</p>
        <a class="btn brand" href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>">Back to dashboard</a>
    </div>
</div>

<script>
const ROOM       = <?= json_encode($room) ?>;
const TOKEN      = <?= json_encode($token) ?>;
const PEER_BASE  = <?= json_encode($peerBase) ?>;
const USER_NAME  = <?= json_encode($display) ?>;
const IS_HOST    = <?= $isHost ? 'true' : 'false' ?>;
const ICE        = <?= json_encode($ice) ?>;
const BACK_URL   = <?= json_encode($backUrl) ?>;

const CLIENT_ID = Math.random().toString(36).slice(2, 10);
const peerId = PEER_BASE + ':' + CLIENT_ID; // full id used for routing/UI
const peers = {};
const pendingIce = {};
const domIds = {};
let domSeq = 0;
let localStream = null;
let cameraTrack = null;
let screenStream = null;
let sharing = false;
let micOn = true;
let camOn = true;
let myJoinId = 0;
let lastSignalId = 0;
let pollTimer = null;
let leaving = false;
let locked = false;

const participants = {};
participants[peerId] = { name: USER_NAME, mic: true, cam: true, sharing: false, me: true };

function domId(remoteId) {
    if (!domIds[remoteId]) domIds[remoteId] = 'r' + (++domSeq);
    return domIds[remoteId];
}

function toast(message) {
    const wrap = document.getElementById('toasts');
    const el = document.createElement('div');
    el.className = 'toast';
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(() => el.remove(), 3500);
}

function postSignal(targetId, type, payload, keepalive) {
    const body = JSON.stringify({
        room_id: ROOM,
        sender_id: CLIENT_ID,
        target_id: targetId || '',
        type: type,
        payload: payload || {},
        token: TOKEN
    });
    return fetch('signal.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: body,
        keepalive: !!keepalive
    }).then(r => r.json()).catch(() => ({ status: 'error' }));
}

async function start() {
    try {
        localStream = await navigator.mediaDevices.getUserMedia({
            video: { width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: true
        });
        cameraTrack = localStream.getVideoTracks()[0] || null;
        const lv = document.getElementById('localVideo');
        lv.srcObject = localStream;
        lv.muted = true;
    } catch (e) {
        toast('Camera/mic unavailable — joining with receive-only access.');
        localStream = new MediaStream();
    }

    const res = await postSignal('', 'join', {});
    if (!res || res.status !== 'success') {
        if (res && res.code === 'locked') {
            if (localStream) localStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
            document.getElementById('lockOverlay').classList.add('show');
            return;
        }
        toast('Could not join the class. Please refresh and try again.');
        return;
    }
    myJoinId = Number(res.id) || 0;
    renderParticipants();
    updateLocalTag();
    pollLoop();
}

function pollLoop() {
    if (leaving) return;
    const run = () => pollSignals().finally(() => {
        if (!leaving) pollTimer = setTimeout(pollLoop, 1100);
    });
    run();
}

async function pollSignals() {
    const url = 'signal.php?room_id=' + encodeURIComponent(ROOM) +
        '&peer_id=' + encodeURIComponent(peerId) +
        '&after_id=' + lastSignalId +
        '&token=' + encodeURIComponent(TOKEN);
    let data;
    try {
        const res = await fetch(url, { cache: 'no-store' });
        if (!res.ok) return;
        data = await res.json();
    } catch (e) {
        return;
    }
    if (!data || !data.signals) return;
    for (const s of data.signals) {
        lastSignalId = Math.max(lastSignalId, Number(s.id) || 0);
        let p = s.payload;
        if (typeof p === 'string') {
            try { p = JSON.parse(p || '{}'); } catch (e) { p = {}; }
        }
        await handleSignal(s, p || {});
    }
}

async function handleSignal(s, p) {
    switch (s.type) {
        case 'join': {
            const st = participants[s.sender_id] || {};
            participants[s.sender_id] = {
                name: p.name || st.name || 'Participant',
                mic: p.mic !== false,
                cam: p.cam !== false,
                sharing: !!p.sharing
            };
            renderParticipants();
            // Only existing peers initiate, and only toward people who joined
            // after them (prevents offer glare when two people join together).
            if (Number(s.id) > myJoinId) {
                const pc = createPeer(s.sender_id, participants[s.sender_id].name);
                await makeOffer(s.sender_id, pc);
                broadcastState();
            }
            break;
        }
        case 'offer': {
            const pc = createPeer(s.sender_id, participants[s.sender_id]?.name || 'Participant');
            try {
                await setRemote(pc, s.sender_id, p);
                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);
                await postSignal(s.sender_id, 'answer', pc.localDescription);
            } catch (e) { console.warn('offer failed', e); }
            break;
        }
        case 'answer': {
            const peer = peers[s.sender_id];
            if (peer) {
                try { await setRemote(peer.pc, s.sender_id, p); } catch (e) {}
            }
            break;
        }
        case 'ice': {
            const peer = peers[s.sender_id];
            if (!peer) break;
            if (peer.pc.remoteDescription && peer.pc.remoteDescription.type) {
                try { await peer.pc.addIceCandidate(new RTCIceCandidate(p)); } catch (e) {}
            } else {
                (pendingIce[s.sender_id] = pendingIce[s.sender_id] || []).push(p);
            }
            break;
        }
        case 'chat':
            appendChat(p.name || 'User', p.text || '');
            break;
        case 'state': {
            const st = participants[s.sender_id] || { name: peers[s.sender_id]?.name || 'Participant' };
            participants[s.sender_id] = Object.assign({}, st, {
                mic: p.mic !== false,
                cam: p.cam !== false,
                sharing: !!p.sharing
            });
            updateTile(s.sender_id);
            renderParticipants();
            break;
        }
        case 'leave':
            removePeer(s.sender_id);
            break;
        case 'mute':
            if (p.target === peerId) forceMute();
            if (participants[p.target]) {
                participants[p.target].mic = false;
                renderParticipants();
                updateTile(p.target);
            }
            break;
        case 'mute-all':
            forceMute();
            Object.keys(participants).forEach(id => { if (id !== peerId) participants[id].mic = false; });
            renderParticipants();
            toast('The host muted all participants.');
            break;
        case 'kick':
            if (p.target === peerId) {
                toast('You were removed from the class by the host.');
                setTimeout(() => leaveRoom(true), 700);
            } else {
                removePeer(p.target);
            }
            break;
        case 'lock':
            locked = !!p.locked;
            updateLockUI();
            if (locked && !IS_HOST) toast('The host locked the room.');
            break;
    }
}

function createPeer(remoteId, name) {
    if (peers[remoteId]) {
        if (name) peers[remoteId].name = name;
        return peers[remoteId].pc;
    }
    const pc = new RTCPeerConnection({ iceServers: ICE });
    peers[remoteId] = { pc: pc, name: name || 'Participant' };

    if (localStream) {
        localStream.getTracks().forEach(track => pc.addTrack(track, localStream));
    }
    if (sharing && screenStream) {
        const screenTrack = screenStream.getVideoTracks()[0];
        const sender = pc.getSenders().find(s => s.track && s.track.kind === 'video');
        if (sender && screenTrack) sender.replaceTrack(screenTrack);
    }

    pc.onicecandidate = e => {
        if (e.candidate) postSignal(remoteId, 'ice', e.candidate);
    };
    pc.ontrack = e => {
        attachRemote(remoteId, e.streams[0]);
    };
    pc.onconnectionstatechange = () => {
        if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
            removePeer(remoteId);
        }
    };
    return pc;
}

async function makeOffer(remoteId, pc) {
    try {
        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        await postSignal(remoteId, 'offer', pc.localDescription);
    } catch (e) { console.warn('offer create failed', e); }
}

async function setRemote(pc, remoteId, desc) {
    await pc.setRemoteDescription(new RTCSessionDescription(desc));
    const queued = pendingIce[remoteId] || [];
    pendingIce[remoteId] = [];
    for (const candidate of queued) {
        try { await pc.addIceCandidate(new RTCIceCandidate(candidate)); } catch (e) {}
    }
}

function attachRemote(remoteId, stream) {
    const id = domId(remoteId);
    let box = document.getElementById('box_' + id);
    if (!box) {
        box = document.createElement('div');
        box.className = 'tile';
        box.id = 'box_' + id;
        const vid = document.createElement('video');
        vid.id = 'vid_' + id;
        vid.autoplay = true;
        vid.playsInline = true;
        const tag = document.createElement('div');
        tag.className = 'tag';
        tag.id = 'tag_' + id;
        box.appendChild(vid);
        box.appendChild(tag);
        document.getElementById('videos').appendChild(box);
    }
    const vid = document.getElementById('vid_' + id);
    vid.srcObject = stream;
    vid.play().catch(() => {
        document.getElementById('audioHint') && document.getElementById('audioHint').classList.add('show');
    });
    updateTile(remoteId);
}

function updateTile(remoteId) {
    if (!domIds[remoteId]) return;
    const tag = document.getElementById('tag_' + domIds[remoteId]);
    const st = participants[remoteId] || {};
    if (tag) {
        let text = st.name || peers[remoteId]?.name || 'Participant';
        if (st.mic === false) text += ' · muted';
        if (st.sharing) text += ' · sharing';
        tag.textContent = text;
    }
}

function removePeer(remoteId) {
    const peer = peers[remoteId];
    if (peer) {
        try { peer.pc.close(); } catch (e) {}
        delete peers[remoteId];
    }
    delete participants[remoteId];
    if (domIds[remoteId]) {
        const box = document.getElementById('box_' + domIds[remoteId]);
        if (box) box.remove();
        delete domIds[remoteId];
    }
    delete pendingIce[remoteId];
    renderParticipants();
}

function renderParticipants() {
    const list = document.getElementById('participants');
    if (!list) return;
    list.innerHTML = '';
    const ids = Object.keys(participants);

    ids.forEach(id => {
        const st = participants[id];
        const row = document.createElement('div');
        row.className = 'prow';

        const dot = document.createElement('span');
        dot.className = 'pdot' + (st.mic === false ? ' off' : '');

        const name = document.createElement('span');
        name.className = 'pname';
        name.textContent = (st.name || 'Participant') + (st.me ? ' (You)' : '');

        const flags = document.createElement('span');
        flags.className = 'pflags';
        flags.textContent = (st.mic === false ? '🔇' : '') + (st.sharing ? ' 🖥' : '');

        row.appendChild(dot);
        row.appendChild(name);
        row.appendChild(flags);

        if (IS_HOST && !st.me) {
            const mute = document.createElement('button');
            mute.className = 'mini';
            mute.textContent = 'Mute';
            mute.onclick = () => {
                postSignal('', 'mute', { target: id });
                if (participants[id]) participants[id].mic = false;
                renderParticipants();
                updateTile(id);
            };
            const kick = document.createElement('button');
            kick.className = 'mini danger';
            kick.textContent = 'Kick';
            kick.onclick = () => {
                if (!confirm('Remove this participant from the class?')) return;
                postSignal('', 'kick', { target: id });
                removePeer(id);
            };
            row.appendChild(mute);
            row.appendChild(kick);
        }

        list.appendChild(row);
    });

    document.getElementById('pcountPill').textContent = ids.length + ' in room';
    const localTag = document.getElementById('localTag');
    if (localTag) localTag.textContent = USER_NAME + (micOn ? '' : ' · muted') + (sharing ? ' · sharing' : '');
}

function appendChat(sender, text) {
    const box = document.getElementById('chatMsgs');
    const wrap = document.createElement('div');
    wrap.className = 'msg';
    const strong = document.createElement('strong');
    strong.textContent = sender + ': ';
    const span = document.createElement('span');
    span.textContent = text;
    wrap.appendChild(strong);
    wrap.appendChild(span);
    box.appendChild(wrap);
    box.scrollTop = box.scrollHeight;
}

function sendChat() {
    const input = document.getElementById('chatText');
    const text = input.value.trim();
    if (!text) return;
    appendChat(USER_NAME, text);
    postSignal('', 'chat', { text: text });
    input.value = '';
}

function toggleMic() {
    if (!localStream) return;
    const track = localStream.getAudioTracks()[0];
    if (!track) {
        toast('No microphone available.');
        return;
    }
    track.enabled = !track.enabled;
    micOn = track.enabled;
    const btn = document.getElementById('micBtn');
    btn.textContent = micOn ? 'Mic On' : 'Mic Off';
    btn.classList.toggle('off', !micOn);
    participants[peerId].mic = micOn;
    updateLocalTag();
    renderParticipants();
    broadcastState();
}

function forceMute() {
    if (!localStream) return;
    const track = localStream.getAudioTracks()[0];
    if (track) track.enabled = false;
    micOn = false;
    const btn = document.getElementById('micBtn');
    if (btn) {
        btn.textContent = 'Mic Off';
        btn.classList.add('off');
    }
    participants[peerId].mic = false;
    updateLocalTag();
    broadcastState();
}

function toggleCam() {
    if (!localStream) return;
    const track = localStream.getVideoTracks()[0];
    if (!track) {
        toast('No camera available.');
        return;
    }
    track.enabled = !track.enabled;
    camOn = track.enabled;
    const btn = document.getElementById('camBtn');
    btn.textContent = camOn ? 'Cam On' : 'Cam Off';
    btn.classList.toggle('off', !camOn);
    participants[peerId].cam = camOn;
    updateLocalTag();
    broadcastState();
}

function updateLocalTag() {
    const tag = document.getElementById('localTag');
    if (tag) tag.textContent = USER_NAME + (micOn ? '' : ' · muted') + (sharing ? ' · sharing' : '');
}

function broadcastState() {
    postSignal('', 'state', { mic: micOn, cam: camOn, sharing: sharing });
}

async function toggleShare() {
    if (sharing) {
        stopShare();
        return;
    }
    try {
        screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true, audio: false });
    } catch (e) {
        return;
    }
    const screenTrack = screenStream.getVideoTracks()[0];
    Object.values(peers).forEach(peer => {
        const sender = peer.pc.getSenders().find(s => s.track && s.track.kind === 'video');
        if (sender) sender.replaceTrack(screenTrack);
    });
    document.getElementById('localVideo').srcObject = screenStream;
    sharing = true;
    screenTrack.onended = stopShare;
    document.getElementById('shareBtn').textContent = 'Stop Share';
    document.getElementById('shareBtn').classList.add('brand');
    participants[peerId].sharing = true;
    updateLocalTag();
    renderParticipants();
    broadcastState();
}

function stopShare() {
    if (!sharing) return;
    if (screenStream) {
        screenStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
        screenStream = null;
    }
    const cam = (cameraTrack && cameraTrack.readyState === 'live') ? cameraTrack : null;
    Object.values(peers).forEach(peer => {
        const sender = peer.pc.getSenders().find(s => s.track && s.track.kind === 'video');
        if (sender) {
            try { sender.replaceTrack(cam); } catch (e) {}
        }
    });
    if (localStream) document.getElementById('localVideo').srcObject = localStream;
    sharing = false;
    document.getElementById('shareBtn').textContent = 'Share Screen';
    document.getElementById('shareBtn').classList.remove('brand');
    participants[peerId].sharing = false;
    updateLocalTag();
    renderParticipants();
    broadcastState();
}

function muteAll() {
    postSignal('', 'mute-all', {});
    forceMute();
    Object.keys(participants).forEach(id => { if (id !== peerId) participants[id].mic = false; });
    renderParticipants();
    toast('All participants muted.');
}

function toggleLock() {
    locked = !locked;
    postSignal('', 'lock', { locked: locked });
    updateLockUI();
    toast(locked ? 'Room locked. New participants will be blocked.' : 'Room unlocked.');
}

function updateLockUI() {
    const badge = document.getElementById('lockBadge');
    const btn = document.getElementById('lockBtn');
    if (badge) badge.style.display = locked ? 'inline-block' : 'none';
    if (btn) btn.textContent = locked ? 'Unlock Room' : 'Lock Room';
}

function unlockAudio() {
    document.querySelectorAll('video').forEach(v => {
        v.muted = v.id === 'localVideo';
        v.play().catch(() => {});
    });
    const hint = document.getElementById('audioHint');
    if (hint) hint.classList.remove('show');
}

function copyInvite() {
    const url = location.origin + location.pathname + '?room=' + encodeURIComponent(ROOM);
    const done = () => toast('Invite link copied: ' + url);
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url).then(done).catch(() => prompt('Copy this invite link:', url));
    } else {
        prompt('Copy this invite link:', url);
    }
}

function leaveRoom(force) {
    if (leaving) return;
    leaving = true;
    if (pollTimer) clearTimeout(pollTimer);
    postSignal('', 'leave', {}, true);
    Object.keys(peers).forEach(removePeer);
    if (screenStream) screenStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
    if (localStream) localStream.getTracks().forEach(t => { try { t.stop(); } catch (e) {} });
    window.location.href = BACK_URL;
}

document.getElementById('chatText').addEventListener('keydown', e => {
    if (e.key === 'Enter') sendChat();
});

window.addEventListener('pagehide', () => {
    if (leaving) return;
    try {
        const body = JSON.stringify({
            room_id: ROOM, sender_id: CLIENT_ID, target_id: '',
            type: 'leave', payload: {}, token: TOKEN
        });
        navigator.sendBeacon('signal.php', new Blob([body], { type: 'application/json' }));
    } catch (e) {}
});

start();
</script>
</body>
</html>
