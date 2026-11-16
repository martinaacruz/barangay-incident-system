<?php
// Top bar + sidebar for the staff pages.
// Set $active ("dashboard" or "emergency") before including this file.
$active = $active ?? "dashboard";

// colour of a status badge
function badge($status) {
    $map = ["pending" => "status-review", "in_progress" => "status-responding",
            "resolved" => "status-resolved", "cancelled" => "status-cancelled"];
    return $map[$status] ?? "status-gray";
}
?>
<div class="top-nav">
  <div class="top-left">
    <button class="hamburger-btn" onclick="toggleSidebar()">&#9776;</button>
    <span class="system-title">Malagasang 1-D Staff</span>
  </div>
  <div class="top-right">Welcome, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Staff'); ?></div>
</div>

<div class="app-container">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <h2>Malagasang 1-D</h2>
      <span>Barangay Staff</span>
    </div>
    <ul class="sidebar-menu">
      <li><a href="staff_dashboard.php" class="<?php if ($active == 'dashboard') echo 'active'; ?>">Dashboard</a></li>
      <li><a href="staff_dashboard.php?type=emergency" class="<?php if ($active == 'emergency') echo 'active'; ?>">Emergency &amp; Ambulance</a></li>
      <li><a href="cases_record.php" class="<?php if ($active == 'records') echo 'active'; ?>">Record Cases</a></li>
    </ul>
    <div class="sidebar-footer">
      <a href="logout.php" class="logout-link">Log out</a>
    </div>
  </aside>

  <main class="main-content" onclick="closeSidebarIfOpen()">

<script>
  function toggleSidebar() {
    if (window.innerWidth >= 900) {
      document.body.classList.toggle('sidebar-hidden');   // desktop: sidebar is open by default
    } else {
      document.getElementById('sidebar').classList.toggle('open');   // mobile: closed by default
    }
  }
  function closeSidebarIfOpen() { document.getElementById('sidebar').classList.remove('open'); }
</script>