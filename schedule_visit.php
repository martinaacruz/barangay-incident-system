<?php
require_once "db.php";
require_once "functions.php";

require_role("resident");

$user_id = (int)$_SESSION['user_id'];
$success_msg = "";
$error_msg = "";

$allowed_types = [
    'Blotter Mediation / Conciliation',
    'Incident Follow-up',
    'Submit Additional Evidence',
    'Barangay Clearance / Certification',
    'Talk to Barangay Official / Lupon',
    'Other'
];
$allowed_slots = [
    '8:00 AM - 9:00 AM',
    '9:00 AM - 10:00 AM',
    '10:00 AM - 11:00 AM',
    '1:00 PM - 2:00 PM',
    '2:00 PM - 3:00 PM',
    '3:00 PM - 4:00 PM'
];
$allowed_attendees = ['1 person', '2 people', '3+ people'];

$default_name = "";
$u_stmt = $conn->prepare("SELECT full_name, email FROM users WHERE user_id = ? LIMIT 1");
if ($u_stmt) {
    $u_stmt->bind_param("i", $user_id);
    $u_stmt->execute();
    $u_row = $u_stmt->get_result()->fetch_assoc();
    if ($u_row) {
        $default_name = trim((string)($u_row['full_name'] ?? ''));
    }
    $u_stmt->close();
}

function is_valid_visit_name(string $val, bool $allow_empty = false): bool {
    $trimmed = trim($val);
    if ($trimmed === '') {
        return $allow_empty;
    }
    if (preg_match('/[0-9]/', $trimmed)) {
        return false;
    }
    return (bool)preg_match('/^[\p{L}\s.\'\-\/,]+$/u', $trimmed);
}

function is_valid_visit_mobile(string $val): bool {
    $trimmed = trim($val);
    if ($trimmed === '') {
        return false;
    }
    if (!preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
        return false;
    }
    $digits = preg_replace('/\D+/', '', $trimmed);
    $isElevenPh = (strlen($digits) === 11 && strpos($digits, '09') === 0);
    $isTwelvePh = (strlen($digits) === 12 && strpos($digits, '639') === 0);
    $isTenPh = (strlen($digits) === 10 && strpos($digits, '9') === 0);
    return ($isElevenPh || $isTwelvePh || $isTenPh);
}

function format_incident_status_label(string $status): string {
    $s = strtolower(trim($status));
    if ($s === 'in_progress' || $s === 'in progress') {
        return 'In Progress';
    }
    if ($s === 'cancelled' || $s === 'canceled') {
        return 'Cancelled';
    }
    if ($s === 'resolved') {
        return 'Resolved';
    }
    return 'Pending';
}

function is_emergency_incident_row(array $row): bool {
    if (!empty($row['is_emergency']) && (int)$row['is_emergency'] === 1) {
        return true;
    }
    if (strtolower(trim((string)($row['category'] ?? ''))) === 'emergency') {
        return true;
    }
    if (strpos((string)($row['description'] ?? ''), 'EMERGENCY') !== false) {
        return true;
    }
    return false;
}

function report_has_active_visit(mysqli $conn, int $user_id, int $incident_id): bool {
    $chk = $conn->prepare(
        "SELECT schedule_id FROM visit_schedules
         WHERE user_id = ? AND incident_id = ?
           AND LOWER(TRIM(status)) != 'cancelled'
         LIMIT 1"
    );
    if (!$chk) {
        return false;
    }
    $chk->bind_param("ii", $user_id, $incident_id);
    $chk->execute();
    $exists = (bool)$chk->get_result()->fetch_assoc();
    $chk->close();
    return $exists;
}

// Handle actions from View panel: update pending schedule, emergency reschedule approved schedule, or cancel pending schedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['schedule_action'])) {
    $action = trim((string)$_POST['schedule_action']);
    $sched_id = (int)($_POST['schedule_id'] ?? 0);

    $sel_stmt = $conn->prepare("SELECT * FROM visit_schedules WHERE schedule_id = ? AND user_id = ? LIMIT 1");
    $current_sched = null;
    if ($sel_stmt) {
        $sel_stmt->bind_param("ii", $sched_id, $user_id);
        $sel_stmt->execute();
        $current_sched = $sel_stmt->get_result()->fetch_assoc();
        $sel_stmt->close();
    }

    if (!$current_sched) {
        $error_msg = "Visit schedule not found.";
    } else {
        $cur_status = strtolower(trim((string)($current_sched['status'] ?? 'pending')));

        if ($action === 'cancel_pending') {
            if ($cur_status !== 'pending') {
                $error_msg = "Only pending visit schedules can be cancelled directly.";
            } else {
                $c_stmt = $conn->prepare("UPDATE visit_schedules SET status = 'cancelled' WHERE schedule_id = ? AND user_id = ? AND status = 'pending'");
                if ($c_stmt) {
                    $c_stmt->bind_param("ii", $sched_id, $user_id);
                    $c_stmt->execute();
                    if ($c_stmt->affected_rows > 0) {
                        $success_msg = "Visit schedule cancelled.";
                    }
                    $c_stmt->close();
                }
            }
        } elseif ($action === 'update_pending') {
            $new_date = trim((string)($_POST['new_visit_date'] ?? ''));
            $new_slot = trim((string)($_POST['new_time_slot'] ?? ''));

            if ($cur_status !== 'pending') {
                $error_msg = "This schedule is no longer pending, so its date and time cannot be edited directly.";
            } elseif ($new_date === '' || $new_date < date('Y-m-d')) {
                $error_msg = "Please choose today or a future date for your updated schedule.";
            } elseif (!in_array($new_slot, $allowed_slots, true)) {
                $error_msg = "Please choose a valid time slot.";
            } else {
                $u_upd = $conn->prepare("UPDATE visit_schedules SET visit_date = ?, time_slot = ? WHERE schedule_id = ? AND user_id = ? AND status = 'pending'");
                if ($u_upd) {
                    $u_upd->bind_param("ssii", $new_date, $new_slot, $sched_id, $user_id);
                    if ($u_upd->execute() && $u_upd->affected_rows > 0) {
                        $success_msg = "Pending visit schedule updated to {$new_date} ({$new_slot}).";
                    } else {
                        $error_msg = "Could not update the visit schedule.";
                    }
                    $u_upd->close();
                }
            }
        } elseif ($action === 'emergency_reschedule') {
            $em_date = trim((string)($_POST['emergency_visit_date'] ?? ''));
            $em_slot = trim((string)($_POST['emergency_time_slot'] ?? ''));
            $em_reason = trim((string)($_POST['emergency_reason'] ?? ''));

            if ($cur_status !== 'approved') {
                $error_msg = "Emergency reschedule is only available for approved schedules.";
            } elseif ($em_date === '' || $em_date < date('Y-m-d')) {
                $error_msg = "Please choose today or a future date for your emergency reschedule request.";
            } elseif (!in_array($em_slot, $allowed_slots, true)) {
                $error_msg = "Please choose a valid time slot for your emergency reschedule request.";
            } elseif ($em_reason === '') {
                $error_msg = "Please briefly state the emergency reason so staff can review and re-approve your new time.";
            } else {
                $prev_note = trim((string)($current_sched['notes'] ?? ''));
                $prev_slot_info = "Previous approved slot: {$current_sched['visit_date']} ({$current_sched['time_slot']}).";
                $em_entry = "[EMERGENCY RESCHEDULE REQUEST -> {$em_date} {$em_slot}] Reason: {$em_reason} ({$prev_slot_info})";
                $merged_notes = ($prev_note !== '') ? ($prev_note . "\n" . $em_entry) : $em_entry;

                $em_upd = $conn->prepare(
                    "UPDATE visit_schedules
                     SET visit_date = ?, time_slot = ?, notes = ?, status = 'pending'
                     WHERE schedule_id = ? AND user_id = ? AND status = 'approved'"
                );
                if ($em_upd) {
                    $em_upd->bind_param("sssii", $em_date, $em_slot, $merged_notes, $sched_id, $user_id);
                    if ($em_upd->execute() && $em_upd->affected_rows > 0) {
                        $success_msg = "Emergency reschedule submitted for {$em_date} ({$em_slot}). Status is now Pending staff re-approval.";
                    } else {
                        $error_msg = "Could not submit emergency reschedule request.";
                    }
                    $em_upd->close();
                }
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $visitor_name = trim($_POST['visitor_name'] ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $purok_address = trim($_POST['purok_address'] ?? '');
    $visit_type = trim($_POST['visit_type'] ?? '');
    $incident_raw = trim($_POST['incident_id'] ?? '');
    $incident_id = ($incident_raw !== '' && ctype_digit($incident_raw) && (int)$incident_raw > 0) ? (int)$incident_raw : null;
    $respondent_name = trim($_POST['respondent_name'] ?? '');
    $attendees_count = trim($_POST['attendees_count'] ?? '1 person');
    $visit_date = trim($_POST['visit_date'] ?? '');
    $time_slot = trim($_POST['time_slot'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (!in_array($attendees_count, $allowed_attendees, true)) {
        $attendees_count = '1 person';
    }

    $linked_report_invalid = false;
    $linked_report_is_emergency = false;
    $linked_report_already_scheduled = false;
    if ($incident_id !== null) {
        $v_stmt = $conn->prepare("SELECT status, category, description, is_emergency FROM incidents WHERE incident_id = ? AND user_id = ? LIMIT 1");
        if ($v_stmt) {
            $v_stmt->bind_param("ii", $incident_id, $user_id);
            $v_stmt->execute();
            $v_row = $v_stmt->get_result()->fetch_assoc();
            $v_stmt->close();
            if (!$v_row) {
                $linked_report_invalid = true;
            } elseif (is_emergency_incident_row($v_row)) {
                $linked_report_is_emergency = true;
            } else {
                $rep_status = strtolower(trim((string)($v_row['status'] ?? '')));
                if (in_array($rep_status, ['resolved', 'cancelled', 'canceled'], true)) {
                    $linked_report_invalid = true;
                } elseif (report_has_active_visit($conn, $user_id, $incident_id)) {
                    $linked_report_already_scheduled = true;
                }
            }
        }
    }

    if ($linked_report_is_emergency) {
        $error_msg = "Emergency reports cannot be scheduled for a barangay visit.";
    } elseif ($linked_report_invalid) {
        $error_msg = "Resolved or cancelled reports cannot be selected for a visit schedule.";
    } elseif ($linked_report_already_scheduled) {
        $error_msg = "This report already has an active scheduled visit. View that schedule below to manage or update it.";
    } elseif (!is_valid_visit_name($visitor_name, false)) {
        $error_msg = "Please enter a valid full name (letters only, no numbers).";
    } elseif (!is_valid_visit_mobile($contact_number)) {
        $error_msg = "Please enter a valid 11-digit contact number (e.g. 09289687169).";
    } elseif ($purok_address === '') {
        $error_msg = "Please enter your purok, street, or address.";
    } elseif (!in_array($visit_type, $allowed_types, true)) {
        $error_msg = "Please select a valid reason for scheduling a visit.";
    } elseif ($visit_type === 'Blotter Mediation / Conciliation' && !is_valid_visit_name($respondent_name, false)) {
        $error_msg = "Please enter a valid name for the other party / respondent (letters only, no numbers).";
    } elseif ($respondent_name !== '' && !is_valid_visit_name($respondent_name, true)) {
        $error_msg = "Other party name should contain letters only (no numbers).";
    } elseif ($visit_date === '' || $visit_date < date('Y-m-d')) {
        $error_msg = "Please select today or a future date for your barangay visit.";
    } elseif (!in_array($time_slot, $allowed_slots, true)) {
        $error_msg = "Please select a valid preferred time slot.";
    } else {
        $respondent_val = ($respondent_name !== '') ? $respondent_name : null;
        $notes_val = ($notes !== '') ? $notes : null;

        $ins_stmt = $conn->prepare(
            "INSERT INTO visit_schedules (user_id, incident_id, visitor_name, contact_number, purok_address, visit_type, respondent_name, attendees_count, visit_date, time_slot, notes, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        if ($ins_stmt) {
            $ins_stmt->bind_param(
                "iisssssssss",
                $user_id,
                $incident_id,
                $visitor_name,
                $contact_number,
                $purok_address,
                $visit_type,
                $respondent_val,
                $attendees_count,
                $visit_date,
                $time_slot,
                $notes_val
            );
            try {
                if ($ins_stmt->execute()) {
                    $success_msg = "Your barangay visit schedule has been submitted and is pending staff confirmation.";
                } else {
                    $error_msg = "Database error: " . $ins_stmt->error;
                }
            } catch (mysqli_sql_exception $e) {
                $error_msg = "Could not save schedule due to a database field limit (" . $e->getMessage() . ").";
            }
            $ins_stmt->close();
        } else {
            $error_msg = "Database error: " . $conn->error;
        }
    }
}

// Fetch active non-emergency reports that do NOT already have a non-cancelled scheduled visit
$user_reports = [];
$r_stmt = $conn->prepare(
    "SELECT i.incident_id, i.category, i.description, i.is_emergency, i.status, i.created_at
     FROM incidents i
     WHERE i.user_id = ?
       AND LOWER(TRIM(i.status)) NOT IN ('resolved', 'cancelled', 'canceled')
       AND COALESCE(i.is_emergency, 0) != 1
       AND LOWER(TRIM(i.category)) != 'emergency'
       AND COALESCE(i.description, '') NOT LIKE '%EMERGENCY%'
       AND NOT EXISTS (
         SELECT 1 FROM visit_schedules vs
         WHERE vs.incident_id = i.incident_id
           AND vs.user_id = i.user_id
           AND LOWER(TRIM(vs.status)) != 'cancelled'
       )
     ORDER BY i.created_at DESC, i.incident_id DESC"
);
if ($r_stmt) {
    $r_stmt->bind_param("i", $user_id);
    $r_stmt->execute();
    $r_res = $r_stmt->get_result();
    while ($row = $r_res->fetch_assoc()) {
        if (!is_emergency_incident_row($row)) {
            $user_reports[] = $row;
        }
    }
    $r_stmt->close();
}

$available_incident_ids = array_map(static fn($r) => (int)$r['incident_id'], $user_reports);
$preselected_incident_id = isset($_GET['incident_id']) ? (int)$_GET['incident_id'] : 0;
if ($preselected_incident_id > 0 && !in_array($preselected_incident_id, $available_incident_ids, true)) {
    $preselected_incident_id = 0;
}

$my_schedules = [];
$s_stmt = $conn->prepare("SELECT * FROM visit_schedules WHERE user_id = ? ORDER BY visit_date DESC, schedule_id DESC");
if ($s_stmt) {
    $s_stmt->bind_param("i", $user_id);
    $s_stmt->execute();
    $s_res = $s_stmt->get_result();
    while ($row = $s_res->fetch_assoc()) {
        $my_schedules[] = $row;
    }
    $s_stmt->close();
}

function schedule_status_badge_class(string $status): string {
    switch (strtolower(trim($status))) {
        case 'approved':
        case 'completed':
            return 'sched-badge-approved';
        case 'rescheduled':
            return 'sched-badge-rescheduled';
        case 'cancelled':
            return 'sched-badge-cancelled';
        default:
            return 'sched-badge-pending';
    }
}

function schedule_status_helper_text(string $status): string {
    switch (strtolower(trim($status))) {
        case 'approved':
            return 'Confirmed by barangay staff. Please arrive on time.';
        case 'completed':
            return 'Visit completed.';
        case 'rescheduled':
            return 'Updated/rescheduled by staff—click View for details.';
        case 'cancelled':
            return 'This visit schedule was cancelled.';
        default:
            return 'Waiting for barangay staff review and approval.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Schedule Visit - Barangay Malagasang 1-D</title>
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
        <li><a href="schedule_visit.php" class="active">Schedule Visit</a></li>
        <li><a href="my_reports.php">My Reports</a></li>
      </ul>
      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
      </div>
    </aside>

    <main class="main-content" onclick="closeSidebarIfOpen()">
      <div class="form-page-wrapper schedule-shell">

        <div class="content-header schedule-header">
          <h1>Schedule a Barangay Visit</h1>
          <p>Book a visit to the barangay hall for blotter mediation, incident follow-ups, or assistance.</p>
        </div>

        <?php if ($success_msg !== ''): ?>
          <div class="alert-banner-success">
            <?php echo htmlspecialchars($success_msg); ?>
          </div>
        <?php endif; ?>

        <?php if ($error_msg !== ''): ?>
          <div class="alert-banner-error">
            <?php echo htmlspecialchars($error_msg); ?>
          </div>
        <?php endif; ?>

        <form method="POST" id="scheduleVisitForm">
          <div class="schedule-card">
            <h2 class="schedule-section-title">1. Resident &amp; Visit Details</h2>

            <div class="schedule-grid-2">
              <div class="form-group">
                <label for="visitorNameInput">Full name</label>
                <input type="text" id="visitorNameInput" name="visitor_name" class="form-control" value="<?php echo htmlspecialchars($default_name); ?>" placeholder="Your full name" required>
                <div id="errVisitorName" class="field-error-msg">You should input a valid name (letters only, no numbers).</div>
              </div>

              <div class="form-group">
                <label for="contactNumberInput">Contact number</label>
                <input type="text" id="contactNumberInput" name="contact_number" class="form-control" placeholder="e.g. 09289687169" required>
                <div id="errContactNumber" class="field-error-msg">You should input a valid 11-digit contact number (e.g. 09289687169).</div>
              </div>

              <div class="form-group">
                <label for="purokAddressInput">Purok / Street / Address</label>
                <input type="text" id="purokAddressInput" name="purok_address" class="form-control" placeholder="e.g. Purok 3, Malagasang 1-D" required>
              </div>

              <div class="form-group">
                <label for="attendeesCountSelect">Number of attendees</label>
                <select id="attendeesCountSelect" name="attendees_count" class="form-control">
                  <option value="1 person" selected>1 person (Just me)</option>
                  <option value="2 people">2 people</option>
                  <option value="3+ people">3+ people</option>
                </select>
              </div>

              <div class="form-group">
                <label for="visitTypeSelect">Reason for scheduling a visit</label>
                <select id="visitTypeSelect" name="visit_type" class="form-control" onchange="toggleRespondentField()" required>
                  <option value="">Select reason for visit</option>
                  <option value="Blotter Mediation / Conciliation">Blotter Mediation / Conciliation</option>
                  <option value="Incident Follow-up">Incident Follow-up</option>
                  <option value="Submit Additional Evidence">Submit Additional Evidence</option>
                  <option value="Barangay Clearance / Certification">Barangay Clearance / Certification</option>
                  <option value="Talk to Barangay Official / Lupon">Talk to Barangay Official / Lupon</option>
                  <option value="Other">Other</option>
                </select>
              </div>

              <div class="form-group">
                <label for="incidentRefSelect">Related report reference (optional)</label>
                <select id="incidentRefSelect" name="incident_id" class="form-control">
                  <option value="">Not linked to a specific report</option>
                  <?php foreach ($user_reports as $rep): ?>
                    <?php
                      $ref_code = 'REF-' . str_pad((string)$rep['incident_id'], 4, '0', STR_PAD_LEFT);
                      $status_label = format_incident_status_label((string)($rep['status'] ?? 'pending'));
                      $label = $ref_code . ' • ' . $rep['category'] . ' (' . $status_label . ')';
                      $selected_attr = ($preselected_incident_id === (int)$rep['incident_id']) ? ' selected' : '';
                    ?>
                    <option value="<?php echo (int)$rep['incident_id']; ?>"<?php echo $selected_attr; ?>>
                      <?php echo htmlspecialchars($label); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="field-subnote">Shows eligible non-emergency reports without an existing visit schedule. Emergency, resolved, cancelled, or already-scheduled reports are hidden.</div>
              </div>
            </div>

            <div id="respondentFieldBox" class="respondent-box">
              <div class="form-group no-margin-bottom">
                <label for="respondentNameInput">Other party / Respondent name (for mediation)</label>
                <input type="text" id="respondentNameInput" name="respondent_name" class="form-control" placeholder="Full name of the other party involved">
                <div id="errRespondentName" class="field-error-msg">You should input a valid name (letters only, no numbers).</div>
              </div>
            </div>

            <div class="schedule-grid-2">
              <div class="form-group">
                <label for="visitDateInput">Preferred date</label>
                <input type="date" id="visitDateInput" name="visit_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
              </div>

              <div class="form-group">
                <label for="timeSlotSelect">Preferred time slot</label>
                <select id="timeSlotSelect" name="time_slot" class="form-control" required>
                  <option value="">Select preferred time slot</option>
                  <option value="8:00 AM - 9:00 AM">8:00 AM - 9:00 AM</option>
                  <option value="9:00 AM - 10:00 AM">9:00 AM - 10:00 AM</option>
                  <option value="10:00 AM - 11:00 AM">10:00 AM - 11:00 AM</option>
                  <option value="1:00 PM - 2:00 PM">1:00 PM - 2:00 PM</option>
                  <option value="2:00 PM - 3:00 PM">2:00 PM - 3:00 PM</option>
                  <option value="3:00 PM - 4:00 PM">3:00 PM - 4:00 PM</option>
                </select>
              </div>
            </div>

            <div class="form-group no-margin-bottom">
              <label for="visitNotesTextarea">Additional notes / purpose of meeting (optional)</label>
              <textarea id="visitNotesTextarea" name="notes" rows="3" class="form-control" placeholder="Share any helpful details for the barangay staff..."></textarea>
            </div>
          </div>

          <div class="schedule-form-actions">
            <a href="resident_dashboard.php" class="btn-secondary-light">Cancel</a>
            <button type="submit" class="btn-primary-navy">Submit Visit Schedule</button>
          </div>
        </form>

        <div class="schedule-card">
          <h2 class="schedule-section-title">2. My Scheduled Visits</h2>
          <?php if (empty($my_schedules)): ?>
            <p class="schedule-empty-text">You have no scheduled barangay visits yet.</p>
          <?php else: ?>
            <div class="schedule-table-wrap">
              <table class="schedule-table">
                <thead>
                  <tr>
                    <th>Date &amp; Time</th>
                    <th>Reason &amp; Details</th>
                    <th>Report Ref</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($my_schedules as $sc): ?>
                    <?php
                      $st_raw = strtolower(trim((string)($sc['status'] ?? 'pending')));
                      $st_label = ucfirst($st_raw !== '' ? $st_raw : 'pending');
                      $sched_payload = [
                          'schedule_id' => (int)$sc['schedule_id'],
                          'visitor_name' => (string)($sc['visitor_name'] ?? ''),
                          'contact_number' => (string)($sc['contact_number'] ?? ''),
                          'purok_address' => (string)($sc['purok_address'] ?? ''),
                          'visit_type' => (string)($sc['visit_type'] ?? ''),
                          'respondent_name' => (string)($sc['respondent_name'] ?? ''),
                          'attendees_count' => (string)($sc['attendees_count'] ?? '1 person'),
                          'visit_date' => (string)($sc['visit_date'] ?? ''),
                          'time_slot' => (string)($sc['time_slot'] ?? ''),
                          'notes' => (string)($sc['notes'] ?? ''),
                          'staff_remarks' => (string)($sc['staff_remarks'] ?? ''),
                          'status' => $st_raw,
                          'status_label' => $st_label,
                          'incident_ref' => !empty($sc['incident_id']) ? ('REF-' . str_pad((string)$sc['incident_id'], 4, '0', STR_PAD_LEFT)) : 'None',
                          'incident_id' => !empty($sc['incident_id']) ? (int)$sc['incident_id'] : 0
                      ];
                    ?>
                    <tr>
                      <td>
                        <strong><?php echo htmlspecialchars($sc['visit_date']); ?></strong><br>
                        <span class="schedule-slot-sub"><?php echo htmlspecialchars($sc['time_slot']); ?></span><br>
                        <span class="schedule-slot-sub"><?php echo htmlspecialchars((string)($sc['attendees_count'] ?? '1 person')); ?></span>
                      </td>
                      <td>
                        <strong><?php echo htmlspecialchars($sc['visit_type']); ?></strong>
                        <?php if (!empty($sc['respondent_name'])): ?>
                          <br><span class="schedule-respondent-sub">With: <?php echo htmlspecialchars($sc['respondent_name']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($sc['purok_address'])): ?>
                          <br><span class="schedule-respondent-sub">Address: <?php echo htmlspecialchars($sc['purok_address']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($sc['contact_number'])): ?>
                          <br><span class="schedule-respondent-sub">Contact: <?php echo htmlspecialchars($sc['contact_number']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($sc['notes'])): ?>
                          <br><span class="schedule-respondent-sub">Notes: <?php echo htmlspecialchars($sc['notes']); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($sc['staff_remarks'])): ?>
                          <br><span class="schedule-respondent-sub"><strong>Staff Remarks:</strong> <?php echo htmlspecialchars($sc['staff_remarks']); ?></span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <?php if (!empty($sc['incident_id'])): ?>
                          <a href="view_report.php?id=<?php echo (int)$sc['incident_id']; ?>" class="schedule-ref-link">
                            REF-<?php echo str_pad((string)$sc['incident_id'], 4, '0', STR_PAD_LEFT); ?>
                          </a>
                        <?php else: ?>
                          <span class="schedule-dash-muted">&mdash;</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="sched-badge <?php echo schedule_status_badge_class($st_raw); ?>">
                          <?php echo htmlspecialchars($st_label); ?>
                        </span><br>
                        <span class="schedule-slot-sub"><?php echo htmlspecialchars(schedule_status_helper_text($st_raw)); ?></span>
                      </td>
                      <td>
                        <button
                          type="button"
                          class="btn-view-report"
                          data-schedule="<?php echo htmlspecialchars(json_encode($sched_payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>"
                          onclick="openScheduleViewModalFromBtn(this)">
                          View
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>

      </div>
    </main>
  </div>

  <!-- Visit Details & Reschedule Modal -->
  <div id="scheduleViewModal" class="schedule-modal-overlay" onclick="closeScheduleViewModal(event)">
    <div class="schedule-modal-card" onclick="event.stopPropagation()">
      <div class="schedule-modal-head">
        <h3>Scheduled Visit Details</h3>
        <button type="button" class="schedule-modal-close" onclick="closeScheduleViewModal()">&times;</button>
      </div>

      <div id="modalSchedSummary" class="schedule-modal-summary"></div>

      <!-- Editable Date & Time when Pending -->
      <div id="pendingEditSection" class="schedule-modal-section is-hidden">
        <h4>Change Date &amp; Time (Pending)</h4>
        <form method="POST">
          <input type="hidden" name="schedule_action" value="update_pending">
          <input type="hidden" name="schedule_id" id="pendingSchedIdInput">

          <div class="schedule-grid-2">
            <div class="form-group">
              <label for="pendingDateInput">New date</label>
              <input type="date" id="pendingDateInput" name="new_visit_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="form-group">
              <label for="pendingSlotInput">New time slot</label>
              <select id="pendingSlotInput" name="new_time_slot" class="form-control" required>
                <?php foreach ($allowed_slots as $slot): ?>
                  <option value="<?php echo htmlspecialchars($slot); ?>"><?php echo htmlspecialchars($slot); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="schedule-modal-actions-row">
            <button type="submit" class="btn-primary-navy">Save New Date &amp; Time</button>
          </div>
        </form>

        <form method="POST" onsubmit="return confirm('Cancel this pending visit schedule?');" class="schedule-modal-cancel-wrap">
          <input type="hidden" name="schedule_action" value="cancel_pending">
          <input type="hidden" name="schedule_id" id="cancelSchedIdInput">
          <button type="submit" class="btn-cancel-small">Cancel Pending Visit</button>
        </form>
      </div>

      <!-- Approved Notice + Emergency Reschedule Request -->
      <div id="approvedEmergencySection" class="schedule-modal-section is-hidden">
        <div class="schedule-approved-banner">
          This visit is already <strong>Approved</strong>. Standard date/time editing is locked unless you have an emergency.
        </div>

        <button type="button" class="btn-emergency-toggle" onclick="toggleEmergencyRescheduleBox()">
          Emergency Reschedule Request
        </button>

        <div id="emergencyRescheduleBox" class="emergency-reschedule-box is-hidden">
          <p class="emergency-reschedule-note">
            Submitting an emergency reschedule will change your status back to <strong>Pending</strong> so staff can confirm your new slot. For immediate emergencies, please contact emergency hotlines directly.
          </p>
          <form method="POST">
            <input type="hidden" name="schedule_action" value="emergency_reschedule">
            <input type="hidden" name="schedule_id" id="emergencySchedIdInput">

            <div class="schedule-grid-2">
              <div class="form-group">
                <label for="emergencyDateInput">Emergency new date</label>
                <input type="date" id="emergencyDateInput" name="emergency_visit_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" required>
              </div>
              <div class="form-group">
                <label for="emergencySlotInput">Emergency new time slot</label>
                <select id="emergencySlotInput" name="emergency_time_slot" class="form-control" required>
                  <?php foreach ($allowed_slots as $slot): ?>
                    <option value="<?php echo htmlspecialchars($slot); ?>"><?php echo htmlspecialchars($slot); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label for="emergencyReasonInput">Emergency reason</label>
              <textarea id="emergencyReasonInput" name="emergency_reason" rows="2" class="form-control" placeholder="Briefly explain why you need an emergency time change..." required></textarea>
            </div>

            <button type="submit" class="btn-emergency-send">Submit Emergency Reschedule</button>
          </form>
        </div>
      </div>

      <div id="lockedStatusSection" class="schedule-modal-section is-hidden">
        <p class="schedule-slot-sub">This schedule is <?php echo '<span id="lockedStatusText"></span>'; ?> and cannot be edited.</p>
      </div>
    </div>
  </div>

  <script>
    function toggleSidebar() {
      const sidebar = document.getElementById('sidebar');
      if (sidebar) sidebar.classList.toggle('open');
    }

    function closeSidebarIfOpen() {
      const sidebar = document.getElementById('sidebar');
      if (sidebar && sidebar.classList.contains('open')) {
        sidebar.classList.remove('open');
      }
    }

    function escapeHtml(text) {
      const div = document.createElement('div');
      div.textContent = text == null ? '' : String(text);
      return div.innerHTML;
    }

    function openScheduleViewModalFromBtn(btn) {
      if (!btn || !btn.dataset.schedule) return;
      let data = null;
      try {
        data = JSON.parse(btn.dataset.schedule);
      } catch (e) {
        return;
      }

      const modal = document.getElementById('scheduleViewModal');
      const summaryEl = document.getElementById('modalSchedSummary');
      const pendingSec = document.getElementById('pendingEditSection');
      const approvedSec = document.getElementById('approvedEmergencySection');
      const lockedSec = document.getElementById('lockedStatusSection');
      const emBox = document.getElementById('emergencyRescheduleBox');

      if (!modal || !summaryEl) return;

      const refHtml = data.incident_id
        ? `<a href="view_report.php?id=${encodeURIComponent(data.incident_id)}" class="schedule-ref-link">${escapeHtml(data.incident_ref)}</a>`
        : 'Not linked';

      summaryEl.innerHTML = `
        <div class="schedule-modal-row"><strong>Status:</strong> <span>${escapeHtml(data.status_label || data.status)}</span></div>
        <div class="schedule-modal-row"><strong>Date &amp; Time:</strong> <span>${escapeHtml(data.visit_date)} &bull; ${escapeHtml(data.time_slot)}</span></div>
        <div class="schedule-modal-row"><strong>Reason:</strong> <span>${escapeHtml(data.visit_type)}</span></div>
        <div class="schedule-modal-row"><strong>Related Report:</strong> <span>${refHtml}</span></div>
        <div class="schedule-modal-row"><strong>Visitor:</strong> <span>${escapeHtml(data.visitor_name)} (${escapeHtml(data.contact_number)})</span></div>
        <div class="schedule-modal-row"><strong>Address:</strong> <span>${escapeHtml(data.purok_address)}</span></div>
        <div class="schedule-modal-row"><strong>Attendees:</strong> <span>${escapeHtml(data.attendees_count)}</span></div>
        ${data.respondent_name ? `<div class="schedule-modal-row"><strong>Other Party:</strong> <span>${escapeHtml(data.respondent_name)}</span></div>` : ''}
        ${data.notes ? `<div class="schedule-modal-row"><strong>Notes:</strong> <span>${escapeHtml(data.notes).replace(/\n/g, '<br>')}</span></div>` : ''}
        ${data.staff_remarks ? `<div class="schedule-modal-row"><strong>Staff Remarks:</strong> <span>${escapeHtml(data.staff_remarks)}</span></div>` : ''}
      `;

      pendingSec.classList.add('is-hidden');
      approvedSec.classList.add('is-hidden');
      lockedSec.classList.add('is-hidden');
      if (emBox) emBox.classList.add('is-hidden');

      const st = String(data.status || '').toLowerCase();
      if (st === 'pending') {
        pendingSec.classList.remove('is-hidden');
        document.getElementById('pendingSchedIdInput').value = data.schedule_id;
        document.getElementById('cancelSchedIdInput').value = data.schedule_id;
        document.getElementById('pendingDateInput').value = data.visit_date;
        document.getElementById('pendingSlotInput').value = data.time_slot;
      } else if (st === 'approved') {
        approvedSec.classList.remove('is-hidden');
        document.getElementById('emergencySchedIdInput').value = data.schedule_id;
        document.getElementById('emergencyDateInput').value = data.visit_date;
        document.getElementById('emergencySlotInput').value = data.time_slot;
        const reasonInput = document.getElementById('emergencyReasonInput');
        if (reasonInput) reasonInput.value = '';
      } else {
        lockedSec.classList.remove('is-hidden');
        document.getElementById('lockedStatusText').textContent = data.status_label || st;
      }

      modal.classList.add('is-open');
    }

    function toggleEmergencyRescheduleBox() {
      const box = document.getElementById('emergencyRescheduleBox');
      if (box) box.classList.toggle('is-hidden');
    }

    function closeScheduleViewModal(event) {
      if (event && event.target && event.target.id !== 'scheduleViewModal') return;
      const modal = document.getElementById('scheduleViewModal');
      if (modal) modal.classList.remove('is-open');
    }

    function toggleRespondentField() {
      const typeSelect = document.getElementById('visitTypeSelect');
      const box = document.getElementById('respondentFieldBox');
      const input = document.getElementById('respondentNameInput');
      if (!typeSelect || !box || !input) return;

      if (typeSelect.value === 'Blotter Mediation / Conciliation') {
        box.style.display = 'block';
        input.required = true;
      } else {
        box.style.display = 'none';
        input.required = false;
        input.value = '';
        const errEl = document.getElementById('errRespondentName');
        if (errEl) errEl.style.display = 'none';
        input.classList.remove('input-invalid');
      }
    }

    function validateNameField(inputId, errorId, required) {
      const inputEl = document.getElementById(inputId);
      const errEl = document.getElementById(errorId);
      if (!inputEl || !errEl) return true;

      const trimmed = inputEl.value.trim();
      if (trimmed === '') {
        if (required) {
          errEl.textContent = 'You should input a valid name (letters only, no numbers).';
          errEl.style.display = 'block';
          inputEl.classList.add('input-invalid');
          return false;
        }
        errEl.style.display = 'none';
        inputEl.classList.remove('input-invalid');
        return true;
      }

      if (/\d/.test(trimmed) || !/^[A-Za-zÀ-ÖØ-öø-ÿ\s.'\-\/,]+$/.test(trimmed)) {
        errEl.textContent = 'You should input a valid name (letters only, no numbers).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      inputEl.classList.remove('input-invalid');
      return true;
    }

    function validateMobileField() {
      const inputEl = document.getElementById('contactNumberInput');
      const errEl = document.getElementById('errContactNumber');
      if (!inputEl || !errEl) return true;

      const trimmed = inputEl.value.trim();
      if (trimmed === '' || /[A-Za-z]/.test(trimmed) || !/^[0-9+\-\s()]+$/.test(trimmed)) {
        errEl.textContent = 'You should input a valid 11-digit contact number (e.g. 09289687169).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      const digits = trimmed.replace(/\D+/g, '');
      const validPh = (digits.length === 11 && digits.startsWith('09')) ||
                      (digits.length === 12 && digits.startsWith('639')) ||
                      (digits.length === 10 && digits.startsWith('9'));

      if (!validPh) {
        errEl.textContent = 'You should input a valid 11-digit contact number (e.g. 09289687169).';
        errEl.style.display = 'block';
        inputEl.classList.add('input-invalid');
        return false;
      }

      errEl.style.display = 'none';
      inputEl.classList.remove('input-invalid');
      return true;
    }

    document.addEventListener('DOMContentLoaded', () => {
      toggleRespondentField();

      const nameEl = document.getElementById('visitorNameInput');
      if (nameEl) {
        ['input', 'blur'].forEach(ev => nameEl.addEventListener(ev, () => validateNameField('visitorNameInput', 'errVisitorName', true)));
      }

      const respEl = document.getElementById('respondentNameInput');
      if (respEl) {
        ['input', 'blur'].forEach(ev => {
          respEl.addEventListener(ev, () => {
            const isMediation = document.getElementById('visitTypeSelect').value === 'Blotter Mediation / Conciliation';
            validateNameField('respondentNameInput', 'errRespondentName', isMediation);
          });
        });
      }

      const mobEl = document.getElementById('contactNumberInput');
      if (mobEl) {
        ['input', 'blur'].forEach(ev => mobEl.addEventListener(ev, validateMobileField));
      }

      const formEl = document.getElementById('scheduleVisitForm');
      if (formEl) {
        formEl.addEventListener('submit', (e) => {
          const isMediation = document.getElementById('visitTypeSelect').value === 'Blotter Mediation / Conciliation';
          const okName = validateNameField('visitorNameInput', 'errVisitorName', true);
          const okMob = validateMobileField();
          const okResp = isMediation ? validateNameField('respondentNameInput', 'errRespondentName', true) : true;

          if (!okName || !okMob || !okResp) {
            e.preventDefault();
          }
        });
      }
    });
  </script>
</body>
</html>