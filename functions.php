<?php
// Shared functions. Include this in every page:
//   require_once "db.php";
//   require_once "functions.php";

session_start();

// ---------- Login checks ----------
function require_login() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}

// Example: require_role("staff");
function require_role($role) {
    require_login();
    if ($_SESSION['role'] != $role) {
        die("Access denied.");
    }
}

// ---------- Queries ----------

// Resident submits a report
function add_incident($conn, $user_id, $category, $description, $location, $priority) {
    $ambulance = ($priority == "emergency") ? "requested" : "none";

    $stmt = $conn->prepare("INSERT INTO incidents (user_id, category, description, location, priority, ambulance_status) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isssss", $user_id, $category, $description, $location, $priority, $ambulance);
    $stmt->execute();

    $incident_id = $conn->insert_id;
    add_log($conn, $incident_id, $user_id, "pending", "Report submitted");
    return $incident_id;
}

// Resident's own reports
function get_my_incidents($conn, $user_id) {
    $stmt = $conn->prepare("SELECT * FROM incidents WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Staff sees all reports, emergencies first
// LEFT JOIN so reports from guests (user_id = NULL) are included
function get_all_incidents($conn) {
    $sql = "SELECT incidents.*, users.full_name
            FROM incidents LEFT JOIN users ON incidents.user_id = users.user_id
            ORDER BY priority = 'emergency' DESC, created_at DESC";
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

// Staff updates the status
function update_status($conn, $incident_id, $new_status, $staff_id, $remarks) {
    $stmt = $conn->prepare("UPDATE incidents SET status = ? WHERE incident_id = ?");
    $stmt->bind_param("si", $new_status, $incident_id);
    $stmt->execute();

    add_log($conn, $incident_id, $staff_id, $new_status, $remarks);
}

// Staff updates the ambulance status
function update_ambulance($conn, $incident_id, $ambulance_status) {
    $stmt = $conn->prepare("UPDATE incidents SET ambulance_status = ? WHERE incident_id = ?");
    $stmt->bind_param("si", $ambulance_status, $incident_id);
    $stmt->execute();
}

// Saves a status change (used for the resident's progress tracker)
function add_log($conn, $incident_id, $user_id, $status, $remarks) {
    $stmt = $conn->prepare("INSERT INTO status_logs (incident_id, changed_by, new_status, remarks) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iiss", $incident_id, $user_id, $status, $remarks);
    $stmt->execute();
}

// Progress history of one report
function get_logs($conn, $incident_id) {
    $stmt = $conn->prepare("SELECT * FROM status_logs WHERE incident_id = ? ORDER BY changed_at ASC");
    $stmt->bind_param("i", $incident_id);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// For the summary report / charts
function count_by_status($conn) {
    return $conn->query("SELECT status, COUNT(*) AS total FROM incidents GROUP BY status")->fetch_all(MYSQLI_ASSOC);
}