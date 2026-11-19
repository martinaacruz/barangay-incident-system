<?php
require_once "db.php";
require_once "functions.php";
require_role("staff");

$id = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT incidents.*, users.full_name, users.email FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id WHERE incident_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$incident = $stmt->get_result()->fetch_assoc();
if (!$incident) die("Incident not found.");

$allowed_priorities = ["Minor", "Urgent", "Critical"];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action  = $_POST['action'];
    $status  = ($action == "save") ? $_POST['status'] : $action;
    $remarks = trim($_POST['remarks']);

    if ($_POST['responder'] != "") {
        $remarks = "Assigned to: " . $_POST['responder'] . ". " . $remarks;
    }
    update_status($conn, $id, $status, $_SESSION['user_id'], $remarks);
    update_ambulance($conn, $id, $_POST['ambulance']);

    $new_priority = trim($_POST['priority'] ?? 'Minor');
    if (!in_array($new_priority, $allowed_priorities, true)) {
        $new_priority = 'Minor';
    }

    $stmt = $conn->prepare("UPDATE incidents SET priority = ? WHERE incident_id = ?");
    $stmt->bind_param("si", $new_priority, $id);
    $stmt->execute();

    header("Location: incident_details.php?id=$id");
    exit;
}

$staff = $conn->query("SELECT full_name FROM users WHERE role='staff'")->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT status_logs.*, users.full_name FROM status_logs LEFT JOIN users ON status_logs.changed_by = users.user_id WHERE incident_id = ? ORDER BY changed_at DESC");
$stmt->bind_param("i", $id);
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$current_priority = trim((string)($incident['priority'] ?? ''));
if ($current_priority === '') {
    $current_priority = 'Minor';
}

$priorities = $allowed_priorities;
$statuses   = ["pending" => "Pending", "in_progress" => "In Progress", "resolved" => "Resolved"];
$ambulance  = ["none" => "None", "requested" => "Requested", "dispatched" => "Dispatched", "en_route" => "En route", "on_scene" => "On scene", "returning" => "Returning"];

$is_emergency = ((int)($incident['is_emergency'] ?? 0) === 1 || strpos((string)($incident['description'] ?? ''), 'EMERGENCY') !== false);
$happened_on_display = !empty($incident['date_time']) ? $incident['date_time'] : ($incident['created_at'] ?? '');

$photo = $incident['photo'] ?? '';
$photo_path = "uploads/" . $photo;
$ext = strtolower(pathinfo($photo, PATHINFO_EXTENSION));

$active = "dashboard";

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Incident Details - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css">
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">
  <a href="staff_dashboard.php" class="btn btn-light">&larr; Back to Incidents</a>
  <div class="content-header" style="display:flex; justify-content:space-between; align-items:center; margin-top:20px;">
    <h1>
      REF-<?php echo str_pad($id, 4, "0", STR_PAD_LEFT); ?> &bull; <?php echo htmlspecialchars($incident['category']); ?>
      <?php if ($is_emergency): ?><span class="emergency-badge" style="font-size:12px;">EMERGENCY</span><?php endif; ?>
    </h1>
    <span class="status-badge <?php echo badge($incident['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $incident['status'])); ?></span>
  </div>

  <div class="view-report-grid">

    <div class="stack">
      <div class="card">
        <h3>Incident details</h3>
        <div class="detail-group"><div class="detail-label">Description</div><div class="detail-value"><?php echo htmlspecialchars($incident['description']); ?></div></div>
        <div class="detail-group"><div class="detail-label">Location</div><div class="detail-value"><?php echo htmlspecialchars($incident['location']); ?></div></div>
        <div class="detail-group"><div class="detail-label">Inside Malagasang 1D</div><div class="detail-value"><?php echo htmlspecialchars($incident['inside_malagasang'] ?? ''); ?></div></div>
        <div class="detail-group"><div class="detail-label">Happened on</div><div class="detail-value"><?php echo htmlspecialchars($happened_on_display); ?></div></div>
        <div class="detail-group"><div class="detail-label">Reported</div><div class="detail-value"><?php echo htmlspecialchars($incident['created_at']); ?></div></div>
        <div class="detail-group"><div class="detail-label">Priority</div><div class="detail-value"><?php echo htmlspecialchars($current_priority); ?></div></div>
        <div class="detail-group"><div class="detail-label">Ambulance</div><div class="detail-value"><?php echo htmlspecialchars(str_replace('_', ' ', $incident['ambulance_status'] ?? '')); ?></div></div>
      </div>

      <div class="card">
        <h3>Photo / Video</h3>
        <?php if ($photo != "" && file_exists($photo_path)): ?>
          <?php if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])): ?>
            <img src="<?php echo htmlspecialchars($photo_path); ?>" class="detail-photo" style="cursor:pointer;" onclick="openImageModal(this.src)">
            <div style="font-size:11px; color:#718096; margin-top:5px;">Click image to view full size</div>
          <?php elseif (in_array($ext, ['mp4', 'mov', 'avi', 'webm'])): ?>
            <video src="<?php echo htmlspecialchars($photo_path); ?>" class="detail-photo" controls></video>
            <br><br>
            <button type="button" class="btn btn-light" onclick="openVideoModal('<?php echo htmlspecialchars($photo_path); ?>')">View full size</button>
          <?php else: ?>
            <a href="<?php echo htmlspecialchars($photo_path); ?>" target="_blank" class="btn btn-light">Open file</a>
          <?php endif; ?>
        <?php else: ?>
          <p style="font-size:13px; color:#718096;">No photo or video attached.</p>
        <?php endif; ?>
      </div>

      <div class="card">
        <h3>Reporter</h3>
        <?php if (!empty($incident['full_name'])): ?>
          <div class="detail-value"><?php echo htmlspecialchars($incident['full_name']); ?></div>
          <div class="detail-label"><?php echo htmlspecialchars($incident['email'] ?? ''); ?></div>
        <?php else: ?>
          <div class="detail-value">Guest (no account)</div>
          <div class="detail-label">Contact details are in the description above.</div>
        <?php endif; ?>
      </div>

    </div>

    <div class="stack">
      <div class="card">
        <h3>Update</h3>
        <form method="POST">

          <label class="field-label">Priority</label>
          <select name="priority">
            <?php foreach ($priorities as $p): ?>
              <option value="<?php echo $p; ?>" <?php if ($current_priority == $p) echo "selected"; ?>><?php echo $p; ?></option>
            <?php endforeach; ?>
          </select>
          <label class="field-label">Status</label>
          <select name="status">
            <?php foreach ($statuses as $value => $label): ?>
              <option value="<?php echo $value; ?>" <?php if ($incident['status'] == $value) echo "selected"; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
          </select>
          <label class="field-label">Ambulance</label>
          <select name="ambulance">
            <?php foreach ($ambulance as $value => $label): ?>
              <option value="<?php echo $value; ?>" <?php if (($incident['ambulance_status'] ?? '') == $value) echo "selected"; ?>><?php echo $label; ?></option>
            <?php endforeach; ?>
          </select>
          <label class="field-label">Assign responder</label>
          <select name="responder">
            <option value="">-- Staff name --</option>
            <?php foreach ($staff as $s): ?>
              <option><?php echo htmlspecialchars($s['full_name']); ?></option>
            <?php endforeach; ?>
          </select>
          <label class="field-label">Remarks (visible to reporter)</label>
          <textarea name="remarks" rows="4" placeholder="Type a remark"></textarea>

          <button type="submit" name="action" value="save" class="btn btn-full">Save update</button>

          <div class="btn-row">
            <button type="submit" name="action" value="invalid" class="btn btn-light">Invalid</button>
            <button type="submit" name="action" value="duplicate" class="btn btn-light">Duplicate</button>
            <button type="submit" name="action" value="outside_area" class="btn btn-light">Outside area</button>
          </div>

        </form>
      </div>
    </div>

  </div>

  <div class="card" style="margin-top:15px;">
    <h3>Status log</h3>
    <div class="table-responsive">
      <table class="reports-table">
        <thead><tr><th>Time</th><th>Changed by</th><th>Change</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
          <tr>
            <td><?php echo $log['changed_at']; ?></td>
            <td><?php echo $log['full_name'] ? htmlspecialchars($log['full_name']) : "System"; ?></td>
            <td><?php echo htmlspecialchars(str_replace('_', ' ', $log['new_status']) . " - " . $log['remarks']); ?></td>
          </tr>
        <?php endforeach; ?>
          <tr>
            <td><?php echo $incident['created_at']; ?></td>
            <td>System</td>
            <td>Report received</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>
  </main>
</div>

<div id="imageModal" class="image-modal" onclick="closeImageModal()">
  <span class="image-modal-close" onclick="closeImageModal()">&times;</span>
  <img class="image-modal-content" id="modalImage">
  <video class="image-modal-content" id="modalVideo" controls style="display:none;" onclick="event.stopPropagation()"></video>
</div>

<script>
  function openImageModal(src) {
    document.getElementById('modalVideo').style.display = 'none';
    document.getElementById('modalImage').style.display = 'block';
    document.getElementById('modalImage').src = src;
    document.getElementById('imageModal').style.display = 'flex';
  }
  function openVideoModal(src) {
    document.getElementById('modalImage').style.display = 'none';
    document.getElementById('modalVideo').style.display = 'block';
    document.getElementById('modalVideo').src = src;
    document.getElementById('imageModal').style.display = 'flex';
    document.getElementById('modalVideo').play();
  }
  function closeImageModal() {
    var video = document.getElementById('modalVideo');
    video.pause();
    video.removeAttribute('src');
    document.getElementById('imageModal').style.display = 'none';
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeImageModal();
  });
</script>

</body>
</html>