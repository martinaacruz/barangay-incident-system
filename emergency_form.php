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
$allowed_priorities = ["Minor", "Urgent", "Critical"];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $specific_option = trim($_POST['specific_option'] ?? '');
    $specific_other = trim($_POST['specific_other'] ?? '');
    $location = trim($_POST['location'] ?? '');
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
    .success-modal-box p { color: #4a5568; font-size: 14px; margin-bottom: 20px; }
    .success-modal-btn {
      background: #c53030; color: white; border: none;
      padding: 10px 20px; border-radius: 6px; font-weight: bold;
      font-size: 14px; cursor: pointer; text-decoration: none; display: inline-block;
    }
    .top-nav a.back-home { color: white; text-decoration: none; font-size: 14px; }
    .emergency-subtitle {
      font-size: 13px;
      color: #718096;
      margin-top: -6px;
      margin-bottom: 16px;
    }
    .emergency-specify-box {
      display: none;
      margin-bottom: 20px;
      padding: 14px;
      background: #fffaf0;
      border: 1px solid #fbd38d;
      border-radius: 8px;
    }
    .emergency-specify-title {
      font-size: 13px;
      font-weight: bold;
      color: #742a2a;
      margin-bottom: 8px;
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
      gap: 6px;
      background: #ffffff;
      border: 1px solid #cbd5e0;
      border-radius: 999px;
      padding: 6px 12px;
      font-size: 12px;
      font-weight: 600;
      color: #2d3748;
      cursor: pointer;
    }
    .emergency-sub-chip input[type="radio"] {
      margin: 0;
    }
    .emergency-warning-note {
      margin-top: 8px;
      padding: 10px 12px;
      background: #fff5f5;
      border-left: 4px solid #c53030;
      border-radius: 4px;
      font-size: 12px;
      color: #742a2a;
      line-height: 1.45;
    }
    .severity-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      padding-top: 6px;
    }
    .severity-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 8px 12px;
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

          <form action="" method="POST">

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

            <div class="form-row">
              <div>
                <label class="field-label">Where? (purok, street, landmark)</label>
                <input type="text" name="location" placeholder="e.g. near the basketball court" required>
              </div>
              <div>
                <label class="field-label">Inside Malagasang 1D?</label>
                <div class="radio-group-inline" style="padding-top: 8px;">
                  <label><input type="radio" name="inside_malagasang" value="Yes" checked> Yes</label>
                  <label><input type="radio" name="inside_malagasang" value="No"> No</label>
                </div>
              </div>
            </div>

            <div class="form-row" style="margin-top: 15px;">
              <div>
                <label class="field-label">Your mobile number</label>
                <input type="tel" name="mobile" placeholder="09XX XXX XXXX">
              </div>
              <div>
                <label class="field-label">Severity level</label>
                <div class="severity-group">
                  <label class="severity-chip">
                    <input type="radio" name="priority" value="Minor">
                    <span>Minor</span>
                  </label>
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
              <input type="checkbox" name="confirm_emergency" value="1" required style="accent-color: #c53030; width: 16px; height: 16px;">
              <span>This is a real minor emergency. I understand false reports can be blocked.</span>
            </div>

            <button type="submit" class="btn-emergency-send">SEND MINOR EMERGENCY REPORT</button>

          </form>
        </div>
      </div>
    </main>
  </div>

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

    function toggleSidebar() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar) sidebar.classList.toggle('open');
    }
    function closeSidebarIfOpen() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar && sidebar.classList.contains('open')) sidebar.classList.remove('open');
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
      }
    }
  </script>
</body>
</html>