<!DOCTYPE html>
<html>
<head>
  <title>LMS Webinar - Trainer/Admin</title>
  <link rel="stylesheet" href="styles.css">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <style>
    body {
      display: flex;
      flex-direction: column;
      height: 100vh;
      overflow: hidden;
    }

    /* LIVE VIEW */
    #liveView {
      flex: 1;
      background: black;
      display: flex;
      align-items: center;
      justify-content: center;
      position: relative;
    }

    video {
      width: 100%;
      height: 100%;
      object-fit: contain;
    }

    /* PANELS AREA (Q&A + Chat) */
    #panelsArea {
      display: flex;
      flex-direction: row;
      height: 260px;
      border-top: 1px solid rgba(255,255,255,0.1);
    }

    #qaPanel, #chatPanel {
      flex: 1;
      padding: 10px;
      overflow-y: auto;
    }

    .panel-title {
      font-weight: bold;
      margin-bottom: 6px;
      font-size: 15px;
      color: var(--brand-primary);
    }

    /* PARTICIPANTS TABLE */
    #participantsTable {
      width: 100%;
      border-collapse: collapse;
      margin-top: 4px;
      font-size: 14px;
    }

    #participantsTable th, #participantsTable td {
      padding: 6px 8px;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }

    /* BOTTOM BAR */
    #bottomBar {
      display: flex;
      padding: 8px 10px;
      gap: 10px;
      border-top: 1px solid rgba(255,255,255,0.1);
      background: rgba(0,0,0,0.15);
      align-items: center;
    }

    .action-btn {
      background: var(--brand-primary);
      color: white;
      border: none;
      padding: 6px 12px;
      border-radius: var(--radius);
      cursor: pointer;
      font-size: 14px;
    }

  </style>
</head>
<body>

  <!-- LIVE BROADCAST VIEW -->
  <div id="liveView">
    <video id="broadcastVideo" autoplay playsinline muted></video>
  </div>

  <!-- PANELS -->
  <div id="panelsArea">

    <!-- Q&A Panel -->
    <div id="qaPanel">
      <div class="panel-title">Q&A</div>
      <div id="qaList"></div>
    </div>

    <!-- Chat Panel -->
    <div id="chatPanel">
      <div class="panel-title">Chat</div>
      <div id="chatList"></div>
    </div>

  </div>

  <!-- PARTICIPANTS TABLE -->
  <table id="participantsTable">
    <thead>
      <tr>
        <th>Name</th>
        <th>Mic</th>
        <th>Screen</th>
        <th>Hand</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody id="participantsBody">
      <!-- Dynamic -->
    </tbody>
  </table>

  <!-- BOTTOM CONTROLS -->
  <div id="bottomBar">
    <button id="recordBtn" class="action-btn">Record</button>
    <button id="stopRecordBtn" class="action-btn">Stop</button>
    <button id="shareBtn" class="action-btn">Share Screen</button>
    <button id="stopShareBtn" class="action-btn">Stop Share</button>
    <button id="endBtn" class="action-btn" style="background:#d9534f;">End Webinar</button>
  </div>

</body>
</html>
