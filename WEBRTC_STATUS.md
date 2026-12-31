# IONOXE LMS — Online Classes / WebRTC Status Audit

Date: 2026-12-09
Scope reviewed: `app/` (Android Kotlin/Compose), `lms_server/` (PHP web LMS),
`backend/api/` (API copy), `lms_server/meet/` + `lms_server/routes/` (WebRTC work).

Overall readiness (rough):
- Student LMS app (non-live features): ~75% done
- Web LMS (student / trainer / admin): ~70% done
- **WebRTC live classes: ~35% — prototype only, not wired into the product**
- Android in-app live classes: **0% (not started)**

---

## 1. What is DONE

### Android app (`app/`)
- Kotlin + Jetpack Compose, Material 3, splash, login, custom theme/branding.
- Screens: Splash, Login, Dashboard (Home/Courses/Tasks/Attendance/Profile),
  My Courses, Course Lessons, Assignments (list/detail/attempt), Attendance,
  Certificates, Profile, Student Notes.
- Retrofit API client, Gson models, session persistence (`UserPreferences`).
- WorkManager notification polling (`LmsNotificationWorker`, every 15 min).
- Live-class *display*: "Next Class" banner + weekly schedule cards with a
  **Join** button (`DashboardScreen.kt`).
- Join behaviour today = `Intent.ACTION_VIEW` → opens the `meeting_link`
  (Google Meet/Zoom) in an external browser. No in-app video.

### Web LMS (`lms_server/`)
- Student portal, trainer portal, admin portal, "verticle"/manager dashboard.
- Courses, lessons, assignments + submissions + grading, quizzes, attendance,
  certificates, profiles, jobs/internships, notes, email (PHPMailer), schedules.
- Admin can schedule a class (`verticle/admin/schedules.php`) and paste any
  external `meeting_link` (type=url). Trainer/student dashboards show it.
- Course page shows a LIVE / UPCOMING banner with countdown and join link.

### WebRTC — what actually exists
| File | What it does | Status |
|---|---|---|
| `lms_server/meet/signal.php` | PHP + MySQL signaling server. POSTs signals; GET polls `id > after_id`; auto-creates `webrtc_signals`, cleans >2h. Prepared statements. | **Working prototype** |
| `lms_server/meet/room.php` | Mesh WebRTC call: getUserMedia, one `RTCPeerConnection` per peer, offer/answer/ICE, chat, mic/cam toggle, screen share (replaceTrack), copy invite link. Google STUN only, 1.2s polling. | **Working prototype (LAN/basic)** |
| `lms_server/meet/host.html` | Firebase RTDB host UI: raised-hands list, allow/revoke mic, chat list. No camera, no WebRTC media. | Partial UI |
| `lms_server/meet/student.html` | Firebase RTDB student UI: chat/Q&A panels, raise-hand/mic/screen buttons. Line 142 says "WebRTC receive stream will be wired here later". | **Shell only** |
| `lms_server/meet/trainer.php` | Static trainer layout: broadcast video, Q&A, chat, participants table, record/share/end buttons. **No `<script>` at all.** | Mock UI |
| `lms_server/meet/firebase-config.js` | Firebase config (real project keys committed). | Config |
| `lms_server/verticle/dashboard.php` | "Start Ionoxe Meet" links to `room.php?role=host&room=ionoxe-live-1`. | Working link |

So: **one working PHP-polling mesh prototype (`room.php` + `signal.php`)** exists,
plus a **second, unfinished Firebase-based stack** (`host.html`/`student.html`/
`trainer.php`). They are not connected to each other or to the LMS scheduling.

---

## 2. What is PARTIAL / BROKEN (verified in code)

### WebRTC / live class
1. **Two competing stacks.** PHP+MySQL polling (`room.php`/`signal.php`) vs
   Firebase RTDB (`host.html`/`student.html`/`trainer.php`). Only the first has
   media; only the second has hands/mic-moderation UI. Neither is complete.
2. **STUN only, no TURN** (`room.php:67`). Calls will fail on symmetric NAT,
   corporate Wi-Fi, and many mobile networks. `iceServers` has no TURN.
3. **No authentication/authorization.** `signal.php` has `Access-Control-Allow-Origin: *`
   and never checks a session. Anyone who knows a room id can read/write signals.
   `room.php` accepts `?role=host` from the URL; `role` is only used for a badge —
   a student can open host, share screen, etc. No enrollment/batch check.
4. **`$conn` not guarded** in `signal.php`; `config.php` sets `$conn = null` on
   DB failure, then `signal.php:14` calls `$conn->query(...)` → fatal.
5. **Chat XSS** (`room.php:154`): user text inserted with `innerHTML`. Must use
   `textContent`/escaping.
6. **No leave/cleanup.** No `leave` signal; closed peers keep their video tiles;
   no participant list; names show raw `peer_xxx` ids.
7. **Screen share is one-way and doesn't restore.** On stop, camera is not
   re-attached and peers see a frozen/black track; no "sharing" indicator.
8. **No mute/camera state sync** between peers (you can't tell who is muted).
9. **No host controls**: no kick, force-mute, mute-all, lock room, waiting room,
   approval to speak, recording. `host.html` has hand/mic buttons but no media.
10. **Polling only** (1.2s) — latency, DB write load, no WebSocket/SSE.
11. **Hardcoded single room** `ionoxe-live-1` everywhere; every class shares it.
12. **No attendance integration** — joining a live class does not mark attendance
    or create a `meet_attendance` record.
13. **Recording/playback not implemented** (buttons exist in `trainer.php` only).

### LMS integration
14. **Live join always opens an external URL** (`dashboard.php:841`,
    `course_lessons.php:643`, `trainer/dashboard.php:194`, Android
    `DashboardScreen.kt:170`). The built-in Ionoxe Meet is only reachable from
    the *verticle/manager* dashboard. Trainers/admins/students are never routed
    to `meet/room.php`.
15. **Scheduling has no "built-in room" option.** Admin must paste a Zoom/Meet
    URL (`schedules.php`), so `training_schedules` has no `room_id`/provider column.
16. **"Next Class" API excludes a class that is live right now**
    (`api/dashboard.php:147` uses `start_time > NOW()`), so the Android banner
    can't show the currently-running class. `weekly_schedules` does compute
    `is_live` but assumes 1-hour duration and ignores `end_time` (line 243).
17. **Demo/mock data leaks into the app**: PHP demo fallback uses
    `https://meet.google.com/demo`; Android `createMockDashboardData` hardcodes
    `https://meet.google.com` (`DashboardScreen.kt:1727-1736`).

### Android app
18. **No in-app WebRTC at all.** No `CAMERA`, `RECORD_AUDIO`,
    `MODIFY_AUDIO_SETTINGS`, `BLUETOOTH_CONNECT` permissions in
    `AndroidManifest.xml`; no WebView; no `libwebrtc` dependency; no live screen.
19. No PiP, audio routing/earpiece, or call lifecycle handling.

### Repo / infra
20. **`lms_server/routes/server.js` is dead/broken**: it `require("./routes/studentAssignments")`
    but the file is in the *same* folder (`./studentAssignments`). No
    `package.json`/lockfile; no signaling route; port hardcoded. Express is
    likely not installed at all.
21. **Duplicates / drift**: `lms_server/student.html` is byte-identical to
    `lms_server/meet/student.html`; `routes/studentAssignments.php` and
    `lms_server/studentAssignments.php` both exist; `backend/api/*` is an older
    copy that diverges from `lms_server/api/*`.
22. **Secrets committed**: DB password, Gmail app password (`config.php`) and
    Firebase keys (`firebase-config.js`) are in the repo.
23. **No DB schema/migrations**, no README/setup docs, no `.env`. `webrtc_signals`
    is created lazily at request time.

---

## 3. What to UPDATE / BUILD — prioritized

### P0 — Make live classes work end-to-end (web)
1. **Pick one stack.** Recommended: keep `room.php` + `signal.php`
   (no Firebase dependency, already functional), delete/ignore Firebase pages or
   finish them later. Add a small WebSocket server later for scale.
2. **Add TURN** (`coturn`) to `iceServers` (env-configured) alongside STUN.
3. **Add `room_id` (and `provider`) to `training_schedules`**; when scheduling,
   offer "Ionoxe Meet (built-in)" that stores a unique room id per schedule.
4. **Route joins to the built-in room**: trainer "Start/Join" →
   `room.php?role=host&room=<room_id>`; student course/dashboard join →
   `room.php?role=student&room=<room_id>`; keep external URL as fallback.
5. **Protect it**: require student/trainer/admin session in `room.php` and
   `signal.php`; verify the user is enrolled in the schedule's batch/course;
   restrict `role` server-side; replace open CORS with an allowlist; guard `$conn`.
6. **Fix `room.php` correctness**: `textContent` for chat, `leave` signal +
   `pc.close()` + remove tile on disconnect, restore camera after screen share,
   broadcast mute/cam state, show real names, participant count.
7. **Host moderation**: mute/kick/lock room, mute-all, raise-hand approval,
   optional recording (`MediaRecorder` → upload + playback list).
8. **Auto attendance**: insert a `meet_attendance` row on join and update
   `left_at` on leave; surface in existing attendance screens.
9. Fix `api/dashboard.php` next-class query to include live-now sessions and
   return `room_id`; remove `meet.google.com/demo` and Android mock links.

### P1 — Android in-app live classes
10. Add `CAMERA`, `RECORD_AUDIO`, `MODIFY_AUDIO_SETTINGS`,
    `BLUETOOTH_CONNECT` (+ runtime permission prompts) to the manifest.
11. Integrate WebRTC in the app. Two options:
    - **Fastest:** open `room.php` in a `WebView` with `onPermissionRequest`
      granting camera/mic (works now, lowest effort).
    - **Best UX:** native WebRTC (`io.getstream:stream-webrtc-android` or
      `org.webrtc:google-webrtc`) + Retrofit calls to `signal.php`; add a
      `LiveClassScreen`, PiP, audio focus.
12. Add a **Live / Classes tab** (or a dedicated screen) and wire the existing
    Join buttons to it; deep-link from notifications.
13. Pass the authenticated student name/role to the room; don't trust query params.

### P2 — Hardening / scale / cleanup
14. Replace 1.2s polling with WebSocket signaling (Ratchet/Swoole or Node `ws`),
    or at least switch to SSE + backoff.
15. Add rate limiting, CSRF on schedules, payload size limits, input validation,
    session regeneration, HTTPS-only.
16. Add waiting room/lobby, Q&A private answers, polls, reactions, device picker,
    network-quality indicator, reconnection.
17. Clean repo: remove the duplicate `lms_server/student.html`, consolidate
    `backend/api` vs `lms_server/api`, fix or delete `routes/server.js` + add
    `package.json`, add SQL migrations and a README, move secrets to env.
18. Add tests: signal endpoint, auth/authorization, room join/leave, TURN fallback.

---

## 4. Concrete bug checklist (file:line)

Legend: `[x]` fixed in the P0 web pass (see §6), `[ ]` still open.

- [ ] `lms_server/routes/server.js:4` — wrong require path; no `package.json`; dead server.
- [x] `lms_server/meet/signal.php` — open CORS removed; `$conn` guarded; session auth + per-room token added.
- [x] `lms_server/meet/room.php` — TURN/STUN read from config (`MEET_*`).
- [x] `lms_server/meet/room.php` — chat rendered with `textContent` (XSS fixed).
- [x] `lms_server/meet/room.php` — `leave` signal, peer/tile cleanup, roster with real names.
- [x] `lms_server/meet/room.php` — screen share restores the camera track.
- [x] `lms_server/meet/room.php` — `role` no longer trusted from the URL; server-side identity only.
- [ ] `lms_server/meet/host.html:121` — TODO; no camera/broadcast (Firebase stack, still unfinished).
- [ ] `lms_server/meet/student.html:142` — WebRTC receive not wired (Firebase stack, still unfinished).
- [ ] `lms_server/meet/trainer.php:137` — no JavaScript at all (Firebase stack, still unfinished).
- [x] `lms_server/api/dashboard.php` — next class now includes live-now sessions and returns `room_url`.
- [x] `lms_server/api/dashboard.php` — `is_live` uses `end_time` (1h fallback only).
- [ ] `app/.../DashboardScreen.kt:170` — Join only fires an external Intent.
- [ ] `app/.../DashboardScreen.kt:1727` — mock `meet.google.com` links.
- [ ] `app/src/main/AndroidManifest.xml` — missing camera/mic permissions.
- [ ] `lms_server/config.php` / `meet/firebase-config.js` — committed secrets.
- [ ] `lms_server/student.html` — duplicate of `meet/student.html`.

---

## 5. Bottom line

- The **platform** (courses, lessons, assignments, attendance, certificates,
  dashboards, scheduling) is largely built and usable.
- The **“online classes with WebRTC” feature is a prototype**, not a product:
  one PHP-signaled mesh call page exists, but it has no TURN, no auth, no host
  controls, no attendance/recording, no LMS routing, and **nothing in the
  Android app**. A second Firebase stack is half-finished and disconnected.
- To call this feature “done” you need P0 (web end-to-end + security) and P1
  (Android join), then P2 for scale/hardening.

---

## 6. P0 implementation update — web WebRTC (2026-12-09)

Status: **P0 web path is implemented.** The PHP polling stack is now the single
live-class path and is wired into scheduling and every role's dashboard.

### New / changed files
| File | Change |
|---|---|
| `lms_server/includes/meet.php` | **New.** Shared helpers: identity from the session, per-room session token, room/join URL resolution, ICE (STUN+TURN) config, lazy schema (`webrtc_signals`, `meet_room_state`), attendance marking. |
| `lms_server/config.php` | Added `MEET_STUN_URL`, `MEET_TURN_URL`, `MEET_TURN_USERNAME`, `MEET_TURN_CREDENTIAL` (env-overridable). |
| `lms_server/meet/signal.php` | Rewritten: session required, per-room token required, DB guarded, signal types allow-listed, payloads sanitised server-side, targeted routing, chat/state/leave/mute/kick/lock/mute-all, attendance on join, lock enforcement. Removed open CORS. |
| `lms_server/meet/room.php` | Rewritten: login + enrollment/trainer authorization, real names, roster with presence/mute/share flags, chat via `textContent`, leave + tile cleanup, camera restore after screen share, mic/cam/share state sync, host mute/kick/lock/mute-all, copy invite, audio autoplay hint, mobile layout. |
| `lms_server/verticle/admin/schedules.php` | "Class Platform" choice: **Ionoxe Meet (built-in)** vs **External link**. Built-in stores an empty `meeting_link` and derives a unique room from the schedule id. Cards + email use the resolved join URL. |
| `lms_server/dashboard.php` | Next-class banner + weekly cards use built-in rooms; next class now includes live-now; live window respects `end_time`. |
| `lms_server/course_lessons.php` | Live/upcoming banner join button routes to the built-in room. |
| `lms_server/trainer/dashboard.php` | "Today" join button starts the built-in room; upcoming table shows Ionoxe Meet vs external. |
| `lms_server/api/dashboard.php` | Next class includes live-now and returns `room_url`; weekly `is_live` respects `end_time`; demo rows carry a built-in room URL. |
| `lms_server/migrations/2026-12-09_meet.sql` | **New.** Optional schema for `webrtc_signals` / `meet_room_state` (also created lazily). |

### How rooms are addressed
- Built-in class ↔ `meeting_link = ''` (or `ionoxe:...`). The room id is
  `ionoxe-schedule-<training_schedules.id>`, so each schedule gets its own room
  with no schema change.
- External classes keep their Zoom/Google Meet URL and open as before.
- Direct rooms (e.g. `ionoxe-live-1` from the verticle dashboard) still work.

### Security model
- `room.php` and `signal.php` both require a logged-in student/trainer/staff
  session; the URL `role` parameter is ignored.
- Host status comes from the session role; only hosts can mute/kick/lock.
- Students must be enrolled in the schedule's course; trainers must own the
  schedule; directors/managers host any room.
- Each room page issues a per-session token that `signal.php` requires for every
  read/write, so a room id alone is not enough.
- SQL uses prepared statements; chat is length-limited and rendered as text.

### Still required to go live (ops, not code)
1. **TURN server** — set `MEET_TURN_URL` / `MEET_TURN_USERNAME` /
   `MEET_TURN_CREDENTIAL` (coturn or a managed provider). STUN alone will fail on
   some mobile/corporate networks.
2. Run `lms_server/migrations/2026-12-09_meet.sql` (or let the app create the
   tables on first join).
3. Keep the site on HTTPS (required for `getUserMedia` / `getDisplayMedia`).

### Not part of this pass (still open)
- Firebase `host.html` / `student.html` / `trainer.php` (left untouched; prefer
  deleting them once the PHP path is confirmed).
- Android in-app WebRTC + permissions (P1).
- WebSocket scaling, recording, waiting room, raise-hand approval (P2).
