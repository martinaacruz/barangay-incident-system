<?php
include 'db.php';

$errors = []; // one error message per field

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $contact = trim($_POST['contact_number']);
    $resident_type = $_POST['resident_type'];
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    // checking the inputs again here, in case javascript is off
    if ($full_name == "") {
        $errors['full_name'] = "Please enter your full name.";
    }

    if ($email == "") {
        $errors['email'] = "Please enter your email.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = "Please enter a valid email.";
    } else {
        // check if the email is already used
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $errors['email'] = "That email is already registered.";
        }
    }

    if (!preg_match('/^09[0-9]{9}$/', $contact)) {
        $errors['contact_number'] = "Contact number should be 11 digits, like 09123456789.";
    }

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

    if ($resident_type != 'resident' && $resident_type != 'outsider') {
        $errors['general'] = "Please choose if you are a resident or not.";
    }

    // no errors, so save the account
    if (count($errors) == 0) {
        // password is hashed, never saved as plain text
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $role = 'resident'; // staff accounts are not made here

        $insert = $conn->prepare("INSERT INTO users (full_name, email, contact_number, resident_type, password, role) VALUES (?, ?, ?, ?, ?, ?)");
        $insert->bind_param("ssssss", $full_name, $email, $contact, $resident_type, $hashed, $role);

        if ($insert->execute()) {
            header("Location: index.php?registered=1");
            exit();
        } else {
            $errors['general'] = "Something went wrong. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Register - Barangay Malagasang 1D</title>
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
        <h3>Create an Account</h3>

        <form id="register-form" action="register.php" method="post" novalidate>

            <div class="field">
                Full name:<br>
                <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                <small class="field-error" id="err_full_name"><?= htmlspecialchars($errors['full_name'] ?? '') ?></small>
            </div>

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

            <div class="field">
                Are you a resident of Malagasang 1D?<br>
                <select name="resident_type">
                    <option value="resident">Yes, I live here</option>
                    <option value="outsider">No, I'm from outside</option>
                </select>
            </div>

            <div class="field">
                Password:<br>
                <input type="password" id="password" name="password">
                <span class="hint">At least 8 characters, with an uppercase and a lowercase letter.</span>
                <small class="field-error" id="err_password"><?= htmlspecialchars($errors['password'] ?? '') ?></small>
            </div>

            <div class="field">
                Confirm password:<br>
                <input type="password" id="confirm_password" name="confirm_password">
                <small class="field-error" id="err_confirm_password"><?= htmlspecialchars($errors['confirm_password'] ?? '') ?></small>
            </div>

            <button type="submit">Register</button>
            <small class="field-error" id="err_general"><?= htmlspecialchars($errors['general'] ?? '') ?></small>
        </form>

        <p>Already have an account? <a href="index.php">Login here</a></p>
    </div>
</div>

<script>
// one error message per field. empty string means no error
var errors = {};
var takenEmail = ""; // an email the server said is already registered

// put the message under its text field
function setError(field, message) {
    errors[field] = message;
    document.getElementById("err_" + field).textContent = message;
}

function checkName() {
    var name = document.getElementById("full_name").value.trim();
    setError("full_name", name == "" ? "Please enter your full name." : "");
}

function checkEmail() {
    var email = document.getElementById("email").value.trim();
    var pattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    if (email == "") {
        setError("email", "Please enter your email.");
    } else if (!pattern.test(email)) {
        setError("email", "Please enter a valid email.");
    } else if (email == takenEmail) {
        setError("email", "That email is already registered.");
    } else {
        setError("email", "");
        // ask the server if the email is already used
        fetch("check_email.php?email=" + encodeURIComponent(email))
            .then(function (response) { return response.text(); })
            .then(function (answer) {
                if (answer.trim() == "taken") {
                    takenEmail = email;
                    setError("email", "That email is already registered.");
                }
            });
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

// check each field when the user finishes typing in it (leaves the box)
document.getElementById("full_name").onblur = checkName;
document.getElementById("email").onblur = checkEmail;
document.getElementById("contact_number").onblur = checkContact;
document.getElementById("password").onblur = checkPassword;
document.getElementById("confirm_password").onblur = checkConfirm;

// when clicking Register, check everything first
document.getElementById("register-form").onsubmit = function (e) {
    checkName();
    checkEmail();
    checkContact();
    checkPassword();
    checkConfirm();

    for (var field in errors) {
        if (errors[field] != "") {
            e.preventDefault(); // stop the form from sending
            return;
        }
    }
};
</script>

</body>
</html>