<?php
session_start();
include 'db.php';

// the login form is on the home page, so if someone opens login.php directly, send them there
if ($_SERVER['REQUEST_METHOD'] != 'POST') {
    header("Location: index.php");
    exit();
}

$email = trim($_POST['email']);
$password = $_POST['password'];

// find the account with this email
$stmt = $conn->prepare("SELECT user_id, full_name, password, role FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 1) {
    $user = $result->fetch_assoc();

    // check the password against the hashed one in the database
    if (password_verify($password, $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role'] = $user['role'];

        // send the user to their own dashboard (these pages are made by other members)
        if ($user['role'] == 'staff') {
            header("Location: staff_dashboard.php");
        } else {
            header("Location: resident_dashboard.php");
        }
        exit();
    }
}

// same message for wrong email or wrong password
header("Location: index.php?error=" . urlencode("Wrong email or password."));
exit();