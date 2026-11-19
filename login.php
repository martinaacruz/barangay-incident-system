<?php
session_start();
include 'db.php';

if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$email = trim($_POST['email']);
$password = $_POST['password'];

$stmt = $conn->prepare("SELECT user_id, full_name, password, role FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 1) {
    $user = $result->fetch_assoc();

    if (password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];

        if ($user['role'] == 'staff') {
            header("Location: staff_dashboard.php");
        } else {
            $resolved_toasts = [];
            $res_stmt = $conn->prepare("SELECT incident_id, category FROM incidents WHERE user_id = ? AND LOWER(TRIM(status)) = 'resolved' AND (resolved_notified = 0 OR resolved_notified IS NULL) ORDER BY incident_id DESC");
            if ($res_stmt) {
                $res_stmt->bind_param("i", $user['user_id']);
                $res_stmt->execute();
                $res_result = $res_stmt->get_result();
                while ($res_row = $res_result->fetch_assoc()) {
                    $resolved_toasts[] = [
                        'id' => (int)$res_row['incident_id'],
                        'ref_code' => 'REF-' . str_pad($res_row['incident_id'], 4, '0', STR_PAD_LEFT),
                        'category' => $res_row['category'] ?? 'Incident'
                    ];
                }
                $res_stmt->close();
            }

            if (!empty($resolved_toasts)) {
                $mark_stmt = $conn->prepare("UPDATE incidents SET resolved_notified = 1 WHERE user_id = ? AND LOWER(TRIM(status)) = 'resolved' AND (resolved_notified = 0 OR resolved_notified IS NULL)");
                if ($mark_stmt) {
                    $mark_stmt->bind_param("i", $user['user_id']);
                    $mark_stmt->execute();
                    $mark_stmt->close();
                }
            }

            $_SESSION['resolved_login_toasts'] = $resolved_toasts;

            header("Location: resident_dashboard.php");
        }
        exit();
    }
}

header("Location: index.php?error=" . urlencode("Wrong email or password."));
exit();