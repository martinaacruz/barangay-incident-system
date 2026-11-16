<?php

require_once "db.php";
require_once "functions.php";

require_login();

$user_id = $_SESSION['user_id'];

$sql = "
SELECT status_logs.*,
       incidents.category
FROM status_logs

JOIN incidents
ON incidents.incident_id =
   status_logs.incident_id

WHERE incidents.user_id = ?

ORDER BY changed_at DESC
";

$stmt = $conn->prepare($sql);

$stmt->bind_param("i",$user_id);

$stmt->execute();

$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html>
<head>
<title>Notifications</title>
</head>
<body>

<h2>Notifications</h2>

<?php while($row = $result->fetch_assoc()): ?>

<div style="
border:1px solid #ccc;
padding:10px;
margin-bottom:10px;
">

<b><?php echo $row['category']; ?></b>

<br>

Status:
<?php echo $row['new_status']; ?>

<br>

Remarks:
<?php echo htmlspecialchars(
    $row['remarks']
); ?>

<br>

Date:
<?php echo $row['changed_at']; ?>

</div>

<?php endwhile; ?>

</body>
</html>