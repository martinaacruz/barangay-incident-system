<?php
require_once "db.php";
require_once "functions.php";
require_once "staff_functions.php";
require_role("staff");
st_ensure_tables($conn);

$id = intval($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT incidents.*, users.full_name, users.email FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id WHERE incident_id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$incident = $stmt->get_result()->fetch_assoc();
if (!$incident) die("Incident not found.");

// same checks the resident side uses
$is_emergency = st_is_emergency($incident);
$ref     = ref_code($conn, $id);
$parsed  = st_parse_description($incident['description']);
$info    = $parsed['info'];
$contact = st_contact($incident, $info);

$current_priority = trim((string)($incident['priority'] ?? ''));
if ($current_priority === '') $current_priority = $is_emergency ? 'Urgent' : 'Low';
$priority_options = st_priority_options($current_priority, $is_emergency);

$statuses  = ["pending" => "Pending", "in_progress" => "In Progress", "resolved" => "Resolved"];
$ambulance = ["none" => "None", "requested" => "Requested", "dispatched" => "Dispatched", "en_route" => "En route", "on_scene" => "On scene", "returning" => "Returning"];

$staff = $conn->query("SELECT full_name FROM users WHERE role='staff'")->fetch_all(MYSQLI_ASSOC);

$error = "";

// ---------- save ----------
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action   = $_POST['action'] ?? '';
    $staff_id = $_SESSION['user_id'];

    if ($action == 'schedule' && !$is_emergency) {
        // schedule a meeting (date, time, reason)
        $d      = $_POST['appt_date'] ?? '';
        $t      = $_POST['appt_time'] ?? '';
        $reason = mb_substr(trim($_POST['reason'] ?? ''), 0, 150);

        if ($d == '' || $t == '' || $reason == '') {
            $error = "Please fill in the date, time and reason.";
        } elseif (strtotime($d) === false || $d < date('Y-m-d')) {
            $error = "Please choose today or a future date.";
        } else {
            $stmt = $conn->prepare("INSERT INTO appointments (incident_id, scheduled_by, appt_date, appt_time, reason) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("iisss", $id, $staff_id, $d, $t, $reason);
            $stmt->execute();

            // also saved as a remark, so the resident sees it under "Staff remarks"
            $when = date("F j, Y", strtotime($d)) . " at " . date("g:i A", strtotime($t));
            add_log($conn, $id, $staff_id, $incident['status'], "Meeting scheduled on $when. Reason: $reason");

            header("Location: incident_details.php?id=$id");
            exit;
        }

    } elseif ($action == 'cancel_appt') {
        $appt_id = intval($_POST['appointment_id'] ?? 0);
        $stmt = $conn->prepare("UPDATE appointments SET status = 'cancelled' WHERE appointment_id = ? AND incident_id = ? AND status = 'scheduled'");
        $stmt->bind_param("ii", $appt_id, $id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            add_log($conn, $id, $staff_id, $incident['status'], "The scheduled meeting was cancelled.");
        }
        header("Location: incident_details.php?id=$id");
        exit;

    } else {
        // every option button saves right away
        $remarks = mb_substr(trim($_POST['remarks'] ?? ''), 0, 200);

        if (isset($_POST['set_status']) && isset($statuses[$_POST['set_status']])) {
            update_status($conn, $id, $_POST['set_status'], $staff_id, $remarks);

        } elseif (isset($_POST['mark'])) {
            $allowed = $is_emergency ? ['invalid'] : ['invalid', 'duplicate', 'outside_area'];
            if (in_array($_POST['mark'], $allowed, true)) {
                update_status($conn, $id, $_POST['mark'], $staff_id, $remarks);
            }

        } elseif (isset($_POST['set_ambulance']) && isset($ambulance[$_POST['set_ambulance']])) {
            update_ambulance($conn, $id, $_POST['set_ambulance']);

        } elseif (isset($_POST['set_priority']) && !$is_emergency && in_array($_POST['set_priority'], $priority_options, true)) {
            $stmt = $conn->prepare("UPDATE incidents SET priority = ? WHERE incident_id = ?");
            $stmt->bind_param("si", $_POST['set_priority'], $id);
            $stmt->execute();

        } elseif (isset($_POST['assign']) && !$is_emergency && in_array($_POST['assign'], array_column($staff, 'full_name'), true)) {
            add_log($conn, $id, $staff_id, $incident['status'], mb_substr("Assigned to: " . $_POST['assign'] . ". " . $remarks, 0, 250));
        }

        header("Location: incident_details.php?id=$id");
        exit;
    }
}

$stmt = $conn->prepare("SELECT status_logs.*, users.full_name FROM status_logs LEFT JOIN users ON status_logs.changed_by = users.user_id WHERE incident_id = ? ORDER BY changed_at DESC, log_id DESC");
$stmt->bind_param("i", $id);
$stmt->execute();
$logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare("SELECT * FROM appointments WHERE incident_id = ? ORDER BY appt_date, appt_time");
$stmt->bind_param("i", $id);
$stmt->execute();
$appointments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$photo = $incident['photo'] ?? '';
$photo_path = "uploads/" . $photo;
$ext = strtolower(pathinfo($photo, PATHINFO_EXTENSION));

$has_blotter = false;
foreach (["Complainant", "Email Address", "Contact Number", "How to Contact", "Person to Blotter", "Witnesses", "Barangay Visit Plan"] as $k) {
    if (isset($info[$k])) $has_blotter = true;
}

$active = "dashboard";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Incident Details - Barangay Staff</title>
  <link rel="stylesheet" href="resident_style.css">
  <link rel="stylesheet" href="staff_style.css?v=5">
</head>
<body>

<?php include "staff_sidebar.php"; ?>

<div class="staff-wrapper">
  <a href="staff_dashboard.php" class="btn btn-light">&larr; Back to Incidents</a>
  <div class="content-header" style="display:flex; justify-content:space-between; align-items:center; margin-top:20px;">
    <h1>
      <?php echo $ref; ?> &bull; <?php echo htmlspecialchars($incident['category']); ?>
      <?php if ($is_emergency): ?><span class="emergency-badge" style="font-size:12px;">EMERGENCY</span><?php endif; ?>
    </h1>
    <span class="status-badge <?php echo badge($incident['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $incident['status'])); ?></span>
  </div>

  <div style="margin-bottom:15px;">
    <a href="export_cases_xml.php?id=<?php echo $id; ?>" target="_blank" class="btn btn-light">Print view (XML)</a>
    <a href="export_cases_xml.php?id=<?php echo $id; ?>&amp;download=1" class="btn btn-light">Download XML</a>
  </div>

  <div class="view-report-grid">

    <!-- ================= LEFT: what the resident sent ================= -->
    <div class="stack">

      <div class="card">
        <h3>Incident details</h3>
        <?php if (!empty($info['Specific Type'])): ?>
          <div class="detail-group"><div class="detail-label">Specific type</div><div class="detail-value"><?php echo htmlspecialchars($info['Specific Type']); ?></div></div>
        <?php endif; ?>
        <?php if ($parsed['text'] !== ''): ?>
          <div class="detail-group"><div class="detail-label">Description</div><div class="detail-value"><?php echo htmlspecialchars($parsed['text']); ?></div></div>
        <?php endif; ?>
        <div class="detail-group"><div class="detail-label">Location</div><div class="detail-value"><?php echo htmlspecialchars($incident['location']); ?></div></div>
        <div class="detail-group"><div class="detail-label">Inside Malagasang 1D</div><div class="detail-value"><?php echo htmlspecialchars($incident['inside_malagasang'] ?? 'Yes'); ?></div></div>
        <?php if ($is_emergency): ?>
          <div class="detail-group"><div class="detail-label">Reported (automatic)</div><div class="detail-value"><?php echo htmlspecialchars($incident['created_at']); ?></div></div>
        <?php else: ?>
          <div class="detail-group"><div class="detail-label">Happened on (entered by resident)</div><div class="detail-value"><?php echo htmlspecialchars(!empty($incident['date_time']) ? $incident['date_time'] : $incident['created_at']); ?></div></div>
          <div class="detail-group"><div class="detail-label">Reported</div><div class="detail-value"><?php echo htmlspecialchars($incident['created_at']); ?></div></div>
        <?php endif; ?>
        <div class="detail-group"><div class="detail-label">Priority</div><div class="detail-value"><?php echo htmlspecialchars($current_priority); ?></div></div>
        <div class="detail-group"><div class="detail-label">Ambulance</div><div class="detail-value"><?php echo htmlspecialchars(str_replace('_', ' ', $incident['ambulance_status'] ?? 'none')); ?></div></div>
      </div>

      <div class="card">
        <h3>Reporter</h3>
        <?php if (!empty($incident['full_name'])): ?>
          <div class="detail-value"><?php echo htmlspecialchars($incident['full_name']); ?></div>
          <div class="detail-label"><?php echo htmlspecialchars($incident['email'] ?? ''); ?></div>
        <?php else: ?>
          <div class="detail-value">Guest (no account)</div>
        <?php endif; ?>
        <?php if ($contact['phone'] != ''): ?>
          <div class="detail-label" style="margin-top:8px;">Mobile: <?php echo htmlspecialchars($contact['phone']); ?></div>
          <a href="tel:<?php echo htmlspecialchars(preg_replace('/[^0-9+]/', '', $contact['phone'])); ?>" class="btn" style="margin-top:8px;">Call back</a>
        <?php endif; ?>
      </div>

      <?php if ($has_blotter): ?>
      <div class="card">
        <h3>Blotter details</h3>
        <?php foreach (["Complainant", "Email Address", "Contact Number", "How to Contact", "Person to Blotter", "Witnesses", "Barangay Visit Plan"] as $k): ?>
          <?php if (isset($info[$k])): ?>
            <div class="detail-group"><div class="detail-label"><?php echo $k; ?></div><div class="detail-value"><?php echo htmlspecialchars($info[$k]); ?></div></div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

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

      <?php if (count($appointments) > 0): ?>
      <div class="card">
        <h3>Scheduled meetings</h3>
        <?php if ($contact['method'] != '' || $contact['email'] != '' || $contact['phone'] != ''): ?>
          <p class="note-text">
            Resident prefers: <b><?php echo htmlspecialchars($contact['method'] != '' ? $contact['method'] : 'not stated'); ?></b>.
            Use the buttons to send the meeting details.
          </p>
        <?php endif; ?>

        <?php foreach ($appointments as $a): ?>
          <?php
            $msg    = st_meeting_message($ref, $incident['category'], $a['appt_date'], $a['appt_time'], $a['reason']);
            $prefer = strtolower($contact['method']);
            $digits = preg_replace('/[^0-9+]/', '', $contact['phone']);
          ?>
          <div class="appt-item">
            <b><?php echo date("F j, Y", strtotime($a['appt_date'])); ?> at <?php echo date("g:i A", strtotime($a['appt_time'])); ?></b>
            <span class="status-badge <?php echo $a['status'] == 'scheduled' ? 'status-responding' : 'status-gray'; ?>" style="margin-left:6px;"><?php echo ucfirst($a['status']); ?></span><br>
            Reason: <?php echo htmlspecialchars($a['reason']); ?><br>

            <?php if ($a['status'] == 'scheduled'): ?>
              <?php if ($contact['email'] != ''): ?>
                <a class="btn <?php echo strpos($prefer, 'email') !== false ? '' : 'btn-light'; ?>"
                   href="mailto:<?php echo htmlspecialchars($contact['email']); ?>?subject=<?php echo rawurlencode("Barangay meeting - " . $ref); ?>&body=<?php echo rawurlencode($msg); ?>">Send by email</a>
              <?php endif; ?>
              <?php if ($digits != ''): ?>
                <a class="btn <?php echo (strpos($prefer, 'text') !== false || strpos($prefer, 'sms') !== false) ? '' : 'btn-light'; ?>"
                   href="sms:<?php echo htmlspecialchars($digits); ?>?body=<?php echo rawurlencode($msg); ?>">Send by text</a>
                <a class="btn <?php echo strpos($prefer, 'call') !== false ? '' : 'btn-light'; ?>"
                   href="tel:<?php echo htmlspecialchars($digits); ?>">Call</a>
              <?php endif; ?>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Cancel this meeting?');">
                <input type="hidden" name="appointment_id" value="<?php echo (int)$a['appointment_id']; ?>">
                <button type="submit" name="action" value="cancel_appt" class="btn btn-light" style="padding:5px 10px; font-size:12px; margin-top:6px;">Cancel meeting</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div>

    <!-- ================= RIGHT: staff actions ================= -->
    <div class="stack">

      <div class="card">
        <h3>Update</h3>
        <form method="POST">

          <label class="field-label">Remarks (visible to reporter, optional)</label>
          <textarea name="remarks" rows="3" maxlength="200" placeholder="Type a remark, then click a Status or Assign option"></textarea>

          <span class="opt-label">Status</span>
          <div class="opt-row">
            <?php foreach ($statuses as $value => $label): ?>
              <button type="submit" name="set_status" value="<?php echo $value; ?>" class="btn <?php if ($incident['status'] != $value) echo 'btn-light'; ?>"><?php echo $label; ?></button>
            <?php endforeach; ?>
          </div>

          <span class="opt-label">Ambulance</span>
          <div class="opt-row">
            <?php foreach ($ambulance as $value => $label): ?>
              <button type="submit" name="set_ambulance" value="<?php echo $value; ?>" class="btn <?php if (($incident['ambulance_status'] ?? 'none') != $value) echo 'btn-light'; ?>"><?php echo $label; ?></button>
            <?php endforeach; ?>
          </div>

          <?php if (!$is_emergency): ?>
          <span class="opt-label">Priority</span>
          <div class="opt-row">
            <?php foreach ($priority_options as $p): ?>
              <button type="submit" name="set_priority" value="<?php echo htmlspecialchars($p); ?>" class="btn <?php if ($current_priority != $p) echo 'btn-light'; ?>"><?php echo htmlspecialchars($p); ?></button>
            <?php endforeach; ?>
          </div>

          <span class="opt-label">Assign responder</span>
          <div class="opt-row">
            <?php foreach ($staff as $s): ?>
              <button type="submit" name="assign" value="<?php echo htmlspecialchars($s['full_name']); ?>" class="btn btn-light"><?php echo htmlspecialchars($s['full_name']); ?></button>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

          <span class="opt-label">Mark this report as</span>
          <div class="opt-row">
            <?php if ($is_emergency): ?>
              <button type="submit" name="mark" value="invalid" class="btn btn-light">False report</button>
            <?php else: ?>
              <button type="submit" name="mark" value="invalid" class="btn btn-light">Invalid</button>
              <button type="submit" name="mark" value="duplicate" class="btn btn-light">Duplicate</button>
              <button type="submit" name="mark" value="outside_area" class="btn btn-light">Outside area</button>
            <?php endif; ?>
          </div>

        </form>
      </div>

      <?php if (!$is_emergency): ?>
      <div class="card">
        <h3>Schedule a meeting</h3>
        <p class="note-text">For cases that need the resident to come to the barangay (e.g. blotter). Just fill in the date, time and reason.</p>

        <?php if ($error != ""): ?>
          <div class="info-box" style="background:#fff5f5; border-color:#feb2b2; color:#c53030;"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST">
          <label class="field-label">Date</label>
          <input type="date" name="appt_date" min="<?php echo date('Y-m-d'); ?>" required>

          <label class="field-label">Time</label>
          <input type="time" name="appt_time" required>

          <label class="field-label">Reason</label>
          <input type="text" name="reason" maxlength="150" placeholder="e.g. Blotter hearing with both parties" required>

          <button type="submit" name="action" value="schedule" class="btn btn-full">Save schedule</button>
        </form>
      </div>
      <?php endif; ?>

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