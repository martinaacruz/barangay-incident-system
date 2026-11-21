<?php
require_once "db.php";
require_once "functions.php";
require_once "staff_functions.php";

header("Content-Type: application/json");

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') != 'staff') {
    http_response_code(401);
    echo "[]";
    exit;
}

$is_emergency = ST_EMERGENCY_SQL;

$result = $conn->query("SELECT incident_id, category, location, created_at, $is_emergency AS emergency
                        FROM incidents
                        WHERE status = 'pending'
                        ORDER BY $is_emergency DESC, created_at ASC
                        LIMIT 10");

$out = [];
while ($row = $result->fetch_assoc()) {
    $out[] = [
        "id"        => (int)$row['incident_id'],
        "ref"       => ref_code($conn, $row['incident_id']),
        "category"  => $row['category'],
        "location"  => $row['location'],
        "time"      => date("m/d/Y g:i A", strtotime($row['created_at'])),
        "emergency" => (bool)$row['emergency'],
    ];
}
echo json_encode($out);