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

$report_visits = [];
$has_active_visit = false;
$v_stmt = $conn->prepare("SELECT * FROM visit_schedules WHERE incident_id = ? AND user_id = ? ORDER BY visit_date DESC, schedule_id DESC");
if ($v_stmt) {
    $v_stmt->bind_param("ii", $incident_id, $user_id);
    $v_stmt->execute();
    $v_res = $v_stmt->get_result();
    while ($v_row = $v_res->fetch_assoc()) {
        $report_visits[] = $v_row;
        $vst_check = strtolower(trim((string)($v_row['status'] ?? 'pending')));
        if (in_array($vst_check, ['pending', 'approved', 'rescheduled'], true)) {
            $has_active_visit = true;
        }
    }
    $v_stmt->close();
}

$report_priority = trim((string)($report['priority'] ?? ''));
if ($report_priority === '') {
    $report_priority = 'Low';
}

$is_emerg = (isset($report['is_emergency']) && (int)$report['is_emergency'] === 1)
    || (strtolower(trim((string)($report['category'] ?? ''))) === 'emergency')
    || (strpos((string)($report['description'] ?? ''), 'EMERGENCY') !== false);

$report_status_norm = strtolower(trim((string)($report['status'] ?? 'pending')));
$can_schedule_visit = !$is_emerg && !in_array($report_status_norm, ['resolved', 'cancelled', 'canceled'], true);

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

function view_priority_badge_class($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical' || $p === 'high') {
        return "priority-critical";
    }
    if ($p === 'urgent' || $p === 'moderate') {
        return "priority-urgent";
    }
    return "priority-minor";
}

function view_visit_badge_class(string $status): string {
    switch (strtolower(trim($status))) {
        case 'approved':
        case 'completed':
            return 'sched-badge-approved';
        case 'rescheduled':
            return 'sched-badge-rescheduled';
        case 'cancelled':
            return 'sched-badge-cancelled';
        default:
            return 'sched-badge-pending';
    }
}

function render_scheduled_appointment_card(array $visits, int $inc_id, bool $can_schedule, bool $is_emergency): void {
    ?>
    <div class="clean-card view-appointment-card" id="scheduled-visit-card">
      <div class="view-appointment-header">
        <h3 class="clean-card-title no-margin-bottom">Scheduled Visit Details</h3>
      </div>

      <?php if (empty($visits)): ?>
        <p class="view-appointment-empty">
          <?php if ($is_emergency): ?>
            Emergency reports are handled immediately and do not use scheduled barangay visits.
          <?php elseif ($can_schedule): ?>
            No barangay visit has been scheduled for this report yet. Click <strong>Schedule Visit</strong> beside Progress to book one.
          <?php else: ?>
            No barangay visit was scheduled for this report, and scheduling is unavailable for resolved or cancelled reports.
          <?php endif; ?>
        </p>
      <?php else: ?>
        <div class="view-appointment-list">
          <?php foreach ($visits as $v): ?>
            <?php
              $vst_raw = strtolower(trim((string)($v['status'] ?? 'pending')));
              $vst_label = ucfirst($vst_raw !== '' ? $vst_raw : 'pending');
            ?>
            <div class="view-appointment-item">
              <div class="view-appointment-top">
                <div>
                  <strong><?php echo htmlspecialchars((string)$v['visit_date']); ?></strong>
                  <span class="view-appointment-slot">&bull; <?php echo htmlspecialchars((string)$v['time_slot']); ?></span>
                </div>
                <span class="sched-badge <?php echo view_visit_badge_class($vst_raw); ?>">
                  <?php echo htmlspecialchars($vst_label); ?>
                </span>
              </div>

              <div class="view-appointment-meta">
                <div><strong>Reason:</strong> <?php echo htmlspecialchars((string)$v['visit_type']); ?></div>
                <div><strong>Attendees:</strong> <?php echo htmlspecialchars((string)($v['attendees_count'] ?? '1 person')); ?></div>
                <?php if (!empty($v['respondent_name'])): ?>
                  <div><strong>Other Party:</strong> <?php echo htmlspecialchars((string)$v['respondent_name']); ?></div>
                <?php endif; ?>
                <?php if (!empty($v['notes'])): ?>
                  <div><strong>Notes:</strong> <?php echo htmlspecialchars((string)$v['notes']); ?></div>
                <?php endif; ?>
                <?php if (!empty($v['staff_remarks'])): ?>
                  <div class="view-appointment-remarks"><strong>Staff Remarks:</strong> <?php echo htmlspecialchars((string)$v['staff_remarks']); ?></div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="view-appointment-footer">
          <a href="schedule_visit.php" class="schedule-ref-link">View all my scheduled visits &rarr;</a>
        </div>
      <?php endif; ?>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>View Report Details - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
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
        <li><a href="schedule_visit.php">Schedule Visit</a></li>
        <li><a href="my_reports.php" class="active">My Reports</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="form-page-wrapper detail-page-shell">

        <div class="detail-header-bar">
          <a href="my_reports.php" class="btn-back">
            &larr; Back to My Reports
          </a>
        </div>

        <div class="report-title-row">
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
              <div class="progress-card-header">
                <h3 class="clean-card-title no-margin-bottom">Progress</h3>
                <?php if ($can_schedule_visit): ?>
                  <?php if ($has_active_visit): ?>
                    <a href="schedule_visit.php" class="btn-schedule-visit-action">
                      View Schedule
                    </a>
                  <?php else: ?>
                    <a href="schedule_visit.php?incident_id=<?php echo (int)$report['incident_id']; ?>" class="btn-schedule-visit-action">
                      Schedule Visit
                    </a>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
              <div class="progress-list">
                <div class="progress-step">
                  <div class="progress-dot dot-active"></div>
                  <div>
                    <strong>Submitted</strong>
                    <span><?php echo htmlspecialchars($report['created_at']); ?></span>
                  </div>
                </div>
                <div class="progress-step">
                  <div class="progress-dot <?php echo ($report['status'] != 'pending' ? 'dot-active' : 'dot-inactive'); ?>"></div>
                  <div>
                    <strong>Received by barangay</strong>
                    <span>Processed by staff</span>
                  </div>
                </div>
                <div class="progress-step">
                  <div class="progress-dot <?php echo ($report['status'] == 'resolved' || $report['status'] == 'in_progress' ? 'dot-active' : 'dot-inactive'); ?>"></div>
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
                    <span class="priority-badge <?php echo view_priority_badge_class($report_priority); ?>"><?php echo htmlspecialchars($report_priority); ?></span>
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
                <p class="staff-remark-box"><?php echo htmlspecialchars($staff_remark); ?></p>
              <?php else: ?>
                <p class="staff-remark-empty">No remarks from the staff yet. Please stay safe.</p>
              <?php endif; ?>
            </div>

            <?php if (!empty($report['ambulance_status'])): ?>
              <div class="clean-card">
                <h3 class="clean-card-title">Ambulance</h3>
                <p class="ambulance-status-text">Status: <strong><?php echo ucfirst($report['ambulance_status']); ?></strong></p>
              </div>
            <?php endif; ?>

            <?php if (strtolower($report['status']) === 'pending'): ?>
              <div class="clean-card cancel-report-card">
                <h3 class="clean-card-title cancel-report-title">Cancel report</h3>
                <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this report?');">
                  <button type="submit" name="cancel_report" class="btn-cancel-report-action">Cancel report</button>
                </form>
                <div class="cancel-report-note">Only possible while Pending.</div>
              </div>
            <?php endif; ?>

            <div class="clean-card">
              <h3 class="clean-card-title">Photo / Video Evidence</h3>
              <?php if (!empty($report['photo']) && file_exists('uploads/' . $report['photo'])): ?>
                <?php 
                  $file_ext = strtolower(pathinfo($report['photo'], PATHINFO_EXTENSION));
                  $video_exts = ['mp4', 'mov', 'avi', 'webm'];
                ?>
                <div class="evidence-media-wrap">
                  <?php if (in_array($file_ext, $video_exts)): ?>
                    <video controls class="evidence-video">
                      <source src="uploads/<?php echo htmlspecialchars($report['photo']); ?>" type="video/<?php echo $file_ext; ?>">
                      Your browser does not support the video tag.
                    </video>
                  <?php else: ?>
                    <img src="uploads/<?php echo htmlspecialchars($report['photo']); ?>" alt="Evidence" class="evidence-thumbnail" onclick="openImageModal(this.src)">
                    <div class="evidence-caption">Click image to view full size</div>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <div class="evidence-empty-box">
                  No photo or video attached.
                </div>
              <?php endif; ?>
            </div>

            <?php if (!$is_blotter_report): ?>
              <?php render_scheduled_appointment_card($report_visits, (int)$report['incident_id'], $can_schedule_visit, $is_emerg); ?>
            <?php endif; ?>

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

              <?php render_scheduled_appointment_card($report_visits, (int)$report['incident_id'], $can_schedule_visit, $is_emerg); ?>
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