<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = $_POST['category'] ?? '';
    $description = $_POST['description'] ?? '';
    $date_time = $_POST['date_time'] ?? date('Y-m-d H:i:s');
    $location = $_POST['location'] ?? '';
    $inside_malagasang = $_POST['inside_malagasang'] ?? 'Yes';
    $is_emergency = isset($_POST['is_emergency']) ? 1 : 0;
    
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

    if (!empty($category) && !empty($description) && !empty($location)) {
        $stmt = $conn->prepare("INSERT INTO incidents (user_id, category, description, date_time, location, inside_malagasang, is_emergency, photo, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        if ($stmt) {
            $stmt->bind_param("isssssis", $user_id, $category, $description, $date_time, $location, $inside_malagasang, $is_emergency, $photo);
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
  <link rel="stylesheet" href="resident_dashboard_style.css">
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
      grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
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
    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-bottom: 15px;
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
            <p style="font-size: 13px; color: #718096; margin: 0;">Step 1-Type • Step 2-Details • Step 3-Location • Step 4-Review. All shown here on one page.</p>
          </div>

          <?php if (!empty($success_msg)): ?>
            <div style="background: #c6f6d5; color: #22543d; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; font-size: 13px;">
              <?php echo $success_msg; ?> <a href="my_reports.php" style="color: #2b6cb0; text-decoration: underline;">View My Reports</a>
            </div>
          <?php endif; ?>

          <?php if (!empty($error_msg)): ?>
            <div style="background: #fed7d7; color: #742a2a; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-weight: bold; font-size: 13px;">
              <?php echo $error_msg; ?>
            </div>
          <?php endif; ?>

          <form method="POST" enctype="multipart/form-data">
            
            <div class="form-section-card">
              <div class="form-section-title">1. What happened?</div>
              <div class="category-grid">
                <div>
                  <input type="radio" id="cat_fire" name="category" value="Fire" class="category-radio" required>
                  <label for="cat_fire" class="category-btn-label">Fire</label>
                </div>
                <div>
                  <input type="radio" id="cat_medical" name="category" value="Medical" class="category-radio">
                  <label for="cat_medical" class="category-btn-label">Medical</label>
                </div>
                <div>
                  <input type="radio" id="cat_accident" name="category" value="Accident" class="category-radio">
                  <label for="cat_accident" class="category-btn-label">Accident</label>
                </div>
                <div>
                  <input type="radio" id="cat_theft" name="category" value="Theft" class="category-radio">
                  <label for="cat_theft" class="category-btn-label">Theft</label>
                </div>
                <div>
                  <input type="radio" id="cat_noise" name="category" value="Noise" class="category-radio">
                  <label for="cat_noise" class="category-btn-label">Noise</label>
                </div>
                <div>
                  <input type="radio" id="cat_other" name="category" value="Other" class="category-radio">
                  <label for="cat_other" class="category-btn-label">Other</label>
                </div>
              </div>
            </div>

            <div class="form-section-card">
              <div class="form-section-title">2. Details</div>
              
              <div class="form-group">
                <label>Describe what happened</label>
                <textarea name="description" rows="4" class="form-control" placeholder="Type here, or tap the microphone to speak..." required></textarea>
              </div>

              <div class="form-row">
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Date and time</label>
                  <input type="datetime-local" name="date_time" class="form-control" value="<?php echo date('Y-m-d\TH:i'); ?>" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                  <label>Photo or video (optional)</label>
                  <input type="file" name="photo" class="form-control" style="padding: 7px;">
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

              <div style="margin-top: 15px; display: flex; gap: 30px; align-items: center; font-size: 13px; flex-wrap: wrap;">
                <label style="cursor: pointer;"><input type="checkbox" name="anonymous"> Report anonymously</label>
                <label style="cursor: pointer; color: #c53030; font-weight: bold;"><input type="checkbox" name="is_emergency" value="1"> This is an EMERGENCY (asks you to confirm)</label>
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
  </script>

</body>
</html>