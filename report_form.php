<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $specific_option = trim($_POST['specific_option'] ?? '');
    $specific_other = trim($_POST['specific_other'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $date_time = $_POST['date_time'] ?? date('Y-m-d H:i:s');
    $priority = trim($_POST['priority'] ?? 'Minor');
    $allowed_priorities = ['Minor', 'Urgent', 'Critical'];
    if (!in_array($priority, $allowed_priorities, true)) {
        $priority = 'Minor';
    }
    $location = trim($_POST['location'] ?? '');
    $inside_malagasang = $_POST['inside_malagasang'] ?? 'Yes';
    $is_emergency = 0;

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

    $photo = '';
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Report Incident - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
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
    .category-btn-label {
      display: block;
      border: 1px solid #cbd5e0;
      border-radius: 6px;
      padding: 10px;
      text-align: center;
      font-size: 13px;
      font-weight: bold;
      color: #4a5568;
      cursor: pointer;
      background: #f7fafc;
      transition: all 0.2s;
    }
    .category-radio {
      display: none;
    }
    .category-radio:checked + .category-btn-label {
      background: #16325c;
      color: white;
      border-color: #16325c;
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
      margin-bottom: 8px;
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
    .sub-option-chip input[type="radio"] {
      margin: 0;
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
            <p style="font-size: 13px; color: #718096; margin: 0;">Minor emergency / barangay incidents only. Step 1-Type • Step 2-Details • Step 3-Location • Step 4-Review.</p>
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

          <form method="POST" enctype="multipart/form-data">
            
            <div class="form-section-card">
              <div class="form-section-title">1. What happened?</div>
              <div class="category-grid">
                <div>
                  <input type="radio" id="cat_injury" name="category" value="Injury" class="category-radio" required>
                  <label for="cat_injury" class="category-btn-label">Injury</label>
                </div>
                <div>
                  <input type="radio" id="cat_stray_animal" name="category" value="Stray Animal" class="category-radio">
                  <label for="cat_stray_animal" class="category-btn-label">Stray Animal</label>
                </div>
                <div>
                  <input type="radio" id="cat_obstruction" name="category" value="Obstruction" class="category-radio">
                  <label for="cat_obstruction" class="category-btn-label">Obstruction</label>
                </div>
                <div>
                  <input type="radio" id="cat_flooding" name="category" value="Flooding" class="category-radio">
                  <label for="cat_flooding" class="category-btn-label">Flooding</label>
                </div>
                <div>
                  <input type="radio" id="cat_noise" name="category" value="Noise" class="category-radio">
                  <label for="cat_noise" class="category-btn-label">Noise</label>
                </div>
                <div>
                  <input type="radio" id="cat_theft" name="category" value="Theft" class="category-radio">
                  <label for="cat_theft" class="category-btn-label">Theft</label>
                </div>
                <div>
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
            </div>

            <div class="form-section-card">
              <div class="form-section-title">2. Details</div>
              
              <div class="form-group">
                <label>Describe what happened</label>
                <textarea name="description" rows="4" class="form-control" placeholder="Type here, or tap the microphone to speak..." required></textarea>
              </div>

              <div class="details-aligned-row">
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Date and time</label>
                  <input type="datetime-local" name="date_time" class="form-control" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Photo or video (optional)</label>
                  <input type="file" name="photo" class="form-control" style="padding: 7px;">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Severity level</label>
                  <div class="priority-options-group">
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="Minor" checked>
                      <span>Minor</span>
                    </label>
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="Urgent">
                      <span>Urgent</span>
                    </label>
                    <label class="priority-pill">
                      <input type="radio" name="priority" value="Critical">
                      <span>Critical</span>
                    </label>
                  </div>
                </div>
              </div>
            </div>

            <div class="form-section-card">
              <div class="form-section-title">3. Location</div>
              
              <div class="form-row">
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Purok / Street / Landmark</label>
                  <input type="text" name="location" class="form-control" placeholder="e.g. near the chapel" required>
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

  <script>
    const categorySubOptions = {
      "Injury": {
        prompt: "Specify the injury:",
        options: ["Small cut", "Scrape", "Sprain", "Minor bruise", "Other (Specify)"]
      },
      "Stray Animal": {
        prompt: "Specify the stray animal situation:",
        options: ["Aggressive animal", "Minor bite", "Stray animal roaming", "Other (Specify)"]
      },
      "Obstruction": {
        prompt: "Specify the obstruction:",
        options: ["Fallen branch", "Fallen tree", "Road obstruction", "Other (Specify)"]
      },
      "Flooding": {
        prompt: "Specify the flooding:",
        options: ["Small street flood", "Ankle-deep water", "Clogged drain", "Other (Specify)"]
      },
      "Noise": {
        prompt: "Specify the noise or issue:",
        options: ["Loud noise", "Neighbor dispute", "Public disturbance", "Other (Specify)"]
      },
      "Theft": {
        prompt: "Specify the incident:",
        options: ["Small theft", "Vandalism", "Damaged property", "Other (Specify)"]
      },
      "Other": {
        prompt: "Please specify what happened:",
        options: []
      }
    };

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

    function handleCategoryChange(categoryName) {
      const popupBox = document.getElementById('specifyPopupBox');
      const popupTitle = document.getElementById('specifyPopupTitle');
      const subContainer = document.getElementById('subOptionsContainer');
      const customWrapper = document.getElementById('customSpecifyWrapper');
      const customInput = document.getElementById('specificOtherInput');

      const config = categorySubOptions[categoryName];
      if (!config) {
        popupBox.style.display = 'none';
        return;
      }

      popupBox.style.display = 'block';
      popupTitle.textContent = config.prompt;
      subContainer.innerHTML = '';
      customInput.value = '';

      if (categoryName === "Other" || config.options.length === 0) {
        subContainer.style.display = 'none';
        customWrapper.style.display = 'block';
        customInput.required = true;
        customInput.focus();
      } else {
        subContainer.style.display = 'flex';
        customWrapper.style.display = 'none';
        customInput.required = false;

        config.options.forEach((optText, idx) => {
          const label = document.createElement('label');
          label.className = 'sub-option-chip';

          const radio = document.createElement('input');
          radio.type = 'radio';
          radio.name = 'specific_option';
          radio.value = optText;
          if (idx === 0) {
            radio.checked = true;
          }

          radio.addEventListener('change', () => {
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
      }
    }

    document.addEventListener('DOMContentLoaded', () => {
      const radios = document.querySelectorAll('input[name="category"]');
      radios.forEach(radio => {
        radio.addEventListener('change', () => {
          if (radio.checked) {
            handleCategoryChange(radio.value);
          }
        });
      });
    });
  </script>

</body>
</html>