<?php
require_once "db.php";
require_once "functions.php";

$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in && $_SESSION['role'] !== 'resident') {
    die("Access denied.");
}

// Live status poller for active guest emergency tracker
if (isset($_GET['guest_tracker_poll']) && $_GET['guest_tracker_poll'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $guest_inc_id = isset($_SESSION['guest_emergency_id']) ? (int)$_SESSION['guest_emergency_id'] : 0;
    if ($guest_inc_id <= 0) {
        echo json_encode(['active' => false]);
        exit;
    }

    $p_stmt = $conn->prepare("SELECT status, staff_remarks FROM incidents WHERE incident_id = ? LIMIT 1");
    if ($p_stmt) {
        $p_stmt->bind_param("i", $guest_inc_id);
        $p_stmt->execute();
        $p_row = $p_stmt->get_result()->fetch_assoc();
        $p_stmt->close();

        if ($p_row) {
            $raw_st = strtolower(trim((string)($p_row['status'] ?? 'pending')));
            $step = 1;
            $label = 'Received';
            if (in_array($raw_st, ['resolved', 'completed', 'arrived'], true)) {
                $step = 3;
                $label = 'Arrived';
            } elseif (in_array($raw_st, ['in_progress', 'in progress', 'responding', 'dispatched', 'on_the_way', 'on the way'], true)) {
                $step = 2;
                $label = 'In Progress';
            }
            echo json_encode([
                'active' => true,
                'step' => $step,
                'status_label' => $label,
                'raw_status' => $raw_st,
                'staff_remarks' => (string)($p_row['staff_remarks'] ?? '')
            ]);
            exit;
        }
    }
    echo json_encode(['active' => false]);
    exit;
}

// Clear guest emergency tracker when leaving or navigating away
if (isset($_GET['clear_guest_tracker']) && $_GET['clear_guest_tracker'] === '1') {
    unset($_SESSION['guest_emergency_id']);
    if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['cleared' => true]);
        exit;
    }
    header("Location: index.php");
    exit;
}

$user_id = $is_logged_in ? (int)$_SESSION['user_id'] : null;
$error_msg = "";
$submit_success = false;
$show_guest_tracker = false;
$guest_incident_id = 0;
$guest_ref_code = "";
$guest_status_step = 1;
$guest_status_label = "Received";
$guest_staff_remarks = "";
$allowed_priorities = ["Urgent", "Critical"];

function is_valid_emergency_mobile(string $val): bool {
    $trimmed = trim($val);
    if ($trimmed === '') {
        return false;
    }
    if (!preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
        return false;
    }
    $digits = preg_replace('/\D+/', '', $trimmed);
    $isElevenPh = (strlen($digits) === 11 && strpos($digits, '09') === 0);
    $isTwelvePh = (strlen($digits) === 12 && strpos($digits, '639') === 0);
    $isTenPh = (strlen($digits) === 10 && strpos($digits, '9') === 0);
    return ($isElevenPh || $isTwelvePh || $isTenPh);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $specific_option = trim($_POST['specific_option'] ?? '');
    $specific_other = trim($_POST['other_specify'] ?? ($_POST['specific_other'] ?? ''));
    $location = trim($_POST['location'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
    $longitude = trim($_POST['longitude'] ?? '');
    if ($latitude !== '' && $longitude !== '' && strpos($location, 'Pin:') === false) {
        $location .= " (Pin: " . $latitude . ", " . $longitude . ")";
    }

    $inside_malagasang = $_POST['inside_malagasang'] ?? 'Yes';
    $mobile = trim($_POST['mobile'] ?? '');
    $priority = trim($_POST['priority'] ?? 'Urgent');

    if (!in_array($priority, $allowed_priorities, true)) {
        $priority = 'Urgent';
    }

    $specified_detail = '';
    if ($category === 'Other') {
        $specified_detail = $specific_other !== '' ? $specific_other : $specific_option;
    } else {
        if ($specific_option === 'Other (Specify)' || $specific_option === 'Other') {
            $specified_detail = $specific_other !== '' ? $specific_other : $specific_option;
        } else {
            $specified_detail = $specific_option;
        }
    }

    $description = "";
    if ($specified_detail !== '') {
        $description .= "Specific Type: " . $specified_detail . " | ";
    }
    $description .= "Mobile: " . ($mobile !== '' ? $mobile : 'Not provided');

    if (empty($category) || empty($location)) {
        $error_msg = "Please fill in all required fields (Category and Location).";
    } elseif (!is_valid_emergency_mobile($mobile)) {
        $error_msg = "Please enter a valid 11-digit mobile number (e.g. 09289687169).";
    } else {
        $stmt = $conn->prepare("INSERT INTO incidents (user_id, category, description, priority, location, inside_malagasang, is_emergency, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, 'pending', NOW())");
        if ($stmt) {
            $stmt->bind_param("isssss", $user_id, $category, $description, $priority, $location, $inside_malagasang);
            if ($stmt->execute()) {
                $new_inc_id = (int)$conn->insert_id;
                $stmt->close();

                if (!$is_logged_in) {
                    $_SESSION['guest_emergency_id'] = $new_inc_id;
                    $guest_incident_id = $new_inc_id;
                    $guest_ref_code = "REF-" . str_pad((string)$new_inc_id, 4, '0', STR_PAD_LEFT);
                    $show_guest_tracker = true;
                } else {
                    $submit_success = true;
                }
            } else {
                $error_msg = "Error sending emergency report: " . $conn->error;
                $stmt->close();
            }
        } else {
            $error_msg = "Database error: " . $conn->error;
        }
    }
}

// If guest refreshes while session tracker is active, load current row
if (!$is_logged_in && !$show_guest_tracker && !empty($_SESSION['guest_emergency_id'])) {
    $sess_id = (int)$_SESSION['guest_emergency_id'];
    $g_stmt = $conn->prepare("SELECT incident_id, status, staff_remarks FROM incidents WHERE incident_id = ? LIMIT 1");
    if ($g_stmt) {
        $g_stmt->bind_param("i", $sess_id);
        $g_stmt->execute();
        $g_row = $g_stmt->get_result()->fetch_assoc();
        $g_stmt->close();
        if ($g_row) {
            $guest_incident_id = (int)$g_row['incident_id'];
            $guest_ref_code = "REF-" . str_pad((string)$guest_incident_id, 4, '0', STR_PAD_LEFT);
            $guest_staff_remarks = (string)($g_row['staff_remarks'] ?? '');
            $raw_st = strtolower(trim((string)($g_row['status'] ?? 'pending')));
            if (in_array($raw_st, ['resolved', 'completed', 'arrived'], true)) {
                $guest_status_step = 3;
                $guest_status_label = 'Arrived';
            } elseif (in_array($raw_st, ['in_progress', 'in progress', 'responding', 'dispatched', 'on_the_way', 'on the way'], true)) {
                $guest_status_step = 2;
                $guest_status_label = 'In Progress';
            }
            $show_guest_tracker = true;
        } else {
            unset($_SESSION['guest_emergency_id']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Minor Emergency Report - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
  <style>
    .guest-tracker-wrap {
      max-width: 640px;
      margin: 24px auto;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-top: 6px solid #c53030;
      border-radius: 10px;
      padding: 28px 24px;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
      text-align: center;
    }
    .guest-tracker-badge {
      display: inline-block;
      background: #fff5f5;
      color: #c53030;
      border: 1px solid #feb2b2;
      font-size: 12px;
      font-weight: 700;
      padding: 4px 12px;
      border-radius: 999px;
      margin-bottom: 12px;
    }
    .guest-tracker-title {
      color: #16325c;
      font-size: 22px;
      margin-bottom: 8px;
    }
    .guest-tracker-reassurance {
      color: #2d3748;
      font-size: 14px;
      line-height: 1.55;
      margin-bottom: 24px;
    }
    .guest-steps-track {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 8px;
      margin: 20px 0 24px;
      position: relative;
    }
    .guest-step-node {
      flex: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 8px;
      position: relative;
      z-index: 2;
    }
    .guest-step-circle {
      width: 34px;
      height: 34px;
      border-radius: 50%;
      background: #e2e8f0;
      color: #4a5568;
      font-weight: 700;
      font-size: 13px;
      display: flex;
      align-items: center;
      justify-content: center;
      border: 2px solid #cbd5e0;
      transition: all 0.25s ease;
    }
    .guest-step-node.is-done .guest-step-circle,
    .guest-step-node.is-current .guest-step-circle {
      background: #16325c;
      color: #ffffff;
      border-color: #16325c;
    }
    .guest-step-node.is-current .guest-step-circle {
      box-shadow: 0 0 0 4px rgba(22, 50, 92, 0.16);
    }
    .guest-step-label {
      font-size: 12.5px;
      font-weight: 700;
      color: #718096;
    }
    .guest-step-node.is-done .guest-step-label,
    .guest-step-node.is-current .guest-step-label {
      color: #16325c;
    }
    .guest-step-line {
      flex: 1;
      height: 3px;
      background: #cbd5e0;
      margin-bottom: 22px;
      transition: background 0.25s ease;
    }
    .guest-step-line.is-active {
      background: #16325c;
    }
    .guest-tracker-remarks {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 12px 14px;
      font-size: 13px;
      color: #2d3748;
      margin-bottom: 18px;
      text-align: left;
    }
    .guest-tracker-notice {
      background: #fffaf0;
      border: 1px solid #fbd38d;
      color: #742a2a;
      border-radius: 8px;
      padding: 11px 14px;
      font-size: 12px;
      line-height: 1.5;
      margin-bottom: 20px;
    }
    .guest-tracker-actions {
      display: flex;
      justify-content: center;
      gap: 12px;
      flex-wrap: wrap;
    }
    .guest-tracker-exit-btn {
      background: #16325c;
      color: #ffffff;
      border: none;
      padding: 10px 20px;
      border-radius: 6px;
      font-size: 13px;
      font-weight: 700;
      text-decoration: none;
      display: inline-block;
    }
    .guest-tracker-exit-btn:hover {
      background: #1f447a;
    }
  </style>
</head>
<body>

  <?php if ($is_logged_in): ?>
  <div class="success-modal-overlay <?php echo $submit_success ? 'is-open' : ''; ?>">
    <div class="success-modal-box">
      <h2>Minor Emergency Sent!</h2>
      <p>Your minor emergency report has been sent successfully. Barangay responders have been notified.</p>
      <a href="my_reports.php" class="success-modal-btn">View My Reports</a>
    </div>
  </div>
  <?php endif; ?>

  <div class="top-nav top-nav-emergency">
    <div class="top-left">
      <?php if ($is_logged_in): ?>
        <button class="hamburger-btn" onclick="toggleSidebar()">☰</button>
        <span class="system-title">Malagasang 1-D Resident</span>
      <?php else: ?>
        <span class="system-title">Malagasang 1-D Minor Emergency Report</span>
      <?php endif; ?>
    </div>
    <div class="top-right">
      <?php if (!$is_logged_in): ?>
        <a href="emergency_form.php?clear_guest_tracker=1" class="back-home">&larr; Back to Home</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="app-container">

    <?php if ($is_logged_in): ?>
    <aside class="sidebar" id="sidebar">
      <div class="sidebar-brand">
        <h2>Malagasang 1-D</h2>
        <span>Resident</span>
      </div>
      <ul class="sidebar-menu">
        <li><a href="resident_dashboard.php">Dashboard</a></li>
        <li><a href="report_form.php">Report Incident</a></li>
        <li><a href="schedule_visit.php">Schedule Visit</a></li>
        <li><a href="my_reports.php" class="active">My Reports</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>
    <?php endif; ?>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <?php if (!$is_logged_in && $show_guest_tracker): ?>
        <div class="guest-tracker-wrap" id="guestEmergencyTracker">
          <div class="guest-tracker-badge">Guest Emergency Tracker &bull; <?php echo htmlspecialchars($guest_ref_code); ?></div>
          <h1 class="guest-tracker-title">Report Submitted Successfully</h1>
          <p class="guest-tracker-reassurance">
            Don't worry—your minor emergency report has been received and <strong>Barangay Malagasang 1-D responders have been notified</strong> and are on it.
          </p>

          <div class="guest-steps-track" aria-label="Response progress">
            <div class="guest-step-node <?php echo $guest_status_step >= 1 ? ($guest_status_step === 1 ? 'is-current' : 'is-done') : ''; ?>" data-step="1">
              <div class="guest-step-circle">1</div>
              <div class="guest-step-label">Received</div>
            </div>
            <div class="guest-step-line <?php echo $guest_status_step >= 2 ? 'is-active' : ''; ?>" data-line="1"></div>
            <div class="guest-step-node <?php echo $guest_status_step >= 2 ? ($guest_status_step === 2 ? 'is-current' : 'is-done') : ''; ?>" data-step="2">
              <div class="guest-step-circle">2</div>
              <div class="guest-step-label">In Progress</div>
            </div>
            <div class="guest-step-line <?php echo $guest_status_step >= 3 ? 'is-active' : ''; ?>" data-line="2"></div>
            <div class="guest-step-node <?php echo $guest_status_step >= 3 ? 'is-current' : ''; ?>" data-step="3">
              <div class="guest-step-circle">3</div>
              <div class="guest-step-label">Arrived</div>
            </div>
          </div>

          <div id="guestTrackerRemarksBox" class="guest-tracker-remarks <?php echo trim($guest_staff_remarks) !== '' ? '' : 'is-hidden'; ?>">
            <strong>Responder / Staff Update:</strong> <span id="guestTrackerRemarksText"><?php echo htmlspecialchars($guest_staff_remarks); ?></span>
          </div>

          <div class="guest-tracker-notice">
            Keep this screen open to watch live status updates while responders act on your report. Once you exit this page or hit back, this guest progress view cannot be reopened without an account.
          </div>

          <div class="guest-tracker-actions">
            <a href="emergency_form.php?clear_guest_tracker=1" class="guest-tracker-exit-btn">Done / Back to Home</a>
          </div>
        </div>
      <?php else: ?>
      <div class="emergency-page-wrapper">
        <div class="emergency-box-card emergency-box-spaced">
          <h1 class="emergency-title">Minor emergency report</h1>
          <p class="emergency-subtitle">For minor emergencies within barangay response capacity. Contact emergency hotlines directly for major incidents.</p>

          <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error_msg); ?></div>
          <?php endif; ?>

          <form action="" method="POST" id="emergencyReportForm">

            <label class="field-label emergency-field-label">What is happening?</label>
            <div class="emergency-pill-grid">
              <?php
                $types = ['Fire', 'Medical', 'Accident', 'Crime', 'Flood', 'Other'];
                foreach ($types as $t) {
                    echo '<label class="emergency-pill-label"><input type="radio" name="category" value="' . htmlspecialchars($t) . '" onchange="handleEmergencyCategoryChange(this.value)" required> ' . htmlspecialchars($t) . '</label>';
                }
              ?>
            </div>

            <div id="emergencySpecifyBox" class="emergency-specify-box">
              <div id="emergencySpecifyTitle" class="emergency-specify-title">Please specify:</div>
              <div id="emergencySubOptions" class="emergency-sub-options"></div>
              <div id="emergencyOtherInputWrap" class="is-hidden">
                <input type="text" name="other_specify" id="other_specify_input" placeholder="Please specify what is happening...">
              </div>
              <div id="emergencyWarningNote" class="emergency-warning-note"></div>
            </div>

            <div class="geo-toolbar">
              <button type="button" id="emergencyGeoBtn" class="btn-geo-emergency" onclick="useEmergencyCurrentLocation()">Use Current Location</button>
              <span id="emergencyCoordsDisplay" class="geo-coords-text">Pin: 14.38350, 120.92780</span>
            </div>

            <div id="emergencyMap" class="geo-map-box"></div>
            <div class="geo-hint">Tap "Use Current Location" or drag the pin on the map to mark your exact spot.</div>

            <input type="hidden" name="latitude" id="emergencyLatitude" value="14.38350">
            <input type="hidden" name="longitude" id="emergencyLongitude" value="120.92780">

            <div class="form-row emergency-form-row">
              <div>
                <label class="field-label">Where? (purok, street, landmark)</label>
                <input type="text" name="location" id="emergencyLocationInput" placeholder="e.g. near the basketball court" required>
              </div>
              <div>
                <label class="field-label">Inside Malagasang 1D?</label>
                <div class="radio-group-inline emergency-radio-pad">
                  <label><input type="radio" name="inside_malagasang" value="Yes" checked> Yes</label>
                  <label><input type="radio" name="inside_malagasang" value="No"> No</label>
                </div>
              </div>
            </div>

            <div class="form-row emergency-form-row-spaced">
              <div>
                <label class="field-label">Your mobile number</label>
                <input type="tel" name="mobile" id="emergencyMobileInput" placeholder="e.g. 09289687169" required>
                <div id="errEmergencyMobile" class="field-error-msg">You should input a valid 11-digit mobile number (e.g. 09289687169).</div>
              </div>
              <div>
                <label class="field-label">Severity level</label>
                <div class="severity-group">
                  <label class="severity-chip">
                    <input type="radio" name="priority" value="Urgent" checked>
                    <span>Urgent</span>
                  </label>
                  <label class="severity-chip">
                    <input type="radio" name="priority" value="Critical">
                    <span>Critical</span>
                  </label>
                </div>
              </div>
            </div>

            <div class="emergency-confirm-row">
              <input type="checkbox" name="confirm_emergency" value="1" required class="emergency-confirm-checkbox">
              <span>This is a real minor emergency. I understand false reports can be blocked.</span>
            </div>

            <button type="submit" class="btn-emergency-send">SEND MINOR EMERGENCY REPORT</button>

          </form>
        </div>
      </div>
      <?php endif; ?>
    </main>
  </div>

  <?php if (!$is_logged_in && $show_guest_tracker): ?>
  <script>
    function applyGuestTrackerStep(step, remarks) {
      const nodes = document.querySelectorAll('.guest-step-node');
      const lines = document.querySelectorAll('.guest-step-line');
      nodes.forEach(node => {
        const nStep = Number(node.getAttribute('data-step') || 1);
        node.classList.remove('is-current', 'is-done');
        if (nStep < step) {
          node.classList.add('is-done');
        } else if (nStep === step) {
          node.classList.add('is-current');
        }
      });
      lines.forEach(line => {
        const lNum = Number(line.getAttribute('data-line') || 1);
        if (step > lNum) {
          line.classList.add('is-active');
        } else {
          line.classList.remove('is-active');
        }
      });

      const remarksBox = document.getElementById('guestTrackerRemarksBox');
      const remarksText = document.getElementById('guestTrackerRemarksText');
      if (remarksBox && remarksText) {
        if (remarks && String(remarks).trim() !== '') {
          remarksText.textContent = String(remarks).trim();
          remarksBox.classList.remove('is-hidden');
        } else {
          remarksBox.classList.add('is-hidden');
        }
      }
    }

    function clearGuestTrackerSessionOnLeave() {
      if (navigator.sendBeacon) {
        navigator.sendBeacon('emergency_form.php?clear_guest_tracker=1&ajax=1');
      } else {
        fetch('emergency_form.php?clear_guest_tracker=1&ajax=1', { keepalive: true }).catch(() => {});
      }
    }

    document.addEventListener('DOMContentLoaded', function () {
      window.addEventListener('pagehide', clearGuestTrackerSessionOnLeave);

      setInterval(function () {
        fetch('emergency_form.php?guest_tracker_poll=1', { cache: 'no-store' })
          .then(res => res.json())
          .then(data => {
            if (data && data.active) {
              applyGuestTrackerStep(Number(data.step || 1), data.staff_remarks || '');
            }
          })
          .catch(() => {});
      }, 4000);
    });
  </script>
  <?php else: ?>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
  <script>
    const emergencyCategoryConfig = {
      "Fire": {
        prompt: "Specify minor fire situation:",
        options: ["Small trash or grass fire", "Minor electrical spark (contained)", "Small kitchen flare-up (contained)", "Other (Specify)"],
        warning: "Warning: If the fire is spreading, involves houses/structures, or is bigger than what can be contained quickly, please contact firefighters / BFP immediately."
      },
      "Medical": {
        prompt: "Specify minor medical need:",
        options: ["Minor cut or wound", "Dizziness or fainting", "Mild fever or body pain", "Other (Specify)"],
        warning: "Warning: If the condition is severe, life-threatening, or involves chest pain, trouble breathing, or heavy bleeding, please contact a hospital or emergency medical service immediately."
      },
      "Accident": {
        prompt: "Specify minor accident:",
        options: ["Minor slip or fall", "Minor vehicle bump (no major injury)", "Minor bicycle/pedestrian mishap", "Other (Specify)"],
        warning: "Warning: If there are serious injuries, trapped persons, or a major road collision, please contact emergency medical services and traffic/police responders immediately."
      },
      "Crime": {
        prompt: "Specify minor crime or security issue:",
        options: ["Attempted break-in", "Suspicious person or activity", "Minor property damage", "Other (Specify)"],
        warning: "Warning: If a violent crime or armed threat is actively happening, stay safe and contact the police immediately."
      },
      "Flood": {
        prompt: "Specify minor flood situation:",
        options: ["Small street flood", "Clogged canal or drain", "Water pooling near walkway", "Other (Specify)"],
        warning: "Warning: If floodwater is rising fast, entering homes, or endangering lives, move to higher ground and contact disaster/emergency responders immediately."
      },
      "Other": {
        prompt: "Please specify what is happening:",
        options: [],
        warning: "Warning: This form is for minor emergencies within barangay capability. If the situation is major or life-threatening, contact firefighters, hospital, or police immediately."
      }
    };

    let emergencyMap;
    let emergencyMarker;
    const emergDefaultLat = 14.38350;
    const emergDefaultLng = 120.92780;

    function toggleSidebar() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar) sidebar.classList.toggle('open');
    }
    function closeSidebarIfOpen() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar && sidebar.classList.contains('open')) sidebar.classList.remove('open');
    }

    function validateEmergencyMobile() {
      const inputEl = document.getElementById('emergencyMobileInput');
      const errEl = document.getElementById('errEmergencyMobile');
      if (!inputEl || !errEl) return true;

      const trimmed = inputEl.value.trim();
      if (trimmed === '') {
        errEl.textContent = 'You should input a valid 11-digit mobile number (e.g. 09289687169).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      if (/[A-Za-z]/.test(trimmed)) {
        errEl.textContent = 'You should input a valid mobile number (letters are not allowed).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      if (!/^[0-9+\-\s()]+$/.test(trimmed)) {
        errEl.textContent = 'You should input a valid 11-digit mobile number.';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      const digits = trimmed.replace(/\D+/g, '');
      const isElevenPh = (digits.length === 11 && digits.startsWith('09'));
      const isTwelvePh = (digits.length === 12 && digits.startsWith('639'));
      const isTenPh = (digits.length === 10 && digits.startsWith('9'));

      if (!isElevenPh && !isTwelvePh && !isTenPh) {
        errEl.textContent = 'You should input a valid 11-digit mobile number (e.g. 09289687169; numbers below 10 digits are invalid).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      inputEl.classList.remove('input-invalid');
      return true;
    }

    function updateEmergencyPinnedLocation(lat, lng, shouldReverseGeocode) {
      const fixedLat = Number(lat).toFixed(5);
      const fixedLng = Number(lng).toFixed(5);

      document.getElementById('emergencyLatitude').value = fixedLat;
      document.getElementById('emergencyLongitude').value = fixedLng;
      document.getElementById('emergencyCoordsDisplay').textContent = 'Pin: ' + fixedLat + ', ' + fixedLng;

      if (shouldReverseGeocode) {
        const locInput = document.getElementById('emergencyLocationInput');
        fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' + fixedLat + '&lon=' + fixedLng)
          .then(res => res.json())
          .then(data => {
            if (data && data.display_name) {
              const parts = data.display_name.split(',').slice(0, 3).map(s => s.trim());
              locInput.value = parts.join(', ');
            } else if (!locInput.value.trim()) {
              locInput.value = 'Pinned location (' + fixedLat + ', ' + fixedLng + ')';
            }
          })
          .catch(() => {
            if (!locInput.value.trim()) {
              locInput.value = 'Pinned location (' + fixedLat + ', ' + fixedLng + ')';
            }
          });
      }
    }

    function initEmergencyMap() {
      const mapEl = document.getElementById('emergencyMap');
      if (!mapEl || typeof L === 'undefined') return;

      emergencyMap = L.map('emergencyMap').setView([emergDefaultLat, emergDefaultLng], 16);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
      }).addTo(emergencyMap);

      emergencyMarker = L.marker([emergDefaultLat, emergDefaultLng], { draggable: true }).addTo(emergencyMap);

      emergencyMarker.on('dragend', function (e) {
        const pos = e.target.getLatLng();
        updateEmergencyPinnedLocation(pos.lat, pos.lng, true);
      });

      emergencyMap.on('click', function (e) {
        emergencyMarker.setLatLng(e.latlng);
        updateEmergencyPinnedLocation(e.latlng.lat, e.latlng.lng, true);
      });
    }

    function useEmergencyCurrentLocation() {
      const btn = document.getElementById('emergencyGeoBtn');
      if (!navigator.geolocation) {
        alert('Geolocation is not supported by your browser. Please drag the pin on the map.');
        return;
      }

      btn.textContent = 'Locating...';
      btn.disabled = true;

      navigator.geolocation.getCurrentPosition(
        function (position) {
          const lat = position.coords.latitude;
          const lng = position.coords.longitude;
          if (emergencyMap && emergencyMarker) {
            emergencyMap.setView([lat, lng], 17);
            emergencyMarker.setLatLng([lat, lng]);
          }
          updateEmergencyPinnedLocation(lat, lng, true);
          btn.textContent = 'Use Current Location';
          btn.disabled = false;
        },
        function () {
          alert('Unable to retrieve your GPS location. Please allow location permission or drag the pin manually.');
          btn.textContent = 'Use Current Location';
          btn.disabled = false;
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    }

    function syncEmergencyChipSelection(container) {
      const chips = container.querySelectorAll('.emergency-sub-chip');
      chips.forEach(chip => {
        const r = chip.querySelector('input[type="radio"]');
        if (r && r.checked) {
          chip.classList.add('is-selected');
        } else {
          chip.classList.remove('is-selected');
        }
      });
    }

    function handleEmergencyCategoryChange(selectedValue) {
      const box = document.getElementById('emergencySpecifyBox');
      const title = document.getElementById('emergencySpecifyTitle');
      const subContainer = document.getElementById('emergencySubOptions');
      const otherWrap = document.getElementById('emergencyOtherInputWrap');
      const otherInput = document.getElementById('other_specify_input');
      const warningNote = document.getElementById('emergencyWarningNote');

      const config = emergencyCategoryConfig[selectedValue];
      if (!config) {
        box.style.display = 'none';
        return;
      }

      box.style.display = 'block';
      title.textContent = config.prompt;
      warningNote.textContent = config.warning;
      subContainer.innerHTML = '';
      otherInput.value = '';

      if (selectedValue === 'Other' || config.options.length === 0) {
        subContainer.style.display = 'none';
        otherWrap.style.display = 'block';
        otherInput.required = true;
        otherInput.focus();
      } else {
        subContainer.style.display = 'flex';
        otherWrap.style.display = 'none';
        otherInput.required = false;

        config.options.forEach((optText, idx) => {
          const label = document.createElement('label');
          label.className = 'emergency-sub-chip';

          const radio = document.createElement('input');
          radio.type = 'radio';
          radio.name = 'specific_option';
          radio.value = optText;
          if (idx === 0) {
            radio.checked = true;
          }

          radio.addEventListener('change', () => {
            syncEmergencyChipSelection(subContainer);
            if (optText === 'Other (Specify)') {
              otherWrap.style.display = 'block';
              otherInput.required = true;
              otherInput.focus();
            } else {
              otherWrap.style.display = 'none';
              otherInput.required = false;
              otherInput.value = '';
            }
          });

          const span = document.createElement('span');
          span.textContent = optText;

          label.appendChild(radio);
          label.appendChild(span);
          subContainer.appendChild(label);
        });

        syncEmergencyChipSelection(subContainer);
      }
    }

    document.addEventListener('DOMContentLoaded', function () {
      initEmergencyMap();

      const mobileEl = document.getElementById('emergencyMobileInput');
      if (mobileEl) {
        ['input', 'blur'].forEach(ev => {
          mobileEl.addEventListener(ev, validateEmergencyMobile);
        });
      }

      const formEl = document.getElementById('emergencyReportForm');
      if (formEl) {
        formEl.addEventListener('submit', function (e) {
          if (!validateEmergencyMobile()) {
            e.preventDefault();
            if (mobileEl) {
              mobileEl.focus();
              mobileEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
          }
        });
      }
    });
  </script>
  <?php endif; ?>
</body>
</html>
```[cite: 11, 14, 15]