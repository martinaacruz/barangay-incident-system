<?php
require_once "db.php";
require_once "functions.php";
require_once "staff_functions.php";
require_role("staff");

$is_emergency = ST_EMERGENCY_SQL;
$needs_action = "incidents.status IN ('pending','in_progress')";

function waiting_text($mins) {
    if ($mins < 60) return $mins . " min";
    if ($mins < 1440) return floor($mins / 60) . " hr";
    $d = floor($mins / 1440);
    return $d . " day" . ($d > 1 ? "s" : "");
}

$status = $conn->real_escape_string($_GET['status'] ?? '');
$date   = $conn->real_escape_string($_GET['date'] ?? '');
$type   = $_GET['type'] ?? '';

$sql = "SELECT incidents.*, users.full_name, TIMESTAMPDIFF(MINUTE, incidents.created_at, NOW()) AS mins FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id WHERE incidents.status NOT IN ('resolved','cancelled','invalid','duplicate','outside_area')";
if ($status != '') $sql .= " AND incidents.status = '$status'";
if ($date != '') $sql .= " AND DATE(incidents.created_at) = '$date'";
if ($type == 'emergency') $sql .= " AND $is_emergency";
if ($type == 'normal') $sql .= " AND NOT $is_emergency";

$sql .= " ORDER BY ($is_emergency AND $needs_action) DESC, incidents.created_at ASC";
$result = $conn->query($sql);

function total($conn, $where) {
    return $conn->query("SELECT COUNT(*) AS t FROM incidents WHERE $where")->fetch_assoc()['t'];
}

$amb = $conn->query("SELECT ambulance_status FROM incidents WHERE ambulance_status != 'none' AND ambulance_status != '' ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
$active = ($type == 'emergency') ? "emergency" : "dashboard";

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css?v=5">
  <style>
    .mini-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-bottom: 20px; }
    @media (max-width: 768px) { .mini-grid { grid-template-columns: 1fr; } }
    .wait-tag { font-size: 12px; font-weight: bold; color: #9c4221; background: #feebc8; padding: 2px 8px; border-radius: 4px; white-space: nowrap; }
    .wait-tag.late { color: #c53030; background: #fed7d7; }
    .priority-badge { display: inline-block; font-size: 11px; font-weight: bold; padding: 3px 8px; border-radius: 4px; white-space: nowrap; }
  </style>
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">
  <div class="content-header">
    <h1>Dashboard</h1>
  </div>

  <div class="stat-grid">
    <div class="stat-card">
      <div class="num"><?php echo total($conn, "status = 'pending'"); ?></div>
      <div class="label">New</div>
    </div>
    <div class="stat-card red">
      <div class="num"><?php echo total($conn, ST_EMERGENCY_SQL . " AND status IN ('pending','in_progress')"); ?></div>
      <div class="label">Emergency</div>
    </div>
    <div class="stat-card">
      <div class="num"><?php echo total($conn, "status = 'in_progress'"); ?></div>
      <div class="label">Ongoing</div>
    </div>
    <a href="cases_record.php?status=resolved" class="stat-card" style="text-decoration:none; display:block;">
      <div class="num"><?php echo total($conn, "status = 'resolved'"); ?></div>
      <div class="label">Resolved (view record)</div>
    </a>
    <div class="stat-card">
      <div class="num" style="font-size:18px; padding-top:8px;"><?php echo $amb ? htmlspecialchars(str_replace('_', ' ', $amb['ambulance_status'])) : "available"; ?></div>
      <div class="label">Ambulance</div>
    </div>
  </div>

  <div class="mini-grid">
    <div class="stat-card">
      <div class="num"><?php echo total($conn, "DATE(created_at) = CURDATE()"); ?></div>
      <div class="label">Reported today</div>
    </div>
    <div class="stat-card">
      <div class="num"><?php echo total($conn, "YEARWEEK(created_at, 1) = YEARWEEK(CURDATE(), 1)"); ?></div>
      <div class="label">Reported this week</div>
    </div>
  </div>

  <div class="card">
    <h3>Incidents</h3>

    <form method="GET" class="filter-row">
      <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
      <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
      <label style="font-size:13px; color:#4a5568;">Date</label>
      <input type="date" name="date" value="<?php echo htmlspecialchars($date); ?>" onchange="this.form.submit()">
      <a href="staff_dashboard.php" class="btn btn-light">Reset</a>
    </form>

    <div class="opt-row" style="margin-bottom:8px;">
      <?php foreach (['' => 'All reports', 'emergency' => 'Emergency only', 'normal' => 'Non-emergency only'] as $value => $label): ?>
        <a href="<?php echo st_link('staff_dashboard.php', ['type' => $value]); ?>" class="btn <?php if ($type !== (string)$value) echo 'btn-light'; ?>"><?php echo $label; ?></a>
      <?php endforeach; ?>
    </div>
    <div class="opt-row" style="margin-bottom:12px;">
      <?php foreach (['' => 'All status', 'pending' => 'Pending', 'in_progress' => 'In Progress'] as $value => $label): ?>
        <a href="<?php echo st_link('staff_dashboard.php', ['status' => $value]); ?>" class="btn <?php if ($status !== (string)$value) echo 'btn-light'; ?>"><?php echo $label; ?></a>
      <?php endforeach; ?>
    </div>

    <div class="table-responsive">
      <table class="reports-table">
        <thead>
          <tr>
            <th>#</th><th>Ref no.</th><th>Type</th><th>Location</th><th>Reporter</th>
            <th>Priority</th><th>Status</th><th>Date</th><th>Open for</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($result->num_rows == 0): ?>
          <tr><td colspan="10" style="text-align:center; color:#718096; padding:30px;">No reports found.</td></tr>
        <?php endif; ?>

        <?php $queue = 0; while ($row = $result->fetch_assoc()): $queue++; ?>
          <?php
            $row_priority = trim((string)($row['priority'] ?? ''));
            if ($row_priority === '') $row_priority = ((int)($row['is_emergency'] ?? 0) === 1) ? 'Urgent' : 'Low';
            $emergency_row = st_is_emergency($row);
          ?>
          <tr>
            <td><b><?php echo $queue; ?></b></td>
            <td><?php echo ref_code($conn, $row['incident_id']); ?></td>
            <td>
              <?php echo htmlspecialchars($row['category']); ?>
              <?php if ($emergency_row): ?><span class="emergency-badge">EMERGENCY</span><?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($row['location']); ?></td>
            <td><?php echo htmlspecialchars($row['full_name'] ?? 'Guest (no account)'); ?></td>
            <td><span class="priority-badge" style="<?php echo st_priority_style($row_priority); ?>"><?php echo htmlspecialchars($row_priority); ?></span></td>
            <td><span class="status-badge <?php echo badge($row['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?></span></td>
            <td><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
            <td><span class="wait-tag <?php if ($row['mins'] >= 1440) echo 'late'; ?>"><?php echo waiting_text($row['mins']); ?></span></td>
            <td><a href="incident_details.php?id=<?php echo $row['incident_id']; ?>" class="btn" style="padding:5px 12px; font-size:12px;">Open</a></td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

  </main>
</div>

</body>
</html>