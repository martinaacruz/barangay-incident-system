<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];
$incident_id = $_GET['id'] ?? 0;

if (isset($_POST['cancel_report'])) {
    $check_stmt = $conn->prepare("SELECT status FROM incidents WHERE incident_id = ? AND user_id = ?");
    $check_stmt->bind_param("ii", $incident_id, $user_id);
    $check_stmt->execute();
    $res = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();

    if ($res && strtolower($res['status']) === 'pending') {
        $up_stmt = $conn->prepare("UPDATE incidents SET status = 'cancelled' WHERE incident_id = ? AND user_id = ?");
        $up_stmt->bind_param("ii", $incident_id, $user_id);
        $up_stmt->execute();
        $up_stmt->close();
        header("Location: view_report.php?id=$incident_id");
        exit;
    }
}

$stmt = $conn->prepare("SELECT * FROM incidents WHERE incident_id = ? AND user_id = ?");
$stmt->bind_param("ii", $incident_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
$report = $result->fetch_assoc();
$stmt->close();

if (!$report) {
    echo "Report not found or unauthorized access.";
    exit;
}

$is_emerg = (isset($report['is_emergency']) && $report['is_emergency'] == 1) || (strpos($report['description'], 'EMERGENCY') !== false);

$desc_raw = $report['description'] ?? '';
$main_desc = $desc_raw;
$inside_val = 'Yes';
$time_val = $report['created_at'];

$clean_location = $report['location'] ?? '';
if (strpos($clean_location, 'Location:') !== false) {
    $clean_location = trim(str_replace('Location:', '', $clean_location));
}
if (strpos($clean_location, '(Inside:') !== false) {
    $clean_location = preg_replace('/\s*\(Inside:.*?\)/', '', $clean_location);
}

if (strpos($desc_raw, 'Inside Barangay:') !== false) {
    $parts = explode('|', $desc_raw);
    foreach ($parts as $p) {
        $p = trim($p);
        if (strpos($p, 'Desc:') === 0) {
            $main_desc = trim(str_replace('Desc:', '', $p));
        } elseif (strpos($p, 'Inside Barangay:') === 0) {
            $inside_val = trim(str_replace('Inside Barangay:', '', $p));
        } elseif (strpos($p, 'Incident Time:') === 0) {
            $time_val = trim(str_replace('Incident Time:', '', $p));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Report Details - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_dashboard_style.css">
  <style>
    .btn-back {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #ffffff;
      color: #16325c;
      border: 1px solid #cbd5e0;
      padding: 8px 14px;
      border-radius: 6px;
      text-decoration: none;
      font-weight: bold;
      font-size: 13px;
      margin-bottom: 20px;
      box-shadow: 0 1px 2px rgba(0,0,0,0.05);
      transition: background 0.2s;
    }
    .btn-back:hover {
      background: #f7fafc;
      border-color: #a0aec0;
    }

    .view-emergency-badge {
      background-color: #c53030;
      color: white;
      padding: 4px 10px;
      font-size: 12px;
      border-radius: 4px;
      font-weight: bold;
      margin-left: 10px;
      vertical-align: middle;
      display: inline-block;
    }

    .evidence-thumbnail {
      max-width: 100%;
      border-radius: 6px;
      max-height: 200px;
      object-fit: cover;
      cursor: pointer;
      transition: opacity 0.2s;
    }
    .evidence-thumbnail:hover {
      opacity: 0.9;
    }

    .image-modal {
      display: none;
      position: fixed;
      z-index: 9999;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.8);
      justify-content: center;
      align-items: center;
      padding: 20px;
    }
    .image-modal-content {
      max-width: 90%;
      max-height: 90vh;
      border-radius: 8px;
      box-shadow: 0 5px 15px rgba(0,0,0,0.5);
      object-fit: contain;
    }
    .image-modal-close {
      position: absolute;
      top: 20px;
      right: 30px;
      color: #ffffff;
      font-size: 35px;
      font-weight: bold;
      cursor: pointer;
    }
    .image-modal-close:hover {
      color: #cbd5e0;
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

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="form-page-wrapper">
        
        <div>
          <a href="my_reports.php" class="btn-back">
            &larr; Back to My Reports
          </a>
        </div>

        <div class="content-header" style="display: flex; justify-content: space-between; align-items: center;">
          <h1>
            REF-<?php echo str_pad($report['incident_id'], 4, '0', STR_PAD_LEFT); ?> &bull; <?php echo htmlspecialchars($report['category']); ?>
            <?php if ($is_emerg): ?>
              <span class="view-emergency-badge">EMERGENCY REPORT</span>
            <?php endif; ?>
          </h1>
          <span class="status-badge <?php echo ($report['status'] == 'resolved' ? 'status-resolved' : ($report['status'] == 'in_progress' ? 'status-responding' : 'status-review')); ?>">
            <?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?>
          </span>
        </div>

        <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px;">
          <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="card">
              <h3 style="margin-bottom: 20px;">Progress</h3>
              <div style="display: flex; flex-direction: column; gap: 20px; position: relative;">
                <div style="display: flex; align-items: flex-start; gap: 15px;">
                  <div style="width: 16px; height: 16px; background: #16325c; border-radius: 50%; margin-top: 3px;"></div>
                  <div>
                    <strong>Submitted</strong>
                    <div style="font-size: 12px; color: #718096;"><?php echo htmlspecialchars($report['created_at']); ?></div>
                  </div>
                </div>
                <div style="display: flex; align-items: flex-start; gap: 15px;">
                  <div style="width: 16px; height: 16px; background: <?php echo ($report['status'] != 'pending' ? '#16325c' : '#cbd5e0'); ?>; border-radius: 50%; margin-top: 3px;"></div>
                  <div>
                    <strong>Received by barangay</strong>
                    <div style="font-size: 12px; color: #718096;">Processed by staff</div>
                  </div>
                </div>
                <div style="display: flex; align-items: flex-start; gap: 15px;">
                  <div style="width: 16px; height: 16px; background: <?php echo ($report['status'] == 'resolved' || $report['status'] == 'in_progress' ? '#16325c' : '#cbd5e0'); ?>; border-radius: 50%; margin-top: 3px;"></div>
                  <div>
                    <strong>Status Update</strong>
                    <div style="font-size: 12px; color: #718096;"><?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="card">
              <h3 style="margin-bottom: 15px;">Your report details</h3>
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; font-size: 14px; color: #2d3748;">
                <div><strong>Incident Type:</strong> <?php echo htmlspecialchars($report['category']); ?></div>
                <div><strong>Date & Time:</strong> <?php echo htmlspecialchars($time_val); ?></div>
                <div><strong>Happened inside Barangay 1-D:</strong> <?php echo htmlspecialchars($inside_val); ?></div>
                <div><strong>Location:</strong> <?php echo htmlspecialchars($clean_location); ?></div>
              </div>
              <div style="margin-top: 15px; font-size: 14px; color: #2d3748;">
                <strong>Description:</strong> 
                <p style="margin-top: 5px; color: #4a5568; background: #f7fafc; padding: 10px; border-radius: 6px;"><?php echo htmlspecialchars($main_desc); ?></p>
              </div>
            </div>
          </div>

          <div style="display: flex; flex-direction: column; gap: 20px;">
            <div class="card">
              <h3 style="margin-bottom: 10px;">Staff remarks</h3>
              <p style="font-size: 13px; color: #4a5568;">No remarks from the staff yet. Please stay safe.</p>
            </div>

            <?php if (!empty($report['ambulance_status'])): ?>
              <div class="card">
                <h3 style="margin-bottom: 10px;">Ambulance</h3>
                <p style="font-size: 13px; color: #4a5568;">Status: <strong><?php echo ucfirst($report['ambulance_status']); ?></strong></p>
              </div>
            <?php endif; ?>

            <?php if (strtolower($report['status']) === 'pending'): ?>
              <div class="card" style="border-color: #feb2b2; background: #fff5f5;">
                <h3 style="margin-bottom: 10px; color: #c53030;">Cancel report</h3>
                <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this report?');">
                  <button type="submit" name="cancel_report" style="width: 100%; background: #c53030; color: white; border: none; padding: 10px; border-radius: 6px; font-weight: bold; cursor: pointer;">Cancel report</button>
                </form>
                <div style="font-size: 11px; color: #718096; margin-top: 8px; text-align: center;">Only possible while Pending.</div>
              </div>
            <?php endif; ?>

            <div class="card">
              <h3 style="margin-bottom: 10px;">Photo / Video Evidence</h3>
              <?php if (!empty($report['photo']) && file_exists('uploads/' . $report['photo'])): ?>
                <?php 
                  $file_ext = strtolower(pathinfo($report['photo'], PATHINFO_EXTENSION));
                  $video_exts = ['mp4', 'mov', 'avi', 'webm'];
                ?>
                <div style="text-align: center;">
                  <?php if (in_array($file_ext, $video_exts)): ?>
                    <video width="100%" controls style="border-radius: 6px; max-height: 220px; background: #000;">
                      <source src="uploads/<?php echo htmlspecialchars($report['photo']); ?>" type="video/<?php echo $file_ext; ?>">
                      Your browser does not support the video tag.
                    </video>
                  <?php else: ?>
                    <img src="uploads/<?php echo htmlspecialchars($report['photo']); ?>" alt="Evidence" class="evidence-thumbnail" onclick="openImageModal(this.src)">
                    <div style="font-size: 11px; color: #718096; margin-top: 5px;">Click image to view full size</div>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <div style="font-size: 13px; color: #718096; text-align: center; padding: 15px; border: 2px dashed #cbd5e0; border-radius: 6px; background: #f7fafc;">
                  No photo or video attached.
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>

      </div>
    </main>
  </div>

  <div id="imageModal" class="image-modal" onclick="closeImageModal()">
    <span class="image-modal-close" onclick="closeImageModal()">&times;</span>
    <img class="image-modal-content" id="modalImage">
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

    function openImageModal(src) {
      const modal = document.getElementById('imageModal');
      const modalImg = document.getElementById('modalImage');
      modal.style.display = 'flex';
      modalImg.src = src;
    }

    function closeImageModal() {
      const modal = document.getElementById('imageModal');
      modal.style.display = 'none';
    }
  </script>

</body>
</html>