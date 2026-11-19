<?php
require_once "db.php";
require_once "functions.php";

$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in && $_SESSION['role'] !== 'resident') {
    die("Access denied.");
}

$user_id = $_SESSION['user_id'] ?? null;
$error_msg = "";
$submit_success = false;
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
                $submit_success = true;
            } else {
                $error_msg = "Error sending emergency report: " . $conn->error;
            }
            $stmt->close();
        } else {
            $error_msg = "Database error: " . $conn->error;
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
    .success-modal-overlay {
      display: <?php echo $submit_success ? 'flex' : 'none'; ?>;
      position: fixed; top: 0; left: 0; width: 100%; height: 100%;
      background: rgba(0, 0, 0, 0.6); z-index: 9999;
      justify-content: center; align-items: center;
    }
    .success-modal-box {
      background: #ffffff; border-top: 6px solid #c53030;
      width: 100%; max-width: 420px; padding: 30px; border-radius: 8px;
      text-align: center; box-shadow: 0 10px 25px rgba(0,0,0,0.2);
    }
    .success-modal-box h2 { color: #c53030; font-size: 22px; margin-bottom: 10px; }
    .success-modal-box p { color: #4a5568; font-size: 14px; margin-bottom: 20px; line-height: 1.5; }
    .success-modal-btn {
      background: #c53030; color: white; border: none;
      padding: 10px 20px; border-radius: 6px; font-weight: bold;
      font-size: 14px; cursor: pointer; text-decoration: none; display: inline-block;
    }
    .top-nav a.back-home { color: white; text-decoration: none; font-size: 14px; }
    .emergency-box-card {
      line-height: 1.5;
    }
    .emergency-subtitle {
      font-size: 13px;
      color: #718096;
      margin-top: -4px;
      margin-bottom: 18px;
      line-height: 1.5;
    }
    .emergency-specify-box {
      display: none;
      margin-bottom: 20px;
      padding: 16px;
      background: #fffaf0;
      border: 1px solid #fbd38d;
      border-radius: 8px;
    }
    .emergency-specify-title {
      font-size: 13px;
      font-weight: bold;
      color: #742a2a;
      margin-bottom: 10px;
    }
    .emergency-sub-options {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 10px;
    }
    .emergency-sub-chip {
      display: inline-flex;
      align-items: center;
      background: #ffffff;
      border: 1px solid #cbd5e0;
      border-radius: 999px;
      padding: 6px 14px;
      font-size: 12px;
      font-weight: 600;
      color: #2d3748;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .emergency-sub-chip:hover {
      border-color: #c53030;
    }
    .emergency-sub-chip input[type="radio"] {
      display: none;
    }
    .emergency-sub-chip.is-selected {
      background: #c53030;
      border-color: #9b2c2c;
      color: #ffffff;
    }
    .emergency-warning-note {
      margin-top: 10px;
      padding: 10px 12px;
      background: #fff5f5;
      border-left: 4px solid #c53030;
      border-radius: 4px;
      font-size: 12px;
      color: #742a2a;
      line-height: 1.5;
    }
    .geo-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 10px;
    }
    .btn-geo-emergency {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #c53030;
      color: #ffffff;
      border: none;
      border-radius: 6px;
      padding: 8px 14px;
      font-size: 12px;
      font-weight: bold;
      cursor: pointer;
    }
    .btn-geo-emergency:hover {
      background: #9b2c2c;
    }
    .geo-coords-text {
      font-size: 12px;
      color: #4a5568;
      font-weight: 600;
      font-variant-numeric: tabular-nums;
    }
    .geo-map-box {
      width: 100%;
      height: 230px;
      border-radius: 8px;
      border: 1px solid #cbd5e0;
      margin-bottom: 8px;
      z-index: 1;
    }
    .geo-hint {
      font-size: 12px;
      color: #718096;
      margin-bottom: 16px;
    }
    .form-row {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 18px;
      align-items: start;
    }
    @media (max-width: 768px) {
      .form-row {
        grid-template-columns: 1fr;
      }
    }
    .form-row input[type="text"],
    .form-row input[type="tel"],
    .emergency-specify-box input[type="text"] {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      font-size: 13px;
      background: #ffffff;
      box-sizing: border-box;
      overflow-wrap: anywhere;
    }
    .input-invalid {
      border-color: #c53030 !important;
      background-color: #fff5f5 !important;
    }
    .field-error-msg {
      display: none;
      font-size: 12px;
      font-weight: 600;
      color: #c53030;
      margin-top: 5px;
      line-height: 1.4;
    }
    .severity-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      padding-top: 4px;
    }
    .severity-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 14px;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      background: #f7fafc;
      font-size: 12px;
      font-weight: bold;
      color: #2d3748;
      cursor: pointer;
    }
    .severity-chip input[type="radio"] {
      margin: 0;
    }
  </style>
</head>
<body>

  <div class="success-modal-overlay">
    <div class="success-modal-box">
      <h2>Minor Emergency Sent!</h2>
      <p>Your minor emergency report has been sent successfully. Barangay responders have been notified.</p>
      <?php if ($is_logged_in): ?>
        <a href="my_reports.php" class="success-modal-btn">View My Reports</a>
      <?php else: ?>
        <a href="index.php" class="success-modal-btn">Back to Home</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="top-nav" style="background-color: #c53030;">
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
        <a href="index.php" class="back-home">&larr; Back to Home</a>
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
        <li><a href="my_reports.php" class="active">My Reports</a></li>
        <li><a href="announcements.php">Announcements</a></li>
        <li><a href="profile.php">Profile</a></li>
        <li><a href="help.php">Help / FAQ</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>
    <?php endif; ?>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="emergency-page-wrapper">
        <div class="emergency-box-card">
          <h1 class="emergency-title">Minor emergency report</h1>
          <p class="emergency-subtitle">For minor emergencies within barangay response capacity. Contact emergency hotlines directly for major incidents.</p>

          <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error_msg); ?></div>
          <?php endif; ?>

          <form action="" method="POST" id="emergencyReportForm">

            <label class="field-label" style="margin-bottom: 10px;">What is happening?</label>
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
              <div id="emergencyOtherInputWrap" style="display: none;">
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

            <div class="form-row">
              <div>
                <label class="field-label">Where? (purok, street, landmark)</label>
                <input type="text" name="location" id="emergencyLocationInput" placeholder="e.g. near the basketball court" required>
              </div>
              <div>
                <label class="field-label">Inside Malagasang 1D?</label>
                <div class="radio-group-inline" style="padding-top: 8px;">
                  <label><input type="radio" name="inside_malagasang" value="Yes" checked> Yes</label>
                  <label><input type="radio" name="inside_malagasang" value="No"> No</label>
                </div>
              </div>
            </div>

            <div class="form-row" style="margin-top: 16px;">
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

            <div class="checkbox-container" style="margin: 20px 0; display: flex; align-items: center; gap: 10px; font-size: 13px;">
              <input type="checkbox" name="confirm_emergency" value="1" required style="accent-color: #c53030; width: 16px; height: 16px; flex-shrink: 0;">
              <span>This is a real minor emergency. I understand false reports can be blocked.</span>
            </div>

            <button type="submit" class="btn-emergency-send">SEND MINOR EMERGENCY REPORT</button>

          </form>
        </div>
      </div>
    </main>
  </div>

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
</body>
</html>