<?php
session_start();
include 'db.php';

$errors = []; // one error message per field
$step = 1;    // step 1 = verify the account, step 2 = type the new password

// step 2 only opens after the email and contact number were checked (good for 10 minutes)
if (isset($_SESSION['reset_user_id']) && time() - ($_SESSION['reset_time'] ?? 0) <= 600) {
    $step = 2;
} else {
    unset($_SESSION['reset_user_id'], $_SESSION['reset_time']);
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    // STEP 1: check if the email and contact number belong to the same account
    if ($action == 'verify') {
        $email = trim($_POST['email'] ?? '');
        $contact = trim($_POST['contact_number'] ?? '');

        if (($_SESSION['reset_tries'] ?? 0) >= 8) {
            // stops someone from guessing the contact number again and again
            $errors['general'] = "Too many wrong tries. Please try again later or ask the barangay staff for help.";
        } else {
            if ($email == "") {
                $errors['email'] = "Please enter your email.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = "Please enter a valid email.";
            }

            if (!preg_match('/^09[0-9]{9}$/', $contact)) {
                $errors['contact_number'] = "Contact number should be 11 digits, like 09123456789.";
            }

            if (count($errors) == 0) {
                // only resident accounts can be reset here, staff accounts are not included
                $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? AND contact_number = ? AND role = 'resident'");
                $stmt->bind_param("ss", $email, $contact);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows == 1) {
                    $user = $result->fetch_assoc();
                    session_regenerate_id(true);
                    $_SESSION['reset_user_id'] = $user['user_id'];
                    $_SESSION['reset_time'] = time();
                    $_SESSION['reset_tries'] = 0;
                    $step = 2;
                } else {
                    $_SESSION['reset_tries'] = ($_SESSION['reset_tries'] ?? 0) + 1;
                    // same message for both, so nobody can tell which emails are registered
                    $errors['general'] = "The email and contact number do not match any account.";
                }
            }
        }
    }

    // STEP 2: save the new password
    if ($action == 'reset' && $step == 2) {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $missing = [];
        if (strlen($password) < 8) $missing[] = "at least 8 characters";
        if (!preg_match('/[A-Z]/', $password)) $missing[] = "an uppercase letter";
        if (!preg_match('/[a-z]/', $password)) $missing[] = "a lowercase letter";
        if (count($missing) > 0) {
            $errors['password'] = "Password needs " . implode(", ", $missing) . ".";
        }

        if ($password != $confirm) {
            $errors['confirm_password'] = "Passwords do not match.";
        }

        if (count($errors) == 0) {
            // password is hashed, never saved as plain text
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ? AND role = 'resident'");
            $stmt->bind_param("si", $hashed, $_SESSION['reset_user_id']);

            if ($stmt->execute()) {
                unset($_SESSION['reset_user_id'], $_SESSION['reset_time'], $_SESSION['reset_tries']);
                header("Location: index.php?reset=1");
                exit();
            } else {
                $errors['general'] = "Something went wrong. Please try again.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Forgot Password - Barangay Malagasang 1D</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="home.css">
</head>
<body>

<div class="header">
    <h2>Barangay Malagasang 1D</h2>
    <div>
        <a href="index.php">Home</a>
    </div>
</div>

<div class="form-page">
    <div class="right">
        <h3>Forgot Password</h3>

<?php if ($step == 1): ?>

        <p class="small-note">Type the email and contact number you used when you registered.</p>

        <form id="verify-form" action="forgot_password.php" method="post" novalidate>
            <input type="hidden" name="action" value="verify">

            <div class="field">
                Email:<br>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                <small class="field-error" id="err_email"><?= htmlspecialchars($errors['email'] ?? '') ?></small>
            </div>

            <div class="field">
                Contact number:<br>
                <input type="text" id="contact_number" name="contact_number" placeholder="09123456789" value="<?= htmlspecialchars($_POST['contact_number'] ?? '') ?>">
                <small class="field-error" id="err_contact_number"><?= htmlspecialchars($errors['contact_number'] ?? '') ?></small>
            </div>

            <button type="submit">Continue</button>
            <small class="field-error" id="err_general"><?= htmlspecialchars($errors['general'] ?? '') ?></small>
        </form>

<?php else: ?>

        <p class="small-note">Account found. Type your new password.</p>

        <form id="reset-form" action="forgot_password.php" method="post" novalidate>
            <input type="hidden" name="action" value="reset">

            <div class="field">
                New password:<br>
                <input type="password" id="password" name="password">
                <span class="hint">At least 8 characters, with an uppercase and a lowercase letter.</span>
                <small class="field-error" id="err_password"><?= htmlspecialchars($errors['password'] ?? '') ?></small>
            </div>

            <div class="field">
                Confirm new password:<br>
                <input type="password" id="confirm_password" name="confirm_password">
                <small class="field-error" id="err_confirm_password"><?= htmlspecialchars($errors['confirm_password'] ?? '') ?></small>
            </div>

            <button type="submit">Change Password</button>
            <small class="field-error" id="err_general"><?= htmlspecialchars($errors['general'] ?? '') ?></small>
        </form>

<?php endif; ?>

        <p><a href="index.php">Back to login</a></p>
    </div>
</div>

<script>
// one error message per field. empty string means no error
var errors = {};

// put the message under its text field
function setError(field, message) {
    errors[field] = message;
    document.getElementById("err_" + field).textContent = message;
}

// stop the form from sending if there is still an error
function hasError(e) {
    for (var field in errors) {
        if (errors[field] != "") {
            e.preventDefault();
            return true;
        }
    }
    return false;
}

<?php if ($step == 1): ?>

function checkEmail() {
    var email = document.getElementById("email").value.trim();
    if (email == "") {
        setError("email", "Please enter your email.");
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setError("email", "Please enter a valid email.");
    } else {
        setError("email", "");
    }
}

function checkContact() {
    var contact = document.getElementById("contact_number").value.trim();
    if (!/^09[0-9]{9}$/.test(contact)) {
        setError("contact_number", "Contact number should be 11 digits, like 09123456789.");
    } else {
        setError("contact_number", "");
    }
}

document.getElementById("email").onblur = checkEmail;
document.getElementById("contact_number").onblur = checkContact;

document.getElementById("verify-form").onsubmit = function (e) {
    checkEmail();
    checkContact();
    hasError(e);
};

<?php else: ?>

function checkPassword() {
    var password = document.getElementById("password").value;
    var missing = [];

    if (password.length < 8) missing.push("at least 8 characters");
    if (!/[A-Z]/.test(password)) missing.push("an uppercase letter");
    if (!/[a-z]/.test(password)) missing.push("a lowercase letter");

    if (missing.length > 0) {
        setError("password", "Password needs " + missing.join(", ") + ".");
    } else {
        setError("password", "");
    }

    // if the confirm box already has something, check it again
    if (document.getElementById("confirm_password").value != "") {
        checkConfirm();
    }
}

function checkConfirm() {
    var password = document.getElementById("password").value;
    var confirm = document.getElementById("confirm_password").value;
    setError("confirm_password", password != confirm ? "Passwords do not match." : "");
}

document.getElementById("password").onblur = checkPassword;
document.getElementById("confirm_password").onblur = checkConfirm;

document.getElementById("reset-form").onsubmit = function (e) {
    checkPassword();
    checkConfirm();
    hasError(e);
};

<?php endif; ?>
</script>

</body>
</html>