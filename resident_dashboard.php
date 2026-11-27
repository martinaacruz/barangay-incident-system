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

function resident_priority_badge_class($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical') {
        return "priority-critical";
    }
    if ($p === 'urgent') {
        return "priority-urgent";
    }
    return "priority-minor";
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
        <li><a href="schedule_visit.php">Schedule Visit</a></li>
        <li><a href="my_reports.php">My Reports</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="dashboard-custom-wrapper">
        <div class="content-header dashboard-header">
          <h1>Dashboard</h1>
          <p>Welcome back! Monitor your reports and community updates here.</p>
        </div>

        <div class="dashboard-actions-grid">
          <a href="report_form.php" class="dash-quick-btn dash-quick-primary">Report Incident</a>
          <a href="emergency_form.php" class="dash-quick-btn dash-quick-emergency">Emergency Report</a>
          <a href="my_reports.php" class="dash-quick-btn dash-quick-outline">View My Reports</a>
        </div>

        <div class="dashboard-main-grid">
          <div class="card dashboard-card">
            <h3 class="dashboard-card-title">Recent Reports</h3>
            <div class="table-responsive">
              <table class="reports-table dashboard-reports-table">
                <thead>
                  <tr>
                    <th>Ref no.</th>
                    <th>Type</th>
                    <th>Date</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th class="text-center">Action</th>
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
                      <tr>
                        <td class="font-bold">REF-<?php echo str_pad($row['incident_id'], 4, '0', STR_PAD_LEFT); ?></td>
                        <td>
                          <?php echo htmlspecialchars($row['category']); ?>
                          <?php if ($is_emerg): ?>
                            <span class="emergency-badge">EMERGENCY</span>
                          <?php endif; ?>
                        </td>
                        <td><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
                        <td>
                          <span class="priority-badge <?php echo resident_priority_badge_class($row_priority); ?>"><?php echo htmlspecialchars($row_priority); ?></span>
                        </td>
                        <td>
                          <span class="status-badge status-badge-sm <?php echo $badge_class; ?>"><?php echo $display_status; ?></span>
                        </td>
                        <td class="text-center">
                          <a href="view_report.php?id=<?php echo $row['incident_id']; ?>" class="btn-table-view">View</a>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <tr>
                      <td colspan="6" class="table-empty-cell">
                        No recent reports found.
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <div class="card dashboard-card">
            <h3 class="dashboard-card-title">Announcements</h3>
            <div class="dashboard-announcement-list">
              <div class="dashboard-announcement-item">
                <strong>Barangay announcement title</strong>
                <p>Short announcement text will appear here.</p>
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