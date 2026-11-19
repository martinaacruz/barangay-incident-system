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

$staff_remark = '';
$rem_stmt = $conn->prepare("SELECT remarks FROM status_logs WHERE incident_id = ? AND remarks IS NOT NULL AND TRIM(remarks) != '' AND LOWER(TRIM(remarks)) != 'report submitted' ORDER BY log_id DESC LIMIT 1");
if ($rem_stmt) {
    $rem_stmt->bind_param("i", $incident_id);
    $rem_stmt->execute();
    $rem_res = $rem_stmt->get_result();
    if ($rem_row = $rem_res->fetch_assoc()) {
        $staff_remark = trim((string)$rem_row['remarks']);
    }
    $rem_stmt->close();
}

$report_priority = trim((string)($report['priority'] ?? ''));
if ($report_priority === '') {
    $report_priority = 'Low';
}

$is_emerg = (isset($report['is_emergency']) && (int)$report['is_emergency'] === 1) || (strpos((string)($report['description'] ?? ''), 'EMERGENCY') !== false);

$desc_raw = $report['description'] ?? '';
$main_desc = $desc_raw;
$specific_type = 'N/A';
$inside_val = $report['inside_malagasang'] ?? 'Yes';
$incident_occurred_at = !empty($report['date_time']) ? $report['date_time'] : ($report['created_at'] ?? '');

$blotter_info = [
    'complainant' => '',
    'email' => '',
    'contact_number' => '',
    'how_to_contact' => '',
    'respondent' => '',
    'witnesses' => '',
    'visit_plan' => ''
];

$clean_location = $report['location'] ?? '';
if (strpos($clean_location, 'Location:') !== false) {
    $clean_location = trim(str_replace('Location:', '', $clean_location));
}
if (strpos($clean_location, '(Inside:') !== false) {
    $clean_location = preg_replace('/\s*\(Inside:.*?\)/', '', $clean_location);
}

$raw_segments = explode('|', $desc_raw);
$narrative_segments = [];
$has_blotter_meta = false;

foreach ($raw_segments as $seg) {
    $part = trim($seg);
    if ($part === '') {
        continue;
    }

    if (strpos($part, 'Inside Barangay:') === 0) {
        $inside_val = trim(substr($part, strlen('Inside Barangay:')));
        continue;
    }
    if (strpos($part, 'Incident Time:') === 0) {
        $incident_occurred_at = trim(substr($part, strlen('Incident Time:')));
        continue;
    }
    if (strpos($part, 'Specific Type:') === 0) {
        $specific_type = trim(substr($part, strlen('Specific Type:')));
        continue;
    }
    if (strpos($part, 'Desc:') === 0) {
        $narrative_segments[] = trim(substr($part, strlen('Desc:')));
        continue;
    }
    if (strpos($part, 'Complainant:') === 0) {
        $blotter_info['complainant'] = trim(substr($part, strlen('Complainant:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'Email Address:') === 0) {
        $blotter_info['email'] = trim(substr($part, strlen('Email Address:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'Contact Number:') === 0) {
        $blotter_info['contact_number'] = trim(substr($part, strlen('Contact Number:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'How to Contact:') === 0) {
        $blotter_info['how_to_contact'] = trim(substr($part, strlen('How to Contact:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'Person to Blotter:') === 0) {
        $blotter_info['respondent'] = trim(substr($part, strlen('Person to Blotter:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'Witnesses:') === 0) {
        $blotter_info['witnesses'] = trim(substr($part, strlen('Witnesses:')));
        $has_blotter_meta = true;
        continue;
    }
    if (strpos($part, 'Barangay Visit Plan:') === 0) {
        $blotter_info['visit_plan'] = trim(substr($part, strlen('Barangay Visit Plan:')));
        $has_blotter_meta = true;
        continue;
    }

    $narrative_segments[] = $part;
}

$main_desc = implode(' ', $narrative_segments);
$is_blotter_report = (strtolower(trim((string)($report['category'] ?? ''))) === 'blotter') || $has_blotter_meta;

function view_priority_badge_style($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical' || $p === 'high') {
        return "background:#fed7d7; color:#9b2c2c;";
    }
    if ($p === 'urgent' || $p === 'moderate') {
        return "background:#feebc8; color:#9c4221;";
    }
    return "background:#edf2f7; color:#2d3748;";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Report Details - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
  <style>
    .detail-page-shell {
      max-width: 1080px;
      margin: 0 auto;
      line-height: 1.55;
    }
    .btn-back {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #ffffff;
      color: #16325c;
      border: 1px solid #cbd5e0;
      padding: 8px 16px;
      border-radius: 6px;
      text-decoration: none;
      font-weight: 600;
      font-size: 13px;
      margin-bottom: 18px;
      box-shadow: 0 1px 2px rgba(0,0,0,0.04);
      transition: background 0.2s, border-color 0.2s;
    }
    .btn-back:hover {
      background: #f8fafc;
      border-color: #a0aec0;
    }
    .detail-header-bar {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 12px;
      margin-bottom: 22px;
    }
    .detail-header-bar h1 {
      font-size: 22px;
      color: #16325c;
      margin: 0;
      display: flex;
      align-items: center;
      flex-wrap: wrap;
      gap: 10px;
    }
    .view-emergency-badge {
      background-color: #c53030;
      color: #ffffff;
      padding: 4px 10px;
      font-size: 11px;
      letter-spacing: 0.4px;
      border-radius: 4px;
      font-weight: 700;
      display: inline-block;
    }
    .priority-badge {
      display: inline-block;
      font-size: 12px;
      font-weight: 700;
      padding: 5px 12px;
      border-radius: 6px;
      white-space: nowrap;
    }
    .report-layout-grid {
      display: grid;
      grid-template-columns: minmax(0, 1.85fr) minmax(270px, 1fr);
      gap: 22px;
      align-items: start;
    }
    @media (max-width: 900px) {
      .report-layout-grid {
        grid-template-columns: 1fr;
      }
    }
    .left-stack,
    .right-stack {
      display: flex;
      flex-direction: column;
      gap: 20px;
      min-width: 0;
    }
    .clean-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      padding: 22px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }
    .clean-card-title {
      font-size: 15px;
      font-weight: 700;
      color: #16325c;
      margin: 0 0 18px 0;
      padding-bottom: 10px;
      border-bottom: 1px solid #edf2f7;
    }
    .blotter-summary-card {
      background: #fff5f5;
      border: 1px solid #feb2b2;
    }
    .blotter-summary-title {
      color: #9b2c2c;
      border-bottom-color: #fed7d7;
    }
    .blotter-info-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13px;
      background: #ffffff;
      border-radius: 6px;
      overflow: hidden;
      border: 1px solid #fed7d7;
    }
    .blotter-info-table th {
      width: 42%;
      text-align: left;
      padding: 10px 12px;
      background: #fffafa;
      color: #742a2a;
      font-weight: 700;
      border-bottom: 1px solid #fed7d7;
      vertical-align: top;
    }
    .blotter-info-table td {
      padding: 10px 12px;
      color: #1a202c;
      border-bottom: 1px solid #fed7d7;
      vertical-align: top;
      overflow-wrap: anywhere;
      word-break: break-word;
    }
    .blotter-info-table tr:last-child th,
    .blotter-info-table tr:last-child td {
      border-bottom: none;
    }
    .progress-list {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }
    .progress-step {
      display: flex;
      align-items: flex-start;
      gap: 14px;
    }
    .progress-dot {
      width: 13px;
      height: 13px;
      border-radius: 50%;
      margin-top: 5px;
      flex-shrink: 0;
    }
    .progress-step strong {
      display: block;
      font-size: 14px;
      color: #1a202c;
    }
    .progress-step span {
      display: block;
      font-size: 12px;
      color: #718096;
      margin-top: 2px;
    }
    .details-meta-grid {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 16px 20px;
    }
    @media (max-width: 600px) {
      .details-meta-grid {
        grid-template-columns: 1fr;
      }
    }
    .meta-item {
      background: #fcfbf7;
      border: 1px solid #f0eee3;
      border-radius: 6px;
      padding: 12px 14px;
      min-width: 0;
    }
    .meta-item-full {
      grid-column: 1 / -1;
    }
    .meta-label {
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.4px;
      color: #718096;
      margin-bottom: 5px;
    }
    .meta-value {
      font-size: 14px;
      font-weight: 600;
      color: #1a202c;
      overflow-wrap: anywhere;
      word-break: break-word;
    }
    .meta-value-badge {
      margin-top: 2px;
    }
    .desc-box-wrap {
      margin-top: 16px;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      padding: 14px 16px;
    }
    .desc-box-text {
      margin: 6px 0 0 0;
      font-size: 14px;
      color: #2d3748;
      white-space: pre-line;
      overflow-wrap: anywhere;
    }
    .evidence-thumbnail {
      max-width: 100%;
      border-radius: 6px;
      max-height: 210px;
      object-fit: cover;
      cursor: pointer;
      transition: opacity 0.2s;
    }
    .evidence-thumbnail:hover {
      opacity: 0.92;
    }
    .image-modal {
      display: none;
      position: fixed;
      z-index: 9999;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0, 0, 0, 0.82);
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
      <div class="form-page-wrapper detail-page-shell">

        <div>
          <a href="my_reports.php" class="btn-back">
            &larr; Back to My Reports
          </a>
        </div>

        <div class="detail-header-bar">
          <h1>
            <span>REF-<?php echo str_pad($report['incident_id'], 4, '0', STR_PAD_LEFT); ?> &bull; <?php echo htmlspecialchars($report['category']); ?></span>
            <?php if ($is_emerg): ?>
              <span class="view-emergency-badge">EMERGENCY REPORT</span>
            <?php endif; ?>
          </h1>
          <span class="status-badge <?php echo ($report['status'] == 'resolved' ? 'status-resolved' : ($report['status'] == 'in_progress' ? 'status-responding' : 'status-review')); ?>">
            <?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?>
          </span>
        </div>

        <div class="report-layout-grid">
          <div class="left-stack">
            <div class="clean-card">
              <h3 class="clean-card-title">Progress</h3>
              <div class="progress-list">
                <div class="progress-step">
                  <div class="progress-dot" style="background: #16325c;"></div>
                  <div>
                    <strong>Submitted</strong>
                    <span><?php echo htmlspecialchars($report['created_at']); ?></span>
                  </div>
                </div>
                <div class="progress-step">
                  <div class="progress-dot" style="background: <?php echo ($report['status'] != 'pending' ? '#16325c' : '#cbd5e0'); ?>;"></div>
                  <div>
                    <strong>Received by barangay</strong>
                    <span>Processed by staff</span>
                  </div>
                </div>
                <div class="progress-step">
                  <div class="progress-dot" style="background: <?php echo ($report['status'] == 'resolved' || $report['status'] == 'in_progress' ? '#16325c' : '#cbd5e0'); ?>;"></div>
                  <div>
                    <strong>Status Update</strong>
                    <span><?php echo ucfirst(str_replace('_', ' ', $report['status'])); ?></span>
                  </div>
                </div>
              </div>
            </div>

            <div class="clean-card">
              <h3 class="clean-card-title">Your report details</h3>
              <div class="details-meta-grid">
                <div class="meta-item">
                  <div class="meta-label">Incident Type</div>
                  <div class="meta-value"><?php echo htmlspecialchars($report['category']); ?></div>
                </div>
                <div class="meta-item">
                  <div class="meta-label">Specific Type</div>
                  <div class="meta-value"><?php echo htmlspecialchars($specific_type); ?></div>
                </div>
                <div class="meta-item">
                  <div class="meta-label">Inside Barangay 1-D</div>
                  <div class="meta-value"><?php echo htmlspecialchars($inside_val); ?></div>
                </div>
                <div class="meta-item">
                  <div class="meta-label">Priority Level</div>
                  <div class="meta-value-badge">
                    <span class="priority-badge" style="<?php echo view_priority_badge_style($report_priority); ?>"><?php echo htmlspecialchars($report_priority); ?></span>
                  </div>
                </div>
                <div class="meta-item">
                  <div class="meta-label">Happened On</div>
                  <div class="meta-value"><?php echo htmlspecialchars($incident_occurred_at); ?></div>
                </div>
                <div class="meta-item">
                  <div class="meta-label">Submitted On</div>
                  <div class="meta-value"><?php echo htmlspecialchars($report['created_at']); ?></div>
                </div>
                <div class="meta-item meta-item-full">
                  <div class="meta-label">Location</div>
                  <div class="meta-value"><?php echo htmlspecialchars($clean_location); ?></div>
                </div>
              </div>

              <div class="desc-box-wrap">
                <div class="meta-label">Description</div>
                <p class="desc-box-text"><?php echo htmlspecialchars($main_desc); ?></p>
              </div>
            </div>
          </div>

          <div class="right-stack">
            <div class="clean-card">
              <h3 class="clean-card-title">Staff remarks</h3>
              <?php if ($staff_remark !== ''): ?>
                <p style="font-size: 13px; color: #2d3748; background: #f8fafc; padding: 12px; border-radius: 6px; margin: 0; overflow-wrap: anywhere;"><?php echo htmlspecialchars($staff_remark); ?></p>
              <?php else: ?>
                <p style="font-size: 13px; color: #4a5568; margin: 0;">No remarks from the staff yet. Please stay safe.</p>
              <?php endif; ?>
            </div>

            <?php if (!empty($report['ambulance_status'])): ?>
              <div class="clean-card">
                <h3 class="clean-card-title">Ambulance</h3>
                <p style="font-size: 13px; color: #4a5568; margin: 0;">Status: <strong><?php echo ucfirst($report['ambulance_status']); ?></strong></p>
              </div>
            <?php endif; ?>

            <?php if (strtolower($report['status']) === 'pending'): ?>
              <div class="clean-card" style="border-color: #feb2b2; background: #fff5f5;">
                <h3 class="clean-card-title" style="color: #c53030; border-bottom-color: #fed7d7;">Cancel report</h3>
                <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this report?');">
                  <button type="submit" name="cancel_report" style="width: 100%; background: #c53030; color: white; border: none; padding: 10px 14px; border-radius: 6px; font-weight: 700; font-size: 13px; cursor: pointer;">Cancel report</button>
                </form>
                <div style="font-size: 11px; color: #718096; margin-top: 8px; text-align: center;">Only possible while Pending.</div>
              </div>
            <?php endif; ?>

            <div class="clean-card">
              <h3 class="clean-card-title">Photo / Video Evidence</h3>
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
                    <div style="font-size: 11px; color: #718096; margin-top: 6px;">Click image to view full size</div>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <div style="font-size: 13px; color: #718096; text-align: center; padding: 16px; border: 1.5px dashed #cbd5e0; border-radius: 6px; background: #f8fafc;">
                  No photo or video attached.
                </div>
              <?php endif; ?>
            </div>

            <?php if ($is_blotter_report): ?>
              <div class="clean-card blotter-summary-card">
                <h3 class="clean-card-title blotter-summary-title">Blotter Details</h3>
                <table class="blotter-info-table">
                  <tr>
                    <th>Complainant Name</th>
                    <td><?php echo htmlspecialchars($blotter_info['complainant'] !== '' ? $blotter_info['complainant'] : 'Not provided'); ?></td>
                  </tr>
                  <tr>
                    <th>Email Address</th>
                    <td><?php echo htmlspecialchars($blotter_info['email'] !== '' ? $blotter_info['email'] : 'Not provided'); ?></td>
                  </tr>
                  <tr>
                    <th>Contact Info</th>
                    <td>
                      <?php
                        $contact_display = $blotter_info['contact_number'] !== '' ? $blotter_info['contact_number'] : 'Not provided';
                        if ($blotter_info['how_to_contact'] !== '') {
                            $contact_display .= ' (' . $blotter_info['how_to_contact'] . ')';
                        }
                        echo htmlspecialchars($contact_display);
                      ?>
                    </td>
                  </tr>
                  <tr>
                    <th>Person to Blotter</th>
                    <td><?php echo htmlspecialchars($blotter_info['respondent'] !== '' ? $blotter_info['respondent'] : 'Not specified'); ?></td>
                  </tr>
                  <tr>
                    <th>Witness</th>
                    <td><?php echo htmlspecialchars($blotter_info['witnesses'] !== '' ? $blotter_info['witnesses'] : 'None listed'); ?></td>
                  </tr>
                  <?php if ($blotter_info['visit_plan'] !== ''): ?>
                    <tr>
                      <th>Barangay Visit Plan</th>
                      <td><?php echo htmlspecialchars($blotter_info['visit_plan']); ?></td>
                    </tr>
                  <?php endif; ?>
                </table>
              </div>
            <?php endif; ?>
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