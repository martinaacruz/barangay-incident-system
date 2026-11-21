<?php
require_once "db.php";
require_once "functions.php";
require_once "staff_functions.php";
require_role("staff");
st_ensure_tables($conn);

$base = "SELECT a.*, i.category, u.full_name
         FROM appointments a
         JOIN incidents i ON a.incident_id = i.incident_id
         LEFT JOIN users u ON i.user_id = u.user_id";

// coming up (soonest first)
$upcoming = $conn->query("$base WHERE a.status = 'scheduled' AND a.appt_date >= CURDATE()
                          ORDER BY a.appt_date, a.appt_time")->fetch_all(MYSQLI_ASSOC);

// done / cancelled / past
$past = $conn->query("$base WHERE a.status != 'scheduled' OR a.appt_date < CURDATE()
                      ORDER BY a.appt_date DESC, a.appt_time DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);

$active = "appointments";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Scheduled Meetings - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css?v=5">
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">

  <div class="content-header">
    <h1>Scheduled Meetings</h1>
  </div>

  <?php foreach ([["Upcoming", $upcoming], ["Past and cancelled", $past]] as $section): ?>
  <div class="card">
    <h3><?php echo $section[0]; ?></h3>
    <div class="table-responsive">
      <table class="reports-table">
        <thead>
          <tr><th>Date</th><th>Time</th><th>Report</th><th>Resident</th><th>Reason</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
        <?php if (count($section[1]) == 0): ?>
          <tr><td colspan="7" style="text-align:center; color:#718096; padding:25px;">Nothing here.</td></tr>
        <?php endif; ?>
        <?php foreach ($section[1] as $a): ?>
          <tr>
            <td><?php echo date("M j, Y", strtotime($a['appt_date'])); ?></td>
            <td><?php echo date("g:i A", strtotime($a['appt_time'])); ?></td>
            <td><?php echo ref_code($conn, $a['incident_id']); ?> (<?php echo htmlspecialchars($a['category']); ?>)</td>
            <td><?php echo htmlspecialchars($a['full_name'] ?? 'Guest'); ?></td>
            <td><?php echo htmlspecialchars($a['reason']); ?></td>
            <td><span class="status-badge <?php echo $a['status'] == 'scheduled' ? 'status-responding' : 'status-gray'; ?>"><?php echo ucfirst($a['status']); ?></span></td>
            <td><a href="incident_details.php?id=<?php echo $a['incident_id']; ?>" class="btn" style="padding:5px 12px; font-size:12px;">Open</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endforeach; ?>

</div>
  </main>
</div>

</body>
</html>