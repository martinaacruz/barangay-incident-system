<?php
require_once "db.php";
require_once "functions.php";

// Guests (not logged in) are allowed to use this page.
// If someone IS logged in, they must be a resident (staff are blocked).
$is_logged_in = isset($_SESSION['user_id']);
if ($is_logged_in && $_SESSION['role'] !== 'resident') {
    die("Access denied.");
}

// guests have no user_id, so it stays NULL in the database
$user_id = $_SESSION['user_id'] ?? null;
$error_msg = "";
$submit_success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = $_POST['category'] ?? '';
    if ($category === 'Other' && !empty($_POST['other_specify'])) {
        $category = 'Other: ' . trim($_POST['other_specify']);
    }

    $location = trim($_POST['location'] ?? '');
    $inside_malagasang = $_POST['inside_malagasang'] ?? 'Yes';
    $mobile = trim($_POST['mobile'] ?? '');
    $reporter_name = trim($_POST['reporter_name'] ?? '');

    $description = "Mobile: " . ($mobile !== '' ? $mobile : 'Not provided');
    if (!empty($reporter_name)) {
        $description .= " | Name: " . $reporter_name;
    }

    if (empty($category) || empty($location)) {
        $error_msg = "Please fill in all required fields (Category and Location).";
    } else {
        $stmt = $conn->prepare("INSERT INTO incidents (user_id, category, description, location, inside_malagasang, is_emergency, status, created_at) VALUES (?, ?, ?, ?, ?, 1, 'pending', NOW())");
        if ($stmt) {
            $stmt->bind_param("issss", $user_id, $category, $description, $location, $inside_malagasang);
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
  <title>Emergency Report - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_dashboard_style.css">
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
  </style>
</head>
<body>

  <div class="success-modal-overlay">
    <div class="success-modal-box">
      <h2>Emergency Sent!</h2>
      <p>Your emergency report has been sent successfully. Responders have been notified.</p>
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
        <span class="system-title">Malagasang 1-D Emergency Report</span>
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
          <h1 class="emergency-title">Emergency report</h1>

          <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error_msg); ?></div>
          <?php endif; ?>

          <form action="" method="POST">

            <label class="field-label" style="margin-bottom: 10px;">What is happening?</label>
            <div class="emergency-pill-grid">
              <?php
                $types = ['Fire', 'Medical', 'Accident', 'Crime', 'Flood', 'Other'];
                foreach ($types as $t) {
                    echo '<label class="emergency-pill-label"><input type="radio" name="category" value="' . $t . '" onclick="checkOtherCategory()" required> ' . $t . '</label>';
                }
              ?>
            </div>

            <div id="other-specify-container" style="display: none; margin-bottom: 20px;">
              <label class="field-label">Please specify emergency type:</label>
              <input type="text" name="other_specify" id="other_specify_input" placeholder="Specify details...">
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
                <div class="input-with-action">
                  <input type="tel" name="mobile" placeholder="09XX XXX XXXX">
                  <button type="button" class="send-code-link" onclick="alert('Verification code sent!')">Send code</button>
                </div>
              </div>
              <div>
                <label class="field-label">Name (optional)</label>
                <input type="text" name="reporter_name" placeholder="Your name">
              </div>
            </div>

            <div class="checkbox-container" style="margin: 20px 0; display: flex; align-items: center; gap: 10px; font-size: 13px;">
              <input type="checkbox" name="confirm_emergency" value="1" required style="accent-color: #c53030; width: 16px; height: 16px;">
              <span>This is a real emergency. I understand false reports can be blocked.</span>
            </div>

            <button type="submit" class="btn-emergency-send">SEND EMERGENCY REPORT</button>

          </form>
        </div>
      </div>
    </main>
  </div>

  <script>
    function toggleSidebar() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar) sidebar.classList.toggle('open');
    }
    function closeSidebarIfOpen() {
      var sidebar = document.getElementById('sidebar');
      if (sidebar && sidebar.classList.contains('open')) sidebar.classList.remove('open');
    }
    function checkOtherCategory() {
      const radios = document.getElementsByName('category');
      const otherContainer = document.getElementById('other-specify-container');
      const otherInput = document.getElementById('other_specify_input');
      let selectedValue = '';
      for (const r of radios) { if (r.checked) selectedValue = r.value; }
      if (selectedValue === 'Other') {
        otherContainer.style.display = 'block';
        otherInput.required = true;
      } else {
        otherContainer.style.display = 'none';
        otherInput.required = false;
        otherInput.value = '';
      }
    }
  </script>
</body>
</html>