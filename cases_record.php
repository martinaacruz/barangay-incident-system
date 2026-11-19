<?php
require_once "db.php";
require_once "functions.php";
require_role("staff");

$cat      = $_GET['cat'] ?? '';
$status   = $_GET['status'] ?? '';
$from     = $_GET['from'] ?? '';
$to       = $_GET['to'] ?? '';
$q        = trim($_GET['q'] ?? '');
$page     = max(1, intval($_GET['page'] ?? 1));
$per_page = 15;

function records_query($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result();
}

function priority_badge_style($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical') {
        return "background:#fed7d7; color:#9b2c2c;";
    }
    if ($p === 'urgent') {
        return "background:#feebc8; color:#9c4221;";
    }
    return "background:#edf2f7; color:#2d3748;";
}

$base  = "1=1";
$types = "";
$params = [];

if ($status !== '') {
    $base .= " AND incidents.status = ?";
    $types .= "s"; $params[] = $status;
}
if ($from !== '') {
    $base .= " AND DATE(incidents.created_at) >= ?";
    $types .= "s"; $params[] = $from;
}
if ($to !== '') {
    $base .= " AND DATE(incidents.created_at) <= ?";
    $types .= "s"; $params[] = $to;
}
if ($q !== '') {
    $like = "%" . $q . "%";
    if (preg_match('/^(ref-?)?\d+$/i', $q)) {
        $ref = intval(preg_replace('/\D/', '', $q));
        $base .= " AND (incidents.incident_id = ? OR incidents.location LIKE ? OR incidents.description LIKE ? OR users.full_name LIKE ?)";
        $types .= "isss"; array_push($params, $ref, $like, $like, $like);
    } else {
        $base .= " AND (incidents.location LIKE ? OR incidents.description LIKE ? OR users.full_name LIKE ?)";
        $types .= "sss"; array_push($params, $like, $like, $like);
    }
}

$from_sql = "FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id";

$cat_sql = "SELECT CASE WHEN incidents.category LIKE 'Other%' THEN 'Other' ELSE incidents.category END AS cat,
                   COUNT(*) AS total
            $from_sql WHERE $base GROUP BY cat ORDER BY total DESC";
$cat_rows = records_query($conn, $cat_sql, $types, $params)->fetch_all(MYSQLI_ASSOC);
$all_total = 0;
foreach ($cat_rows as $c) $all_total += $c['total'];

$where = $base;
$list_types = $types;
$list_params = $params;
if ($cat !== '') {
    if ($cat === 'Other') {
        $where .= " AND incidents.category LIKE 'Other%'";
    } else {
        $where .= " AND incidents.category = ?";
        $list_types .= "s"; $list_params[] = $cat;
    }
}

$count_row = records_query($conn, "SELECT COUNT(*) AS t $from_sql WHERE $where", $list_types, $list_params)->fetch_assoc();
$total_rows  = $count_row['t'];
$total_pages = max(1, ceil($total_rows / $per_page));
if ($page > $total_pages) $page = $total_pages;
$offset = ($page - 1) * $per_page;

$list_sql = "SELECT incidents.*, users.full_name $from_sql WHERE $where ORDER BY incidents.created_at DESC LIMIT ? OFFSET ?";
$rows = records_query($conn, $list_sql, $list_types . "ii", array_merge($list_params, [$per_page, $offset]))->fetch_all(MYSQLI_ASSOC);

function link_with($changes) {
    return "cases_record.php?" . http_build_query(array_merge($_GET, $changes));
}

$statuses = ["pending" => "Pending", "in_progress" => "In Progress", "resolved" => "Resolved",
             "cancelled" => "Cancelled", "invalid" => "Invalid", "duplicate" => "Duplicate",
             "outside_area" => "Outside area"];

$active = "records";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Cases Record - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css">
  <style>
    .cat-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
    .cat-tab {
      display: inline-flex; align-items: center; gap: 8px;
      padding: 8px 14px; border: 1px solid #cbd5e0; border-radius: 20px;
      background: white; color: #16325c; text-decoration: none;
      font-size: 13px; font-weight: bold;
    }
    .cat-tab:hover { background: #f7fafc; }
    .cat-tab .count {
      background: #edf2f7; color: #4a5568; border-radius: 10px;
      padding: 1px 8px; font-size: 11px;
    }
    .cat-tab.active { background: #16325c; color: white; border-color: #16325c; }
    .cat-tab.active .count { background: rgba(255,255,255,0.2); color: white; }
    .pagination { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 18px; align-items: center; }
    .pagination a, .pagination span {
      padding: 6px 12px; border: 1px solid #cbd5e0; border-radius: 6px;
      font-size: 13px; text-decoration: none; color: #16325c; background: white;
    }
    .pagination span.current { background: #16325c; color: white; border-color: #16325c; }
    .result-info { font-size: 13px; color: #718096; margin-bottom: 10px; }
    .priority-badge { display: inline-block; font-size: 11px; font-weight: bold; padding: 3px 8px; border-radius: 4px; white-space: nowrap; }
  </style>
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">
  <div class="content-header">
    <h1>All Cases Record</h1>
    <p>Every case ever reported, including resolved ones. Use the categories and filters to review past cases.</p>
  </div>

  <div class="card">

    <div class="cat-tabs">
      <a href="<?php echo link_with(['cat' => '', 'page' => 1]); ?>" class="cat-tab <?php if ($cat === '') echo 'active'; ?>">
        All <span class="count"><?php echo $all_total; ?></span>
      </a>
      <?php foreach ($cat_rows as $c): ?>
        <a href="<?php echo link_with(['cat' => $c['cat'], 'page' => 1]); ?>" class="cat-tab <?php if ($cat === $c['cat']) echo 'active'; ?>">
          <?php echo htmlspecialchars($c['cat']); ?> <span class="count"><?php echo $c['total']; ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="GET" class="filter-row">
      <input type="hidden" name="cat" value="<?php echo htmlspecialchars($cat); ?>">

      <input type="text" name="q" placeholder="Search ref no., location, reporter..." value="<?php echo htmlspecialchars($q); ?>" style="min-width:230px;">

      <select name="status">
        <option value="">All Status</option>
        <?php foreach ($statuses as $value => $label): ?>
          <option value="<?php echo $value; ?>" <?php if ($status === $value) echo "selected"; ?>><?php echo $label; ?></option>
        <?php endforeach; ?>
      </select>

      <label style="font-size:13px; color:#4a5568;">From</label>
      <input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>">
      <label style="font-size:13px; color:#4a5568;">To</label>
      <input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>">

      <button type="submit" class="btn">Search</button>
      <a href="cases_record.php" class="btn btn-light">Reset</a>
    </form>

    <div class="result-info">
      Showing <?php echo count($rows); ?> of <?php echo $total_rows; ?> case<?php echo $total_rows == 1 ? '' : 's'; ?>
      <?php if ($cat !== '') echo " in <b>" . htmlspecialchars($cat) . "</b>"; ?>
    </div>

    <div class="table-responsive">
      <table class="reports-table">
        <thead>
          <tr>
            <th>Ref no.</th><th>Category</th><th>Location</th><th>Reporter</th>
            <th>Priority</th><th>Status</th><th>Date reported</th><th>Action</th>
          </tr>
        </thead>
        <tbody>
        <?php if (count($rows) == 0): ?>
          <tr><td colspan="8" style="text-align:center; color:#718096; padding:30px;">No cases found.</td></tr>
        <?php endif; ?>

        <?php foreach ($rows as $row): ?>
          <?php
            $row_priority = trim((string)($row['priority'] ?? ''));
            if ($row_priority === '') $row_priority = 'Minor';
            $emergency_row = ((int)($row['is_emergency'] ?? 0) === 1 || strpos((string)($row['description'] ?? ''), 'EMERGENCY') !== false);
          ?>
          <tr>
            <td>REF-<?php echo str_pad($row['incident_id'], 4, "0", STR_PAD_LEFT); ?></td>
            <td>
              <?php echo htmlspecialchars($row['category']); ?>
              <?php if ($emergency_row): ?><span class="emergency-badge">EMERGENCY</span><?php endif; ?>
            </td>
            <td><?php echo htmlspecialchars($row['location']); ?></td>
            <td><?php echo htmlspecialchars($row['full_name'] ?? 'Guest (no account)'); ?></td>
            <td><span class="priority-badge" style="<?php echo priority_badge_style($row_priority); ?>"><?php echo htmlspecialchars($row_priority); ?></span></td>
            <td><span class="status-badge <?php echo badge($row['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?></span></td>
            <td><?php echo date('m/d/Y', strtotime($row['created_at'])); ?></td>
            <td><a href="incident_details.php?id=<?php echo $row['incident_id']; ?>" class="btn" style="padding:5px 12px; font-size:12px;">View</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($total_pages > 1): ?>
    <div class="pagination">
      <?php if ($page > 1): ?>
        <a href="<?php echo link_with(['page' => $page - 1]); ?>">&laquo; Prev</a>
      <?php endif; ?>

      <?php for ($i = 1; $i <= $total_pages; $i++): ?>
        <?php if ($i == $page): ?>
          <span class="current"><?php echo $i; ?></span>
        <?php else: ?>
          <a href="<?php echo link_with(['page' => $i]); ?>"><?php echo $i; ?></a>
        <?php endif; ?>
      <?php endfor; ?>

      <?php if ($page < $total_pages): ?>
        <a href="<?php echo link_with(['page' => $page + 1]); ?>">Next &raquo;</a>
      <?php endif; ?>
    </div>
    <?php endif; ?>

  </div>
</div>

  </main>
</div>

</body>
</html>