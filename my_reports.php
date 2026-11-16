<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = $_SESSION['user_id'];

$reports = [];
$stmt = $conn->prepare("SELECT incident_id, category, description, location, status, created_at, is_emergency FROM incidents WHERE user_id = ? ORDER BY incident_id DESC");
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
  <title>My Reports - Barangay Malagasang 1-D</title>
  <link rel="stylesheet" href="resident_dashboard_style.css">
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
        <div class="content-header">
          <h1>My Reports</h1>
          <p>Track the status and history of all the incident reports you have submitted.</p>
        </div>

        <div class="card reports-main-card">
          <div class="reports-header-actions">
            <div class="search-box-wrapper">
              <input type="text" id="searchInput" onkeyup="filterReports()" placeholder="Search by reference no. or type..." class="report-search-input">
            </div>
            <div class="filter-wrapper">
              <select id="statusFilter" onchange="filterReports()" class="report-filter-select">
                <option value="">All Status</option>
                <option value="pending">Pending</option>
                <option value="in progress">In Progress</option>
                <option value="resolved">Resolved</option>
                <option value="cancelled">Cancelled</option>
              </select>
            </div>
          </div>

          <div class="table-responsive">
            <table class="reports-table" id="reportsTable">
              <thead>
                <tr>
                  <th>Ref no.</th>
                  <th>Type</th>
                  <th>Date</th>
                  <th>Location</th>
                  <th>Status</th>
                  <th>Action</th>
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
                          $filter_val = 'in progress';
                      } elseif ($status == 'resolved') {
                          $badge_class = 'status-resolved';
                          $display_status = 'Resolved';
                          $filter_val = 'resolved';
                      } elseif ($status == 'cancelled' || $status == 'canceled') {
                          $badge_class = 'status-cancelled';
                          $display_status = 'Cancelled';
                          $filter_val = 'cancelled';
                      } else {
                          $badge_class = 'status-review';
                          $display_status = 'Pending';
                          $filter_val = 'pending';
                      }

                      $is_emerg = (isset($row['is_emergency']) && $row['is_emergency'] == 1) || (strpos($row['description'], 'EMERGENCY') !== false);
                    ?>
                    <tr data-status="<?php echo $filter_val; ?>">
                      <td>REF-<?php echo str_pad($row['incident_id'], 4, '0', STR_PAD_LEFT); ?></td>
                      <td>
                        <?php echo htmlspecialchars($row['category']); ?>
                        <?php if ($is_emerg): ?>
                          <span class="emergency-badge">EMERGENCY</span>
                        <?php endif; ?>
                      </td>
                      <td><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
                      <td><?php echo htmlspecialchars($row['location']); ?></td>
                      <td>
                        <span class="status-badge <?php echo $badge_class; ?>"><?php echo $display_status; ?></span>
                      </td>
                      <td>
                        <a href="view_report.php?id=<?php echo $row['incident_id']; ?>" style="background: #16325c; color: white; padding: 5px 12px; border-radius: 4px; text-decoration: none; font-size: 12px; font-weight: bold;">View</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php else: ?>
                  <tr id="noReportsRow">
                    <td colspan="6" style="text-align: center; color: #718096; padding: 30px;">
                      You haven't submitted any incident reports yet.
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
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
      const input = document.getElementById('searchInput');
      const filter = input.value.toLowerCase();
      const statusSelect = document.getElementById('statusFilter');
      const selectedStatus = statusSelect.value.toLowerCase();
      
      const table = document.getElementById('reportsTable');
      const tr = table.getElementsByTagName('tr');

      for (let i = 1; i < tr.length; i++) {
        const row = tr[i];
        if (row.id === 'noReportsRow') continue;

        const rowStatus = row.getAttribute('data-status') || '';
        const textContent = row.textContent.toLowerCase();

        const matchesSearch = textContent.includes(filter);
        const matchesStatus = (selectedStatus === "" || rowStatus === selectedStatus);

        if (matchesSearch && matchesStatus) {
          row.style.display = "";
        } else {
          row.style.display = "none";
        }
      }
    }
  </script>

</body>
</html>