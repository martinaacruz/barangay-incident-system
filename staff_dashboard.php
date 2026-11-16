<?php
require_once "db.php";
require_once "functions.php";
require_role("staff");

$is_emergency = "(incidents.is_emergency = 1 OR incidents.priority IN ('Critical','Urgent'))";
$needs_action = "incidents.status IN ('pending','in_progress')";


$status = $conn->real_escape_string($_GET['status'] ?? '');
$date   = $conn->real_escape_string($_GET['date'] ?? '');
$type   = $_GET['type'] ?? '';

// LEFT JOIN so reports from guests (user_id = NULL) still show up
$sql = "SELECT incidents.*, users.full_name FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id WHERE incidents.status != 'resolved'";
if ($status != '') $sql .= " AND incidents.status = '$status'";
if ($date != '') $sql .= " AND DATE(incidents.created_at) = '$date'";
if ($type == 'emergency') $sql .= " AND $is_emergency";
if ($type == 'normal') $sql .= " AND NOT $is_emergency";

$sql .= " ORDER BY ($is_emergency AND $needs_action) DESC, incidents.created_at DESC";
$result = $conn->query($sql);

function total($conn, $where) {
    return $conn->query("SELECT COUNT(*) AS t FROM incidents WHERE $where")->fetch_assoc()['t'];
}

$alert = $conn->query("SELECT * FROM incidents WHERE $is_emergency AND incidents.status = 'pending' ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
$amb = $conn->query("SELECT ambulance_status FROM incidents WHERE ambulance_status != 'none' AND ambulance_status != '' ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
$active = ($type == 'emergency') ? "emergency" : "dashboard";

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - Barangay Staff</title>
  <link rel="stylesheet" href="resident_dashboard_style.css">
  <link rel="stylesheet" href="staff_style.css">
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">
  <div class="content-header">
    <h1>Dashboard</h1>
  </div>

  <?php if ($alert): ?>
  <div class="alert-emergency">
    <span>
      <b>EMERGENCY: <?php echo htmlspecialchars($alert['category']); ?> reported</b>
      &middot; <?php echo htmlspecialchars($alert['location']); ?>
      &middot; <?php echo $alert['created_at']; ?>
    </span>
    <a href="incident_details.php?id=<?php echo $alert['incident_id']; ?>">Respond</a>
  </div>
  <?php endif; ?>

  <div class="stat-grid">
    <div class="stat-card">
      <div class="num"><?php echo total($conn, "status = 'pending'"); ?></div>
      <div class="label">New</div>
    </div>
    <div class="stat-card red">
      <div class="num"><?php echo total($conn, "(is_emergency = 1 OR priority IN ('Critical','Urgent')) AND status IN ('pending','in_progress')"); ?></div>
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

  <div class="card">
    <h3>Incidents</h3>

    <form method="GET" class="filter-row">
      <input type="date" name="date" value="<?php echo htmlspecialchars($date); ?>">

      <select name="type">
        <option value="">All Reports</option>
        <option value="emergency" <?php if ($type == 'emergency') echo "selected"; ?>>Emergency only</option>
        <option value="normal"    <?php if ($type == 'normal')    echo "selected"; ?>>Non-emergency only</option>
      </select>

      <select name="status">
        <option value="">All Status</option>
        <?php
        $statuses = ["pending" => "Pending", "in_progress" => "In Progress",
                     "cancelled" => "Cancelled", "invalid" => "Invalid", "duplicate" => "Duplicate",
                     "outside_area" => "Outside area"];
        foreach ($statuses as $value => $label) {
            $sel = ($status == $value) ? "selected" : "";
            echo "<option value=\"$value\" $sel>$label</option>";
        }
        ?>
      </select>

      <button type="submit" class="btn">Search</button>
      <a href="staff_dashboard.php" class="btn btn-light">Reset</a>
    </form>

    <div class="table-responsive">
      <table class="reports-table">
        <thead>
          <tr>
            <th>Ref no.</th><th>Type</th><th>Location</th><th>Reporter</th>
            <th>Priority</th><th>Status</th><th>Date</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
        <?php if ($result->num_rows == 0): ?>
          <tr><td colspan="8" style="text-align:center; color:#718096; padding:30px;">No reports found.</td></tr>
        <?php endif; ?>

        <?php while ($row = $result->fetch_assoc()): ?>
          <?php $emergency_row = ($row['is_emergency'] == 1 || in_array($row['priority'], ['Critical', 'Urgent'])); ?>
          <tr>
            <td>REF-<?php echo str_pad($row['incident_id'], 4, "0", STR_PAD_LEFT); ?></td>
            <td>
              <?php echo htmlspecialchars($row['category']); ?>
              <?php if ($emergency_row): ?><span class="emergency-badge">EMERGENCY</span><?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($row['location']); ?></td>
            <td><?php echo htmlspecialchars($row['full_name'] ?? 'Guest (no account)'); ?></td>
            <td><?php echo htmlspecialchars($row['priority'] ?? ''); ?></td>
            <td><span class="status-badge <?php echo badge($row['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?></span></td>
            <td><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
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