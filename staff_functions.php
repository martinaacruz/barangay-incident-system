<?php
require_once __DIR__ . "/ref_helpers.php";

// ---------- scheduled meetings table
function st_ensure_tables($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS appointments (
        appointment_id INT AUTO_INCREMENT PRIMARY KEY,
        incident_id INT NOT NULL,
        scheduled_by INT NOT NULL,
        appt_date DATE NOT NULL,
        appt_time TIME NOT NULL,
        reason VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (incident_id)
    )");
}


function st_parse_description($desc) {
    $labels = ["Specific Type:", "Mobile:", "Complainant:", "Email Address:", "Contact Number:",
               "How to Contact:", "Person to Blotter:", "Witnesses:", "Barangay Visit Plan:",
               "Inside Barangay:", "Incident Time:", "Desc:"];
    $info = [];
    $text = [];

    foreach (explode('|', (string)$desc) as $seg) {
        $seg = trim($seg);
        if ($seg === '') continue;

        $matched = false;
        foreach ($labels as $label) {
            if (strpos($seg, $label) === 0) {
                $value = trim(substr($seg, strlen($label)));
                if ($label == "Desc:") {
                    $text[] = $value;
                } else {
                    $info[rtrim($label, ':')] = $value;
                }
                $matched = true;
                break;
            }
        }
        if (!$matched) $text[] = $seg;
    }
    return ["info" => $info, "text" => implode(' ', $text)];
}

// ---------- how to reach the reporter ----------
function st_contact($incident, $info) {
    $phone = $info['Contact Number'] ?? ($info['Mobile'] ?? '');
    $email = $info['Email Address'] ?? ($incident['email'] ?? '');
    if (stripos($phone, 'not provided') !== false) $phone = '';
    if (stripos($email, 'not provided') !== false) $email = '';

    return ["phone" => trim($phone), "email" => trim($email), "method" => $info['How to Contact'] ?? ''];
}

// ---------- priority choices (must match the resident forms) ----------
// Normal report form: Low / Moderate / High.   Emergency form: Urgent / Critical.
function st_priority_options($current, $is_emergency) {
    $options = $is_emergency ? ["Urgent", "Critical"] : ["Low", "Moderate", "High"];
    if ($current != '' && !in_array($current, $options, true)) {
        array_unshift($options, $current);      // old values (e.g. "Minor") are still kept
    }
    return $options;
}

// ---------- message to send to the resident about a meeting ----------
function st_meeting_message($ref, $category, $date, $time, $reason) {
    return "Barangay Malagasang 1-D: Your report $ref ($category) has a scheduled meeting on "
         . date("F j, Y", strtotime($date)) . " at " . date("g:i A", strtotime($time))
         . ". Reason: $reason. Please proceed to the Barangay Hall.";
}

// ---------- is it an emergency? ONE rule for every staff page ----------
// Emergency = sent from the Emergency form (is_emergency = 1 / "EMERGENCY" in the text).
const ST_EMERGENCY_SQL = "(incidents.is_emergency = 1 OR incidents.description LIKE '%EMERGENCY%')";

function st_is_emergency($row) {
    return ((int)($row['is_emergency'] ?? 0) === 1 || strpos((string)($row['description'] ?? ''), 'EMERGENCY') !== false);
}

// ---------- colour of the priority badge ----------
function st_priority_style($priority) {
    $p = strtolower(trim((string)$priority));
    if ($p === 'critical' || $p === 'high')    return "background:#fed7d7; color:#9b2c2c;";
    if ($p === 'urgent'   || $p === 'moderate') return "background:#feebc8; color:#9c4221;";
    return "background:#edf2f7; color:#2d3748;";
}

// ---------- every status staff can filter by ----------
function st_status_labels() {
    return ["pending" => "Pending", "in_progress" => "In Progress", "resolved" => "Resolved",
            "cancelled" => "Cancelled", "invalid" => "Invalid", "duplicate" => "Duplicate",
            "outside_area" => "Outside area"];
}

// ---------- run a prepared query and return the result ----------
function st_query($conn, $sql, $types, $params) {
    $stmt = $conn->prepare($sql);
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result();
}

// ---------- filters of the Record Cases page (also used by the XML export) ----------
// Reads status, from, to, q (and cat when $with_category is true) from the URL.
// Returns [where, types, params] for st_query().
function st_case_filters($conn, $with_category = false) {
    $where  = "1=1";
    $types  = "";
    $params = [];
    $status = $_GET['status'] ?? '';
    $from   = $_GET['from'] ?? '';
    $to     = $_GET['to'] ?? '';
    $q      = trim($_GET['q'] ?? '');
    $cat    = $_GET['cat'] ?? '';

    if ($status !== '') { $where .= " AND incidents.status = ?"; $types .= "s"; $params[] = $status; }
    if ($from !== '')   { $where .= " AND DATE(incidents.created_at) >= ?"; $types .= "s"; $params[] = $from; }
    if ($to !== '')     { $where .= " AND DATE(incidents.created_at) <= ?"; $types .= "s"; $params[] = $to; }

    if ($q !== '') {
        $like = "%" . $q . "%";
        $ref  = ref_lookup($conn, $q);            // 2026-0001, REF-2026-0001 or a plain id number
        if ($ref !== null) {
            $where .= " AND (incidents.incident_id = ? OR incidents.location LIKE ? OR incidents.description LIKE ? OR users.full_name LIKE ?)";
            $types .= "isss"; array_push($params, $ref, $like, $like, $like);
        } else {
            $where .= " AND (incidents.location LIKE ? OR incidents.description LIKE ? OR users.full_name LIKE ?)";
            $types .= "sss"; array_push($params, $like, $like, $like);
        }
    }

    if ($with_category && $cat !== '') {
        if ($cat === 'Other') {
            $where .= " AND incidents.category LIKE 'Other%'";
        } else {
            $where .= " AND incidents.category = ?";
            $types .= "s"; $params[] = $cat;
        }
    }
    return [$where, $types, $params];
}

function st_link($page, $changes) {
    return htmlspecialchars($page . "?" . http_build_query(array_merge($_GET, $changes)));
}