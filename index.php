<!DOCTYPE html>
<html>
<head>
    <title>Barangay Malagasang 1D - Incident Report System</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="home.css">
</head>
<body>

<div class="header">
    <h2>Barangay Malagasang 1D</h2>
    <div>
        <a href="index.php">Login</a>
        <a href="register.php">Register</a>
    </div>
</div>

<div class="main">

    <div class="left">
        <h1>Incident Report System</h1>
        <p>Report an incident in Barangay Malagasang 1D and check the progress of your report online.</p>
        <p>Residents and outsiders can make an account, as long as the incident happened inside Malagasang 1D.</p>

        <!-- no login needed for this one -->
        <a class="button emergency" href="emergency_form.php">Report a Minor Emergency</a>
        <p class="small-note">No account needed. Not sure if it is minor? <a href="#guide">See the guide below.</a></p>
    </div>

    <div class="right">
        <h3>Login</h3>

        <?php if (isset($_GET['registered'])): ?>
            <p class="success">Account created. You can login now.</p>
        <?php endif; ?>

        <?php if (isset($_GET['reset'])): ?>
            <p class="success">Password changed. You can login now.</p>
        <?php endif; ?>

        <form id="login-form" action="login.php" method="post" novalidate>

            <div class="field">
                Email:<br>
                <input type="email" id="login_email" name="email">
                <small class="field-error" id="err_login_email"></small>
            </div>

            <div class="field">
                Password:<br>
                <input type="password" id="login_password" name="password">
                <!-- "wrong email or password" from login.php shows here too -->
                <small class="field-error" id="err_login_password"><?= htmlspecialchars($_GET['error'] ?? '') ?></small>
            </div>

            <button type="submit">Login</button>
        </form>

        <p><a href="forgot_password.php">Forgot password?</a></p>
        <p>No account? <a href="register.php">Register here</a></p>
    </div>

</div>

<div class="info">
    <h3>How it works</h3>
    <ol>
        <li>Login and fill out the report form. You can add a photo or video as evidence.</li>
        <li>The barangay checks your report and assigns a staff to handle it.</li>
        <li>Check your account to see if your report is pending, ongoing, or resolved.</li>
    </ol>

    <h3 id="guide">Minor emergency or serious emergency?</h3>
    <p>Check first before you report. This system is only for minor emergencies.</p>

    <div class="types">
        <div class="type-box minor">
            <h4>Minor emergency</h4>
            <p>Report it here. Examples:</p>
            <ul>
                <li>Small cuts, scrapes, or sprains</li>
                <li>Stray or aggressive dog</li>
                <li>Fallen tree or branch blocking the road</li>
                <li>Small flooding on the street</li>
                <li>Noise disturbance or neighbor dispute</li>
                <li>Vandalism or small theft that already happened</li>
            </ul>
        </div>

        <div class="type-box serious">
            <h4>Serious emergency</h4>
            <p>Do not use this system. Call <strong>911</strong> or the fire station right away. Examples:</p>
            <ul>
                <li>Fire</li>
                <li>Someone is unconscious or not breathing</li>
                <li>Heavy bleeding or a serious injury</li>
                <li>Bad vehicle accident</li>
                <li>A crime happening right now, or someone with a weapon</li>
                <li>Collapsed building or structure</li>
            </ul>
        </div>
    </div>

    <p>Not sure? If someone's life is in danger, treat it as serious and call 911.</p>
</div>

<div class="footer">
    Barangay Malagasang 1D, Imus, Cavite
</div>

<script>
// one error message per field. empty string means no error
var errors = {};

// put the message under its text field
function setError(field, message) {
    errors[field] = message;
    document.getElementById("err_" + field).textContent = message;
}

function checkEmail() {
    var email = document.getElementById("login_email").value.trim();
    if (email == "") {
        setError("login_email", "Please enter your email.");
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        setError("login_email", "Please enter a valid email.");
    } else {
        setError("login_email", "");
    }
}

function checkPassword() {
    var password = document.getElementById("login_password").value;
    setError("login_password", password == "" ? "Please enter your password." : "");
}

// check each field when the user leaves the box
document.getElementById("login_email").onblur = checkEmail;
document.getElementById("login_password").onblur = checkPassword;

// when clicking Login, check everything first
document.getElementById("login-form").onsubmit = function (e) {
    checkEmail();
    checkPassword();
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