<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];

$pending_reports = [];
$in_progress_reports = [];
$cancelled_reports = [];

function my_reports_priority_badge_class($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical') {
        return "priority-critical";
    }
    if ($p === 'urgent') {
        return "priority-urgent";
    }
    return "priority-minor";
}

function format_my_reports_location_html(string $raw_location): string {
    $trimmed = trim($raw_location);
    if ($trimmed === '') {
        return '<span class="loc-address">N/A</span>';
    }

    if (preg_match('/^(.*?)\s*(\(Pin:\s*[^)]+\))\s*$/i', $trimmed, $matches)) {
        $addr = trim($matches[1]);
        $pin = trim($matches[2]);
        $addr_html = $addr !== '' ? '<span class="loc-address">' . htmlspecialchars($addr) . '</span>' : '';
        $pin_html = '<span class="loc-pin">' . htmlspecialchars($pin) . '</span>';
        return $addr_html . $pin_html;
    }

    return '<span class="loc-address">' . htmlspecialchars($trimmed) . '</span>';
}

$stmt = $conn->prepare("SELECT incident_id, category, description, priority, location, status, created_at, is_emergency FROM incidents WHERE user_id = ? AND LOWER(TRIM(status)) != 'resolved' ORDER BY incident_id DESC");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $raw_status = strtolower(trim($row['status'] ?? 'pending'));
        $ref_code = "REF-" . str_pad($row['incident_id'], 4, '0', STR_PAD_LEFT);
        $row_priority = trim((string)($row['priority'] ?? ''));
        if ($row_priority === '') {
            $row_priority = 'Minor';
        }
        $is_emerg = (isset($row['is_emergency']) && (int)$row['is_emergency'] === 1) || (strpos((string)($row['description'] ?? ''), 'EMERGENCY') !== false);

        $row['ref_code'] = $ref_code;
        $row['priority_display'] = $row_priority;
        $row['is_emerg'] = $is_emerg;

        if ($raw_status === 'in_progress' || $raw_status === 'in progress') {
            $row['badge_class'] = 'status-responding';
            $row['display_status'] = 'In Progress';
            $row['filter_val'] = 'in progress';
            $in_progress_reports[] = $row;
        } elseif ($raw_status === 'cancelled' || $raw_status === 'canceled') {
            $row['badge_class'] = 'status-cancelled';
            $row['display_status'] = 'Cancelled';
            $row['filter_val'] = 'cancelled';
            $cancelled_reports[] = $row;
        } else {
            $row['badge_class'] = 'status-review';
            $row['display_status'] = 'Pending';
            $row['filter_val'] = 'pending';
            $pending_reports[] = $row;
        }
    }
    $stmt->close();
}

function render_report_rows(array $rows, string $empty_message): void {
    if (empty($rows)) {
        echo '<tr class="empty-status-row"><td colspan="7" class="my-reports-empty-cell">' . htmlspecialchars($empty_message) . '</td></tr>';
        return;
    }

    foreach ($rows as $row) {
        $incident_id = (int)$row['incident_id'];
        $ref_code = htmlspecialchars($row['ref_code']);
        $category = htmlspecialchars($row['category']);
        $date_str = date('m/d/Y', strtotime($row['created_at']));
        $location_html = format_my_reports_location_html((string)($row['location'] ?? ''));
        $priority_display = htmlspecialchars($row['priority_display']);
        $priority_class = my_reports_priority_badge_class($row['priority_display']);
        $badge_class = htmlspecialchars($row['badge_class']);
        $display_status = htmlspecialchars($row['display_status']);
        $filter_val = htmlspecialchars($row['filter_val']);

        echo '<tr class="report-data-row" data-status="' . $filter_val . '">';
        echo '  <td class="col-ref"><span class="ref-code-text">' . $ref_code . '</span></td>';
        echo '  <td class="col-type"><div class="type-cell-wrap"><span class="type-name">' . $category . '</span>';
        if (!empty($row['is_emerg'])) {
            echo '<span class="emergency-badge">EMERGENCY</span>';
        }
        echo '</div></td>';
        echo '  <td class="col-date"><span class="date-text">' . $date_str . '</span></td>';
        echo '  <td class="col-loc">' . $location_html . '</td>';
        echo '  <td class="col-prio"><span class="priority-badge ' . $priority_class . '">' . $priority_display . '</span></td>';
        echo '  <td class="col-status"><span class="status-badge ' . $badge_class . '">' . $display_status . '</span></td>';
        echo '  <td class="col-action"><a href="view_report.php?id=' . $incident_id . '" class="btn-view-report">View</a></td>';
        echo '</tr>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Reports - Barangay Malagasang 1-D</title>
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
      <div class="form-page-wrapper">
        <div class="content-header">
          <h1>My Reports</h1>
          <p>Track your active and cancelled incident reports by status.</p>
        </div>

        <div class="card reports-main-card">
          <div class="reports-header-actions">
            <div class="search-box-wrapper">
              <input type="text" id="searchInput" onkeyup="filterReports()" placeholder="Search by reference no., type, or location..." class="report-search-input">
            </div>
            <div class="filter-wrapper">
              <select id="statusFilter" onchange="filterReports()" class="report-filter-select">
                <option value="">All Status</option>
                <option value="pending">Pending</option>
                <option value="in progress">In Progress</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>
          </div>

          <div class="status-sections-stack">
            <section class="status-group-card" data-section-status="pending">
              <div class="status-group-header">
                <h2 class="status-group-title">Pending</h2>
                <span class="status-count-pill"><?php echo count($pending_reports); ?></span>
              </div>
              <div class="table-responsive">
                <table class="reports-table" id="pendingTable">
                  <thead>
                    <tr>
                      <th class="col-ref">Ref no.</th>
                      <th class="col-type">Type</th>
                      <th class="col-date">Date</th>
                      <th class="col-loc">Location</th>
                      <th class="col-prio">Priority</th>
                      <th class="col-status">Status</th>
                      <th class="col-action">Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php render_report_rows($pending_reports, "No pending reports right now."); ?>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="status-group-card" data-section-status="in progress">
              <div class="status-group-header">
                <h2 class="status-group-title">In Progress</h2>
                <span class="status-count-pill"><?php echo count($in_progress_reports); ?></span>
              </div>
              <div class="table-responsive">
                <table class="reports-table" id="inProgressTable">
                  <thead>
                    <tr>
                      <th class="col-ref">Ref no.</th>
                      <th class="col-type">Type</th>
                      <th class="col-date">Date</th>
                      <th class="col-loc">Location</th>
                      <th class="col-prio">Priority</th>
                      <th class="col-status">Status</th>
                      <th class="col-action">Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php render_report_rows($in_progress_reports, "No reports currently in progress."); ?>
                  </tbody>
                </table>
              </div>
            </section>

            <section class="status-group-card" data-section-status="cancelled">
              <div class="status-group-header">
                <h2 class="status-group-title">Cancelled</h2>
                <span class="status-count-pill"><?php echo count($cancelled_reports); ?></span>
              </div>
              <div class="table-responsive">
                <table class="reports-table" id="cancelledTable">
                  <thead>
                    <tr>
                      <th class="col-ref">Ref no.</th>
                      <th class="col-type">Type</th>
                      <th class="col-date">Date</th>
                      <th class="col-loc">Location</th>
                      <th class="col-prio">Priority</th>
                      <th class="col-status">Status</th>
                      <th class="col-action">Action</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php render_report_rows($cancelled_reports, "No cancelled reports."); ?>
                  </tbody>
                </table>
              </div>
            </section>
          </div>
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

    function filterReports() {
      const filter = document.getElementById('searchInput').value.toLowerCase().trim();
      const selectedStatus = document.getElementById('statusFilter').value.toLowerCase();
      const sections = document.querySelectorAll('.status-group-card');

      sections.forEach(section => {
        const sectionStatus = section.getAttribute('data-section-status') || '';
        const matchesSectionStatus = (selectedStatus === "" || sectionStatus === selectedStatus);

        if (!matchesSectionStatus) {
          section.style.display = "none";
          return;
        }

        section.style.display = "";
        const rows = section.querySelectorAll('tbody tr.report-data-row');
        let visibleCount = 0;

        rows.forEach(row => {
          const textContent = row.textContent.toLowerCase();
          const matchesSearch = (filter === "" || textContent.includes(filter));
          if (matchesSearch) {
            row.style.display = "";
            visibleCount++;
          } else {
            row.style.display = "none";
          }
        });

        let noMatchRow = section.querySelector('tbody tr.no-search-match');
        if (rows.length > 0 && visibleCount === 0) {
          if (!noMatchRow) {
            noMatchRow = document.createElement('tr');
            noMatchRow.className = 'no-search-match';
            noMatchRow.innerHTML = '<td colspan="7" class="my-reports-no-match-cell">No matching reports in this status.</td>';
            section.querySelector('tbody').appendChild(noMatchRow);
          }
          noMatchRow.style.display = "";
        } else if (noMatchRow) {
          noMatchRow.style.display = "none";
        }
      });
    }
  </script>

</body>
</html>