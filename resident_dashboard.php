<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];

$resolved_login_toasts = [];
if (!empty($_SESSION['resolved_login_toasts']) && is_array($_SESSION['resolved_login_toasts'])) {
    $resolved_login_toasts = $_SESSION['resolved_login_toasts'];
}
unset($_SESSION['resolved_login_toasts']);

function resident_priority_badge_style($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical') {
        return "background:#fed7d7; color:#9b2c2c;";
    }
    if ($p === 'urgent') {
        return "background:#feebc8; color:#9c4221;";
    }
    return "background:#edf2f7; color:#2d3748;";
}

$reports = [];
$stmt = $conn->prepare("SELECT incident_id, category, description, priority, location, status, created_at, is_emergency FROM incidents WHERE user_id = ? AND LOWER(TRIM(status)) != 'resolved' ORDER BY incident_id DESC LIMIT 5");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $reports[] = $row;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_style.css">
  <style>
    .emergency-badge {
      background-color: #c53030;
      color: white;
      padding: 2px 6px;
      font-size: 10px;
      border-radius: 4px;
      font-weight: bold;
      margin-left: 6px;
      display: inline-block;
      vertical-align: middle;
    }
    .priority-badge {
      display: inline-block;
      font-size: 11px;
      font-weight: bold;
      padding: 3px 8px;
      border-radius: 4px;
      white-space: nowrap;
    }
    .dashboard-custom-wrapper {
      max-width: 1240px;
      margin: 0 auto;
      padding: 8px 30px 20px 30px;
    }
    .dashboard-actions-grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 15px;
      margin-bottom: 20px;
    }
    @media (max-width: 768px) {
      .dashboard-actions-grid {
        grid-template-columns: 1fr;
      }
    }
    .dashboard-main-grid {
      display: grid;
      grid-template-columns: 2fr 1fr;
      gap: 20px;
    }
    @media (max-width: 992px) {
      .dashboard-main-grid {
        grid-template-columns: 1fr;
      }
    }
    .resolved-toast-container {
      position: fixed;
      bottom: 20px;
      right: 20px;
      z-index: 9999;
      display: flex;
      flex-direction: column;
      gap: 10px;
      max-width: 360px;
      width: calc(100% - 32px);
    }
    .resolved-toast-card {
      background-color: #198754;
      color: #ffffff;
      border-radius: 8px;
      padding: 14px 16px;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.18);
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      font-size: 14px;
      line-height: 1.45;
    }
    .resolved-toast-close {
      background: transparent;
      border: none;
      color: #ffffff;
      font-size: 18px;
      line-height: 1;
      cursor: pointer;
      padding: 0 2px;
      opacity: 0.9;
    }
    .resolved-toast-close:hover {
      opacity: 1;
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
        <li><a href="resident_dashboard.php" class="active">Dashboard</a></li>
        <li><a href="report_form.php">Report Incident</a></li>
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
      <div class="dashboard-custom-wrapper">
        <div class="content-header" style="margin-bottom: 15px;">
          <h1 style="margin-bottom: 4px;">Dashboard</h1>
          <p style="margin: 0;">Welcome back! Monitor your reports and community updates here.</p>
        </div>

        <div class="dashboard-actions-grid">
          <a href="report_form.php" style="background: #16325c; color: white; padding: 14px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">Report Incident</a>
          <a href="emergency_form.php" style="background: #c53030; color: white; padding: 14px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">Emergency Report</a>
          <a href="my_reports.php" style="background: #ffffff; color: #16325c; border: 1px solid #cbd5e0; padding: 14px 20px; border-radius: 6px; text-decoration: none; font-weight: bold; font-size: 14px; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">View My Reports</a>
        </div>

        <div class="dashboard-main-grid">
          
          <div class="card" style="margin-bottom: 0;">
            <h3 style="margin-bottom: 15px; color: #16325c; font-size: 18px;">Recent Reports</h3>
            <div class="table-responsive">
              <table class="reports-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                  <tr style="border-bottom: 2px solid #e2e8f0; color: #4a5568;">
                    <th style="padding: 10px;">Ref no.</th>
                    <th style="padding: 10px;">Type</th>
                    <th style="padding: 10px;">Date</th>
                    <th style="padding: 10px;">Priority</th>
                    <th style="padding: 10px;">Status</th>
                    <th style="padding: 10px; text-align: center;">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (!empty($reports)): ?>
                    <?php foreach ($reports as $row): ?>
                      <?php 
                        $status = strtolower(trim($row['status'] ?? 'pending'));
                        $badge_class = 'status-review';
                        $display_status = 'Pending';

                        if ($status == 'in_progress' || $status == 'in progress') {
                            $badge_class = 'status-responding';
                            $display_status = 'In Progress';
                        } elseif ($status == 'cancelled' || $status == 'canceled') {
                            $badge_class = 'status-cancelled';
                            $display_status = 'Cancelled';
                        }

                        $row_priority = trim((string)($row['priority'] ?? ''));
                        if ($row_priority === '') {
                            $row_priority = 'Minor';
                        }

                        $is_emerg = (isset($row['is_emergency']) && (int)$row['is_emergency'] === 1) || (strpos((string)($row['description'] ?? ''), 'EMERGENCY') !== false);
                      ?>
                      <tr style="border-bottom: 1px solid #e2e8f0;">
                        <td style="padding: 10px; font-weight: bold;">REF-<?php echo str_pad($row['incident_id'], 4, '0', STR_PAD_LEFT); ?></td>
                        <td style="padding: 10px;">
                          <?php echo htmlspecialchars($row['category']); ?>
                          <?php if ($is_emerg): ?>
                            <span class="emergency-badge">EMERGENCY</span>
                          <?php endif; ?>
                        </td>
                        <td style="padding: 10px;"><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
                        <td style="padding: 10px;">
                          <span class="priority-badge" style="<?php echo resident_priority_badge_style($row_priority); ?>"><?php echo htmlspecialchars($row_priority); ?></span>
                        </td>
                        <td style="padding: 10px;">
                          <span class="status-badge <?php echo $badge_class; ?>" style="font-size: 11px; padding: 3px 6px;"><?php echo $display_status; ?></span>
                        </td>
                        <td style="padding: 10px; text-align: center;">
                          <a href="view_report.php?id=<?php echo $row['incident_id']; ?>" style="background: #16325c; color: white; padding: 5px 12px; border-radius: 4px; text-decoration: none; font-size: 12px; font-weight: bold;">View</a>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="6" style="text-align: center; color: #718096; padding: 20px;">
                        No recent reports found.
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="card" style="margin-bottom: 0;">
            <h3 style="margin-bottom: 15px; color: #16325c; font-size: 18px;">Announcements</h3>
            <div style="display: flex; flex-direction: column; gap: 12px;">
              <div style="background: #f7fafc; padding: 15px; border-radius: 6px; border-left: 4px solid #16325c;">
                <strong style="font-size: 13px; color: #2d3748; display: block; margin-bottom: 4px;">Barangay announcement title</strong>
                <p style="font-size: 12px; color: #718096; margin: 0;">Short announcement text will appear here.</p>
              </div>
            </div>
          </div>

        </div>

      </div>
    </main>
  </div>

  <div id="resolvedToastContainer" class="resolved-toast-container" aria-live="polite"></div>

  <script>
    const resolvedLoginToasts = <?php echo json_encode($resolved_login_toasts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;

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

    function escapeHtml(text) {
      const div = document.createElement('div');
      div.textContent = text == null ? '' : String(text);
      return div.innerHTML;
    }

    function renderLoginResolvedToasts() {
      const container = document.getElementById('resolvedToastContainer');
      if (!container || !Array.isArray(resolvedLoginToasts) || resolvedLoginToasts.length === 0) {
        return;
      }

      resolvedLoginToasts.forEach(item => {
        const toast = document.createElement('div');
        toast.className = 'resolved-toast-card';
        toast.setAttribute('role', 'status');

        const msg = document.createElement('span');
        msg.innerHTML = 'Your case for case number <strong>' + escapeHtml(item.ref_code) + '</strong> has been resolved.';

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'resolved-toast-close';
        closeBtn.setAttribute('aria-label', 'Close notification');
        closeBtn.innerHTML = '&times;';
        closeBtn.onclick = () => toast.remove();

        toast.appendChild(msg);
        toast.appendChild(closeBtn);
        container.appendChild(toast);
      });
    }

    document.addEventListener('DOMContentLoaded', renderLoginResolvedToasts);
  </script>

</body>
</html>