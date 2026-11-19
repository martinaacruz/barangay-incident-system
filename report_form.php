<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

$complainant_default_name = "";
$complainant_default_email = "";
$user_stmt = $conn->prepare("SELECT full_name, email FROM users WHERE user_id = ? LIMIT 1");
if ($user_stmt) {
    $user_stmt->bind_param("i", $user_id);
    $user_stmt->execute();
    $user_row = $user_stmt->get_result()->fetch_assoc();
    if ($user_row) {
        $complainant_default_name = trim((string)($user_row['full_name'] ?? ''));
        $complainant_default_email = trim((string)($user_row['email'] ?? ''));
    }
    $user_stmt->close();
}

function is_valid_person_name_input(string $val, bool $allow_slash_or_comma = true): bool {
    $trimmed = trim($val);
    if ($trimmed === '') {
        return true;
    }
    if (preg_match('/[0-9]/', $trimmed)) {
        return false;
    }
    $pattern = $allow_slash_or_comma
        ? '/^[\p{L}\s.\'\-\/,]+$/u'
        : '/^[\p{L}\s.\'\-]+$/u';
    return (bool)preg_match($pattern, $trimmed);
}

function is_valid_contact_number_input(string $val): bool {
    $trimmed = trim($val);
    if ($trimmed === '') {
        return false;
    }
    if (!preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
        return false;
    }
    $digits_only = preg_replace('/\D+/', '', $trimmed);
    $len = strlen($digits_only);
    if ($len === 11 && strpos($digits_only, '09') === 0) {
        return true;
    }
    if ($len === 12 && strpos($digits_only, '639') === 0) {
        return true;
    }
    if ($len === 10 && strpos($digits_only, '9') === 0) {
        return true;
    }
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $specific_option = trim($_POST['specific_option'] ?? '');
    $specific_other = trim($_POST['specific_other'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $raw_date_time = trim($_POST['date_time'] ?? '');
    if ($raw_date_time !== '') {
        $normalized_dt = str_replace('T', ' ', $raw_date_time);
        if (strlen($normalized_dt) === 16) {
            $normalized_dt .= ':00';
        }
        $parsed_ts = strtotime($normalized_dt);
        $date_time = ($parsed_ts !== false) ? date('Y-m-d H:i:s', $parsed_ts) : date('Y-m-d H:i:s');
    } else {
        $date_time = date('Y-m-d H:i:s');
    }

    $priority = trim($_POST['priority'] ?? 'Low');
    $allowed_priorities = ['Low', 'Moderate', 'High'];
    if (!in_array($priority, $allowed_priorities, true)) {
        $priority = 'Low';
    }

    $location = trim($_POST['location'] ?? '');
    $latitude = trim($_POST['latitude'] ?? '');
    $longitude = trim($_POST['longitude'] ?? '');
    if ($latitude !== '' && $longitude !== '' && strpos($location, 'Pin:') === false) {
        $location .= " (Pin: " . $latitude . ", " . $longitude . ")";
    }

    $inside_malagasang = $_POST['inside_malagasang'] ?? 'Yes';
    $is_emergency = 0;

    $blotter_complainant_name = trim($_POST['blotter_complainant_name'] ?? '');
    $blotter_email = trim($_POST['blotter_email'] ?? '');
    $blotter_contact_number = trim($_POST['blotter_contact_number'] ?? '');
    $blotter_message_method = trim($_POST['blotter_message_method'] ?? '');
    $allowed_contact_methods = ['Text / SMS', 'Phone call', 'Email'];
    $blotter_respondent = trim($_POST['blotter_respondent'] ?? '');
    $blotter_witnesses = trim($_POST['blotter_witnesses'] ?? '');
    $blotter_visit_plan = trim($_POST['blotter_visit_plan'] ?? '');

    if ($category === 'Blotter') {
        if ($blotter_complainant_name === '' || !is_valid_person_name_input($blotter_complainant_name, false)) {
            $error_msg = "Please enter a valid complainant name (letters only, no numbers).";
        } elseif (!is_valid_contact_number_input($blotter_contact_number)) {
            $error_msg = "Please enter a valid 11-digit contact number (e.g. 09289687169).";
        } elseif (!in_array($blotter_message_method, $allowed_contact_methods, true)) {
            $error_msg = "Please select how barangay staff should contact you.";
        } elseif ($blotter_respondent === '' || !is_valid_person_name_input($blotter_respondent, true)) {
            $error_msg = "Please enter a valid name or description for the person to blotter (no numbers).";
        } elseif (!is_valid_person_name_input($blotter_witnesses, true)) {
            $error_msg = "Please enter a valid witness name (letters only, no numbers).";
        }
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

    $final_description = $description;
    if ($specified_detail !== '') {
        $final_description = "Specific Type: " . $specified_detail . " | " . $description;
    }

    if ($category === 'Blotter') {
        $blotter_parts = [];
        $blotter_parts[] = "Complainant: " . ($blotter_complainant_name !== '' ? $blotter_complainant_name : 'Not provided');
        $blotter_parts[] = "Email Address: " . ($blotter_email !== '' ? $blotter_email : 'Not provided');
        $blotter_parts[] = "Contact Number: " . ($blotter_contact_number !== '' ? $blotter_contact_number : 'Not provided');
        if ($blotter_message_method !== '') {
            $blotter_parts[] = "How to Contact: " . $blotter_message_method;
        }
        $blotter_parts[] = "Person to Blotter: " . ($blotter_respondent !== '' ? $blotter_respondent : 'Not specified');
        $blotter_parts[] = "Witnesses: " . ($blotter_witnesses !== '' ? $blotter_witnesses : 'None listed');
        if ($blotter_visit_plan !== '') {
            $blotter_parts[] = "Barangay Visit Plan: " . $blotter_visit_plan;
        }
        $final_description .= " | " . implode(" | ", $blotter_parts);
    }

    $photo = '';
    if ($error_msg === '' && isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $file_tmp = $_FILES['photo']['tmp_name'];
        $file_name = time() . '_' . basename($_FILES['photo']['name']);
        $upload_dir = 'uploads/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        if (move_uploaded_file($file_tmp, $upload_dir . $file_name)) {
            $photo = $file_name;
        }
    }

    if ($error_msg === '') {
        if (!empty($category) && !empty($final_description) && !empty($location)) {
            $stmt = $conn->prepare("INSERT INTO incidents (user_id, category, description, priority, date_time, location, inside_malagasang, is_emergency, photo, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
            if ($stmt) {
                $stmt->bind_param("issssssis", $user_id, $category, $final_description, $priority, $date_time, $location, $inside_malagasang, $is_emergency, $photo);
                if ($stmt->execute()) {
                    $success_msg = "Incident report submitted successfully!";
                } else {
                    $error_msg = "Database error: " . $conn->error;
                }
                $stmt->close();
            }
        } else {
            $error_msg = "Please fill in all required fields.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Report Incident - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>
  <style>
    .report-main-container {
      background-color: #fcfbf7;
      border: 1px solid #f0eee3;
      border-radius: 10px;
      padding: 30px;
      box-shadow: 0 2px 4px rgba(0,0,0,0.02);
      max-width: 950px;
      margin: 0 auto;
    }
    .form-section-card {
      background-color: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 20px;
      margin-bottom: 20px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }
    .form-section-title {
      font-size: 15px;
      font-weight: bold;
      color: #16325c;
      margin-bottom: 12px;
    }
    .category-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
      gap: 10px;
    }
    .category-option-item {
      position: relative;
    }
    .category-radio {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
      pointer-events: none;
    }
    .category-btn-label {
      display: block;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      padding: 11px 10px;
      text-align: center;
      font-size: 13px;
      font-weight: bold;
      color: #4a5568;
      cursor: pointer;
      background: #f7fafc;
      transition: all 0.2s;
    }
    .category-btn-label:hover {
      border-color: #94a3b8;
    }
    .category-radio:checked + .category-btn-label {
      background: #16325c;
      color: #ffffff;
      border-color: #16325c;
    }
    .blotter-btn-label {
      background: #fff5f5;
      border-color: #e53e3e;
      color: #9b2c2c;
    }
    .blotter-btn-label:hover {
      background: #fed7d7;
      border-color: #c53030;
    }
    .category-radio:checked + .blotter-btn-label {
      background: #c53030;
      color: #ffffff;
      border-color: #9b2c2c;
    }
    .specify-popup-box {
      display: none;
      margin-top: 14px;
      padding: 14px;
      background: #f8fafc;
      border: 1px solid #cbd5e0;
      border-radius: 8px;
    }
    .specify-popup-title {
      font-size: 13px;
      font-weight: bold;
      color: #16325c;
      margin-bottom: 10px;
    }
    .sub-options-grid {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 10px;
    }
    .sub-option-chip {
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
    .sub-option-chip:hover {
      border-color: #16325c;
    }
    .sub-option-chip input[type="radio"] {
      display: none;
    }
    .sub-option-chip.is-selected {
      background: #16325c;
      border-color: #16325c;
      color: #ffffff;
    }
    .blotter-extra-box {
      display: none;
      margin-top: 14px;
      padding: 16px;
      background: #fff5f5;
      border: 1px solid #feb2b2;
      border-radius: 8px;
    }
    .blotter-extra-title {
      font-size: 13px;
      font-weight: 700;
      color: #9b2c2c;
      margin-bottom: 12px;
    }
    .blotter-sub-heading {
      font-size: 12px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #742a2a;
      margin: 4px 0 8px 0;
      grid-column: 1 / -1;
    }
    .blotter-divider {
      grid-column: 1 / -1;
      border: none;
      border-top: 1px solid #fed7d7;
      margin: 6px 0;
    }
    .blotter-fields-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px 18px;
      align-items: start;
    }
    @media (max-width: 768px) {
      .blotter-fields-grid {
        grid-template-columns: 1fr;
      }
    }
    .field-error-msg {
      display: none;
      font-size: 12px;
      font-weight: 600;
      color: #c53030;
      margin-top: 5px;
    }
    .form-control.input-invalid {
      border-color: #c53030;
      background-color: #fff5f5;
    }
    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 15px;
    }
    .details-aligned-row {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 16px;
      align-items: start;
    }
    @media (max-width: 900px) {
      .details-aligned-row {
        grid-template-columns: 1fr;
      }
    }
    @media (max-width: 768px) {
      .form-row {
        grid-template-columns: 1fr;
      }
    }
    .form-group {
      margin-bottom: 15px;
    }
    .form-group label {
      display: block;
      font-size: 13px;
      font-weight: bold;
      color: #2d3748;
      margin-bottom: 6px;
    }
    .form-control {
      width: 100%;
      padding: 10px;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      font-size: 13px;
      background: #fff;
    }
    .field-subnote {
      font-size: 11px;
      color: #718096;
      margin-top: 4px;
    }
    .priority-options-group {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      margin-top: 4px;
    }
    .priority-pill {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 8px 12px;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      background: #f7fafc;
      font-size: 12px;
      font-weight: bold;
      color: #2d3748;
      cursor: pointer;
    }
    .priority-pill input[type="radio"] {
      margin: 0;
    }
    .geo-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin-bottom: 10px;
    }
    .btn-geo-locate {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #16325c;
      color: #ffffff;
      border: none;
      border-radius: 6px;
      padding: 8px 14px;
      font-size: 12px;
      font-weight: bold;
      cursor: pointer;
    }
    .btn-geo-locate:hover {
      background: #1f447a;
    }
    .geo-coords-text {
      font-size: 12px;
      color: #4a5568;
      font-weight: 600;
    }
    .geo-map-box {
      width: 100%;
      height: 250px;
      border-radius: 8px;
      border: 1px solid #cbd5e0;
      margin-bottom: 8px;
      z-index: 1;
    }
    .geo-hint {
      font-size: 12px;
      color: #718096;
      margin-bottom: 14px;
    }
    .emergency-redirect-banner {
      margin-top: 14px;
      padding: 12px 14px;
      background: #fff5f5;
      border: 1px solid #feb2b2;
      border-radius: 6px;
      font-size: 13px;
      color: #742a2a;
    }
    .emergency-redirect-link {
      color: #c53030;
      font-weight: bold;
      text-decoration: underline;
    }
  </style>
</head>
<body>

  <div class="top-nav">
    <div class="top-left">
      <button class="hamburger-btn" onclick="toggleSidebar()">☰</button>
      <span class="system-title">Malagasang 1-D Resident</span>
    </div>
    <div class="top-right"></div>
  </div>

  <div class="app-container">
    <aside class="sidebar" id="sidebar">
      <div class="sidebar-brand">
        <h2>Malagasang 1-D</h2>
        <span>Resident</span>
      </div>
      <ul class="sidebar-menu">
        <li><a href="resident_dashboard.php">Dashboard</a></li>
        <li><a href="report_form.php" class="active">Report Incident</a></li>
        <li><a href="my_reports.php">My Reports</a></li>
        <li><a href="announcements.php">Announcements</a></li>
        <li><a href="profile.php">Profile</a></li>
        <li><a href="help.php">Help / FAQ</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="form-page-wrapper" style="max-width: 1050px; margin: 0 auto;">
        
        <div class="report-main-container">
          
          <div class="content-header" style="margin-bottom: 20px;">
            <h1 style="font-size: 24px; color: #16325c; margin-bottom: 4px;">Report an Incident</h1>
            <p style="font-size: 13px; color: #718096; margin: 0;">Barangay incidents and blotter entries. Step 1-Type • Step 2-Details • Step 3-Location • Step 4-Review.</p>
          </div>

          <?php if (!empty($success_msg)): ?>
            <div style="background: #c6f6d5; color: #22543d; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; font-size: 13px;">
              <?php echo htmlspecialchars($success_msg); ?> <a href="my_reports.php" style="color: #2b6cb0; text-decoration: underline;">View My Reports</a>
            </div>
          <?php endif; ?>

          <?php if (!empty($error_msg)): ?>
            <div style="background: #fed7d7; color: #742a2a; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; font-size: 13px;">
              <?php echo htmlspecialchars($error_msg); ?>
            </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data" id="incidentReportForm">
            
            <div class="form-section-card">
              <div class="form-section-title">1. What happened?</div>
              <div class="category-grid">
                <div class="category-option-item">
                  <input type="radio" id="cat_injury" name="category" value="Injury" class="category-radio" required>
                  <label for="cat_injury" class="category-btn-label">Injury</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_stray_animal" name="category" value="Stray Animal" class="category-radio">
                  <label for="cat_stray_animal" class="category-btn-label">Stray Animal</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_obstruction" name="category" value="Obstruction" class="category-radio">
                  <label for="cat_obstruction" class="category-btn-label">Obstruction</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_flooding" name="category" value="Flooding" class="category-radio">
                  <label for="cat_flooding" class="category-btn-label">Flooding</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_noise" name="category" value="Noise" class="category-radio">
                  <label for="cat_noise" class="category-btn-label">Noise</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_theft" name="category" value="Theft" class="category-radio">
                  <label for="cat_theft" class="category-btn-label">Theft</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_blotter" name="category" value="Blotter" class="category-radio">
                  <label for="cat_blotter" class="category-btn-label blotter-btn-label">Blotter</label>
                </div>
                <div class="category-option-item">
                  <input type="radio" id="cat_other" name="category" value="Other" class="category-radio">
                  <label for="cat_other" class="category-btn-label">Other</label>
                </div>
              </div>

              <div id="specifyPopupBox" class="specify-popup-box">
                <div id="specifyPopupTitle" class="specify-popup-title">Please specify:</div>
                <div id="subOptionsContainer" class="sub-options-grid"></div>
                <div id="customSpecifyWrapper" style="display: none;">
                  <input type="text" id="specificOtherInput" name="specific_other" class="form-control" placeholder="Please specify what happened...">
                </div>
              </div>

              <div id="blotterExtraBox" class="blotter-extra-box">
                <div class="blotter-extra-title">Blotter Details</div>
                <div class="blotter-fields-grid">
                  <div class="blotter-sub-heading">Complainant Information (You)</div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>Complainant full name</label>
                    <input type="text" id="blotterComplainantNameInput" name="blotter_complainant_name" class="form-control" value="<?php echo htmlspecialchars($complainant_default_name); ?>" placeholder="Your full name">
                    <div id="errComplainantName" class="field-error-msg">You should input a valid name (letters only, no numbers).</div>
                  </div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>Email address</label>
                    <input type="email" id="blotterEmailInput" name="blotter_email" class="form-control" value="<?php echo htmlspecialchars($complainant_default_email); ?>" placeholder="name@example.com">
                  </div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>Contact number</label>
                    <input type="text" id="blotterContactNumberInput" name="blotter_contact_number" class="form-control" placeholder="e.g. 09289687169">
                    <div id="errContactNumber" class="field-error-msg">You should input a valid 11-digit contact number (numbers only, no letters).</div>
                  </div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>How should barangay staff contact you?</label>
                    <select id="blotterMessageMethodSelect" name="blotter_message_method" class="form-control">
                      <option value="">Select preferred way to contact</option>
                      <option value="Text / SMS">Text / SMS</option>
                      <option value="Phone call">Phone call</option>
                      <option value="Email">Email</option>
                    </select>
                    <div id="errContactMethod" class="field-error-msg">Please select how barangay staff should contact you.</div>
                  </div>

                  <hr class="blotter-divider">
                  <div class="blotter-sub-heading">Person to Blotter &amp; Witnesses</div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>Person to blotter (name, alias, or description)</label>
                    <input type="text" id="blotterRespondentInput" name="blotter_respondent" class="form-control" placeholder="e.g. Juan Dela Cruz / male in blue shirt">
                    <div id="errRespondentName" class="field-error-msg">You should input a valid name (letters only, no numbers).</div>
                  </div>

                  <div class="form-group" style="margin-bottom: 0;">
                    <label>Witnesses (optional)</label>
                    <input type="text" id="blotterWitnessesInput" name="blotter_witnesses" class="form-control" placeholder="Names if any">
                    <div id="errWitnessesName" class="field-error-msg">You should input a valid name (letters only, no numbers).</div>
                  </div>

                  <div class="form-group" style="margin-bottom: 0; grid-column: 1 / -1;">
                    <label>Do you plan to visit the barangay hall for mediation or follow-up?</label>
                    <select id="blotterVisitPlanSelect" name="blotter_visit_plan" class="form-control">
                      <option value="">Not sure yet</option>
                      <option value="Yes, will schedule a barangay visit">Yes, I plan to visit the barangay hall</option>
                      <option value="For record / logging first">For blotter logging / record first</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <div class="form-section-card">
              <div class="form-section-title">2. Details</div>
              
              <div class="form-group">
                <label>Describe what happened</label>
                <textarea name="description" rows="4" class="form-control" placeholder="Type here, or tap the microphone to speak..." required></textarea>
              </div>

              <div class="details-aligned-row">
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Date and time the incident happened</label>
                  <input type="datetime-local" name="date_time" class="form-control" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                  <div class="field-subnote">Change if it happened days, weeks, or months ago.</div>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Photo or video (optional)</label>
                  <input type="file" name="photo" class="form-control" style="padding: 7px;">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Severity level</label>
                  <div class="priority-options-group">
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="Low" checked>
                      <span>Low</span>
                    </label>
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="Moderate">
                      <span>Moderate</span>
                    </label>
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="High">
                      <span>High</span>
                    </label>
                  </div>
                  <div id="severityHintText" class="field-subnote">Adjusts based on the situation selected.</div>
                </div>
              </div>
            </div>

            <div class="form-section-card">
              <div class="form-section-title">3. Location</div>

              <div class="geo-toolbar">
                <button type="button" id="useCurrentLocationBtn" class="btn-geo-locate" onclick="useCurrentLocation()">Use Current Location</button>
                <span id="geoCoordsDisplay" class="geo-coords-text">Pin: 14.38350, 120.92780</span>
              </div>

              <div id="reportMap" class="geo-map-box"></div>
              <div class="geo-hint">Click anywhere on the map or drag the pin to point to the exact incident location.</div>

              <input type="hidden" name="latitude" id="reportLatitude" value="14.38350">
              <input type="hidden" name="longitude" id="reportLongitude" value="120.92780">
              
              <div class="form-row">
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Purok / Street / Landmark</label>
                  <input type="text" name="location" id="reportLocationInput" class="form-control" placeholder="e.g. near the chapel" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Did this happen inside Barangay 1-D?</label>
                  <div style="display: flex; gap: 20px; margin-top: 10px; font-size: 13px; font-weight: bold;">
                    <label style="cursor: pointer;"><input type="radio" name="inside_malagasang" value="Yes" checked> Yes</label>
                    <label style="cursor: pointer;"><input type="radio" name="inside_malagasang" value="No"> No</label>
                  </div>
                </div>
              </div>

              <div class="emergency-redirect-banner">
                If you want to report this as an emergency, <a href="emergency_form.php" class="emergency-redirect-link">click here</a>.
              </div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 20px;">
              <a href="resident_dashboard.php" style="background: #e2e8f0; color: #2d3748; padding: 10px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 13px;">Cancel</a>
              <button type="submit" style="background: #16325c; color: white; border: none; padding: 10px 25px; border-radius: 6px; font-weight: bold; font-size: 13px; cursor: pointer;">Review and submit</button>
            </div>

          </form>

        </div>

      </div>
    </main>
  </div>

  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
  <script>
    const categorySubOptions = {
      "Injury": {
        prompt: "Specify the injury:",
        options: [
          { label: "Small cut", severity: "Low" },
          { label: "Scrape", severity: "Low" },
          { label: "Sprain", severity: "Moderate" },
          { label: "Minor bruise", severity: "Low" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Stray Animal": {
        prompt: "Specify the stray animal situation:",
        options: [
          { label: "Stray animal roaming", severity: "Low" },
          { label: "Aggressive animal", severity: "High" },
          { label: "Minor bite", severity: "High" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Obstruction": {
        prompt: "Specify the obstruction:",
        options: [
          { label: "Fallen branch", severity: "Low" },
          { label: "Fallen tree", severity: "High" },
          { label: "Road obstruction", severity: "Moderate" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Flooding": {
        prompt: "Specify the flooding:",
        options: [
          { label: "Small street flood", severity: "Low" },
          { label: "Ankle-deep water", severity: "Moderate" },
          { label: "Clogged drain", severity: "Low" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Noise": {
        prompt: "Specify the noise or issue:",
        options: [
          { label: "Loud noise", severity: "Low" },
          { label: "Neighbor dispute", severity: "Moderate" },
          { label: "Public disturbance", severity: "Moderate" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Theft": {
        prompt: "Specify the incident:",
        options: [
          { label: "Small theft", severity: "Moderate" },
          { label: "Vandalism", severity: "Moderate" },
          { label: "Damaged property", severity: "Low" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Blotter": {
        prompt: "Specify the blotter concern:",
        options: [
          { label: "Neighbor quarrel / dispute", severity: "Moderate" },
          { label: "Theft", severity: "High" },
          { label: "Harassment / threats", severity: "High" },
          { label: "Property damage", severity: "Moderate" },
          { label: "Other (Specify)", severity: "Moderate" }
        ]
      },
      "Other": {
        prompt: "Please specify what happened:",
        defaultSeverity: "Low",
        options: []
      }
    };

    let reportMap;
    let reportMarker;
    const defaultLat = 14.38350;
    const defaultLng = 120.92780;

    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      sidebar.classList.toggle('open');
    }

    function closeSidebarIfOpen() {
      const sidebar = document.getElementById('sidebar');
      if (sidebar.classList.contains('open')) {
        sidebar.classList.remove('open');
      }
    }

    function isBlotterSelected() {
      const blotterRadio = document.getElementById('cat_blotter');
      return Boolean(blotterRadio && blotterRadio.checked);
    }

    function validateNameField(inputId, errorId, options) {
      const inputEl = document.getElementById(inputId);
      const errEl = document.getElementById(errorId);
      if (!inputEl || !errEl) return true;

      const raw = inputEl.value;
      const trimmed = raw.trim();
      const requiredWhenBlotter = Boolean(options && options.requiredWhenBlotter);
      const activeBlotter = isBlotterSelected();

      if (trimmed === '') {
        if (activeBlotter && requiredWhenBlotter) {
          errEl.textContent = 'You should input a valid name.';
          errEl.style.display = 'block';
          inputEl.classList.add('input-invalid');
          return false;
        }
        errEl.style.display = 'none';
        inputEl.classList.remove('input-invalid');
        return true;
      }

      const hasDigits = /\d/.test(trimmed);
      const validPattern = /^[A-Za-zÀ-ÖØ-öø-ÿ\s.'\-\/,]+$/;
      if (hasDigits || !validPattern.test(trimmed)) {
        errEl.textContent = 'You should input a valid name (letters only, no numbers).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      inputEl.classList.remove('input-invalid');
      return true;
    }

    function validateContactNumberField() {
      const inputEl = document.getElementById('blotterContactNumberInput');
      const errEl = document.getElementById('errContactNumber');
      if (!inputEl || !errEl) return true;

      const trimmed = inputEl.value.trim();
      const activeBlotter = isBlotterSelected();

      if (trimmed === '') {
        if (activeBlotter) {
          errEl.textContent = 'You should input a valid 11-digit contact number (e.g. 09289687169).';
          errEl.style.display = 'block';
          inputEl.classList.add('input-invalid');
          return false;
        }
        errEl.style.display = 'none';
        inputEl.classList.remove('input-invalid');
        return true;
      }

      if (/[A-Za-z]/.test(trimmed)) {
        errEl.textContent = 'You should input a valid contact number (letters are not allowed).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      if (!/^[0-9+\-\s()]+$/.test(trimmed)) {
        errEl.textContent = 'You should input a valid 11-digit contact number.';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      const digits = trimmed.replace(/\D+/g, '');
      const isElevenPh = (digits.length === 11 && digits.startsWith('09'));
      const isTwelvePh = (digits.length === 12 && digits.startsWith('639'));
      const isTenPh = (digits.length === 10 && digits.startsWith('9'));

      if (!isElevenPh && !isTwelvePh && !isTenPh) {
        errEl.textContent = 'You should input a valid 11-digit contact number (e.g. 09289687169; numbers below 10 digits are invalid).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      inputEl.classList.remove('input-invalid');
      return true;
    }

    function validateContactMethodField() {
      const selectEl = document.getElementById('blotterMessageMethodSelect');
      const errEl = document.getElementById('errContactMethod');
      if (!selectEl || !errEl) return true;

      if (!isBlotterSelected()) {
        errEl.style.display = 'none';
        selectEl.classList.remove('input-invalid');
        return true;
      }

      if (selectEl.value.trim() === '') {
        errEl.textContent = 'Please select how barangay staff should contact you.';
        errEl.style.display = 'block';
        selectEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      selectEl.classList.remove('input-invalid');
      return true;
    }

    function runAllBlotterValidations(focusFirstInvalid) {
      if (!isBlotterSelected()) return true;

      const checks = [
        { ok: validateNameField('blotterComplainantNameInput', 'errComplainantName', { requiredWhenBlotter: true }), el: document.getElementById('blotterComplainantNameInput') },
        { ok: validateContactNumberField(), el: document.getElementById('blotterContactNumberInput') },
        { ok: validateContactMethodField(), el: document.getElementById('blotterMessageMethodSelect') },
        { ok: validateNameField('blotterRespondentInput', 'errRespondentName', { requiredWhenBlotter: true }), el: document.getElementById('blotterRespondentInput') },
        { ok: validateNameField('blotterWitnessesInput', 'errWitnessesName', { requiredWhenBlotter: false }), el: document.getElementById('blotterWitnessesInput') }
      ];

      const firstBad = checks.find(item => !item.ok);
      if (firstBad) {
        if (focusFirstInvalid && firstBad.el) {
          firstBad.el.focus();
          firstBad.el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return false;
      }
      return true;
    }

    function setSeverityLevel(level, subLabel) {
      const targetRadio = document.querySelector('input[name="priority"][value="' + level + '"]');
      if (targetRadio) {
        targetRadio.checked = true;
      }
      const hintEl = document.getElementById('severityHintText');
      if (hintEl) {
        hintEl.textContent = subLabel
          ? 'Suggested "' + level + '" for ' + subLabel.toLowerCase() + ' (you can change this).'
          : 'Selected severity: ' + level + '.';
      }
    }

    function updatePinnedLocation(lat, lng, shouldReverseGeocode) {
      const fixedLat = Number(lat).toFixed(5);
      const fixedLng = Number(lng).toFixed(5);

      document.getElementById('reportLatitude').value = fixedLat;
      document.getElementById('reportLongitude').value = fixedLng;
      document.getElementById('geoCoordsDisplay').textContent = 'Pin: ' + fixedLat + ', ' + fixedLng;

      if (shouldReverseGeocode) {
        const locInput = document.getElementById('reportLocationInput');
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

    function initReportMap() {
      const mapEl = document.getElementById('reportMap');
      if (!mapEl || typeof L === 'undefined') return;

      reportMap = L.map('reportMap').setView([defaultLat, defaultLng], 16);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
      }).addTo(reportMap);

      reportMarker = L.marker([defaultLat, defaultLng], { draggable: true }).addTo(reportMap);

      reportMarker.on('dragend', function (e) {
        const pos = e.target.getLatLng();
        updatePinnedLocation(pos.lat, pos.lng, true);
      });

      reportMap.on('click', function (e) {
        reportMarker.setLatLng(e.latlng);
        updatePinnedLocation(e.latlng.lat, e.latlng.lng, true);
      });
    }

    function useCurrentLocation() {
      const btn = document.getElementById('useCurrentLocationBtn');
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
          if (reportMap && reportMarker) {
            reportMap.setView([lat, lng], 17);
            reportMarker.setLatLng([lat, lng]);
          }
          updatePinnedLocation(lat, lng, true);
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

    function syncSubChipSelection(container) {
      const chips = container.querySelectorAll('.sub-option-chip');
      chips.forEach(chip => {
        const r = chip.querySelector('input[type="radio"]');
        if (r && r.checked) {
          chip.classList.add('is-selected');
        } else {
          chip.classList.remove('is-selected');
        }
      });
    }

    function handleCategoryChange(categoryName) {
      const popupBox = document.getElementById('specifyPopupBox');
      const popupTitle = document.getElementById('specifyPopupTitle');
      const subContainer = document.getElementById('subOptionsContainer');
      const customWrapper = document.getElementById('customSpecifyWrapper');
      const customInput = document.getElementById('specificOtherInput');
      const blotterBox = document.getElementById('blotterExtraBox');

      const config = categorySubOptions[categoryName];
      if (!config) {
        popupBox.style.display = 'none';
        blotterBox.style.display = 'none';
        return;
      }

      if (categoryName === 'Blotter') {
        blotterBox.style.display = 'block';
      } else {
        blotterBox.style.display = 'none';
        document.querySelectorAll('#blotterExtraBox .field-error-msg').forEach(el => {
          el.style.display = 'none';
        });
        document.querySelectorAll('#blotterExtraBox .form-control').forEach(el => {
          el.classList.remove('input-invalid');
        });
      }

      popupBox.style.display = 'block';
      popupTitle.textContent = config.prompt;
      subContainer.innerHTML = '';
      customInput.value = '';

      if (categoryName === "Other" || config.options.length === 0) {
        subContainer.style.display = 'none';
        customWrapper.style.display = 'block';
        customInput.required = true;
        setSeverityLevel(config.defaultSeverity || 'Low', categoryName);
        customInput.focus();
      } else {
        subContainer.style.display = 'flex';
        customWrapper.style.display = 'none';
        customInput.required = false;

        config.options.forEach((optItem, idx) => {
          const optText = optItem.label;
          const optSeverity = optItem.severity || 'Low';

          const label = document.createElement('label');
          label.className = 'sub-option-chip';

          const radio = document.createElement('input');
          radio.type = 'radio';
          radio.name = 'specific_option';
          radio.value = optText;
          if (idx === 0) {
            radio.checked = true;
            setSeverityLevel(optSeverity, optText);
          }

          radio.addEventListener('change', () => {
            syncSubChipSelection(subContainer);
            setSeverityLevel(optSeverity, optText);
            if (optText === 'Other (Specify)') {
              customWrapper.style.display = 'block';
              customInput.required = true;
              customInput.focus();
            } else {
              customWrapper.style.display = 'none';
              customInput.required = false;
              customInput.value = '';
            }
          });

          const span = document.createElement('span');
          span.textContent = optText;

          label.appendChild(radio);
          label.appendChild(span);
          subContainer.appendChild(label);
        });

        syncSubChipSelection(subContainer);
      }
    }

    document.addEventListener('DOMContentLoaded', () => {
      initReportMap();

      const radios = document.querySelectorAll('input[name="category"]');
      radios.forEach(radio => {
        radio.addEventListener('change', () => {
          if (radio.checked) {
            handleCategoryChange(radio.value);
          }
        });
      });

      const complainantNameEl = document.getElementById('blotterComplainantNameInput');
      if (complainantNameEl) {
        ['input', 'blur'].forEach(ev => {
          complainantNameEl.addEventListener(ev, () => {
            validateNameField('blotterComplainantNameInput', 'errComplainantName', { requiredWhenBlotter: true });
          });
        });
      }

      const contactNumEl = document.getElementById('blotterContactNumberInput');
      if (contactNumEl) {
        ['input', 'blur'].forEach(ev => {
          contactNumEl.addEventListener(ev, validateContactNumberField);
        });
      }

      const contactMethodEl = document.getElementById('blotterMessageMethodSelect');
      if (contactMethodEl) {
        ['change', 'blur'].forEach(ev => {
          contactMethodEl.addEventListener(ev, validateContactMethodField);
        });
      }

      const respondentEl = document.getElementById('blotterRespondentInput');
      if (respondentEl) {
        ['input', 'blur'].forEach(ev => {
          respondentEl.addEventListener(ev, () => {
            validateNameField('blotterRespondentInput', 'errRespondentName', { requiredWhenBlotter: true });
          });
        });
      }

      const witnessesEl = document.getElementById('blotterWitnessesInput');
      if (witnessesEl) {
        ['input', 'blur'].forEach(ev => {
          witnessesEl.addEventListener(ev, () => {
            validateNameField('blotterWitnessesInput', 'errWitnessesName', { requiredWhenBlotter: false });
          });
        });
      }

      const formEl = document.getElementById('incidentReportForm');
      if (formEl) {
        formEl.addEventListener('submit', (e) => {
          if (!runAllBlotterValidations(true)) {
            e.preventDefault();
          }
        });
      }
    });
  </script>

</body>
</html>