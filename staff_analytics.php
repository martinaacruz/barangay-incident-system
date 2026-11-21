<?php
require_once "db.php";
require_once "functions.php";
require_once "staff_functions.php";
require_role("staff");

$from = $_GET['from'] ?? '';
$to   = $_GET['to'] ?? '';

$where  = "1=1";
$types  = "";
$params = [];
if ($from != '') { $where .= " AND DATE(created_at) >= ?"; $types .= "s"; $params[] = $from; }
if ($to != '')   { $where .= " AND DATE(created_at) <= ?"; $types .= "s"; $params[] = $to; }

$is_emerg = ST_EMERGENCY_SQL;

// one row per case type (all "Other ..." are grouped as "Other")
$cases = st_query($conn,
    "SELECT CASE WHEN category LIKE 'Other%' THEN 'Other' ELSE category END AS cat,
            COUNT(*) AS total,
            SUM($is_emerg) AS emergency,
            SUM(status = 'resolved') AS resolved,
            SUM(status IN ('pending','in_progress')) AS open_cases
     FROM incidents WHERE $where GROUP BY cat ORDER BY total DESC", $types, $params)->fetch_all(MYSQLI_ASSOC);

// last 6 months
$months = st_query($conn,
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total
     FROM incidents WHERE $where GROUP BY ym ORDER BY ym DESC LIMIT 6", $types, $params)->fetch_all(MYSQLI_ASSOC);

$all = 0; $all_emergency = 0; $all_resolved = 0; $max = 1;
foreach ($cases as $c) {
    $all += $c['total'];
    $all_emergency += $c['emergency'];
    $all_resolved += $c['resolved'];
    if ($c['total'] > $max) $max = $c['total'];
}
$max_month = 1;
foreach ($months as $m) { if ($m['total'] > $max_month) $max_month = $m['total']; }

// ranking of emergency cases only
$emergency_rank = $cases;
usort($emergency_rank, function ($a, $b) { return $b['emergency'] <=> $a['emergency']; });

function pct($part, $whole) { return $whole > 0 ? round($part / $whole * 100) : 0; }

$active = "analytics";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Analytics - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css?v=5">
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">

  <div class="content-header">
    <h1>Analytics</h1>
  </div>

  <div class="card">
    <form method="GET" class="filter-row" style="margin-bottom:0;">
      <label>From</label>
      <input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>">
      <label>To</label>
      <input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>">
      <button type="submit" class="btn">Apply</button>
      <a href="staff_analytics.php" class="btn btn-light">All time</a>
    </form>
  </div>

  <div class="stat-grid" style="grid-template-columns: repeat(4, 1fr);">
    <div class="stat-card">
      <div class="num"><?php echo $all; ?></div>
      <div class="label">Total cases</div>
    </div>
    <div class="stat-card">
      <div class="num" style="font-size:20px; padding-top:6px;"><?php echo $all > 0 ? htmlspecialchars($cases[0]['cat']) : "-"; ?></div>
      <div class="label">Most frequent<?php echo $all > 0 ? " (" . $cases[0]['total'] . " cases)" : ""; ?></div>
    </div>
    <div class="stat-card red">
      <div class="num"><?php echo $all_emergency; ?></div>
      <div class="label">Emergency cases (<?php echo pct($all_emergency, $all); ?>%)</div>
    </div>
    <div class="stat-card">
      <div class="num"><?php echo pct($all_resolved, $all); ?>%</div>
      <div class="label">Resolved</div>
    </div>
  </div>

  <div class="card">
    <h3>Cases per type</h3>
    <div class="table-responsive">
      <table class="reports-table">
        <thead>
          <tr><th>#</th><th>Case</th><th>Total</th><th style="width:30%;">Share</th><th>%</th><th>Emergency</th><th>Resolved</th><th>Still open</th></tr>
        </thead>
        <tbody>
        <?php if ($all == 0): ?>
          <tr><td colspan="8" style="text-align:center; color:#718096; padding:30px;">No reports in this date range.</td></tr>
        <?php endif; ?>
        <?php foreach ($cases as $i => $c): ?>
          <tr>
            <td><?php echo $i + 1; ?></td>
            <td><b><?php echo htmlspecialchars($c['cat']); ?></b></td>
            <td><?php echo $c['total']; ?></td>
            <td><div class="bar"><div class="bar-fill" style="width: <?php echo round($c['total'] / $max * 100); ?>%;"></div></div></td>
            <td><?php echo pct($c['total'], $all); ?>%</td>
            <td><?php echo (int)$c['emergency']; ?></td>
            <td><?php echo (int)$c['resolved']; ?></td>
            <td><?php echo (int)$c['open_cases']; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="mini-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:15px;">

    <div class="card">
      <h3>Most frequent emergencies</h3>
      <?php if ($all_emergency == 0): ?>
        <p class="note-text">No emergency reports yet.</p>
      <?php endif; ?>
      <?php foreach ($emergency_rank as $c): ?>
        <?php if ($c['emergency'] > 0): ?>
          <div style="margin-bottom:12px; font-size:13px;">
            <b><?php echo htmlspecialchars($c['cat']); ?></b> - <?php echo (int)$c['emergency']; ?>
            <div class="bar"><div class="bar-fill red" style="width: <?php echo pct($c['emergency'], $emergency_rank[0]['emergency']); ?>%;"></div></div>
          </div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <div class="card">
      <h3>Reports per month</h3>
      <?php if (count($months) == 0): ?>
        <p class="note-text">No reports yet.</p>
      <?php endif; ?>
      <?php foreach ($months as $m): ?>
        <div style="margin-bottom:12px; font-size:13px;">
          <b><?php echo date("F Y", strtotime($m['ym'] . "-01")); ?></b> - <?php echo $m['total']; ?>
          <div class="bar"><div class="bar-fill" style="width: <?php echo round($m['total'] / $max_month * 100); ?>%;"></div></div>
        </div>
      <?php endforeach; ?>
    </div>

  </div>

</div>
  </main>
</div>

</body>
</html>