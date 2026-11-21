<?php
$active = $active ?? "dashboard";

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
      <li><a href="staff_appointments.php" class="<?php if ($active == 'appointments') echo 'active'; ?>">Scheduled Meetings</a></li>
      <li><a href="staff_analytics.php" class="<?php if ($active == 'analytics') echo 'active'; ?>">Analytics</a></li>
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

<div id="staffToasts" class="staff-toast-container" aria-live="polite"></div>

<script>
(function () {
  var box = document.getElementById('staffToasts');
  var KEY = 'staff_toasts_seen';
  var seen = {};          
  var shownNow = {};      
  var queue = [];
  var busy = false;

  try { seen = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) {}

  function esc(text) {
    var d = document.createElement('div');
    d.textContent = text == null ? '' : String(text);
    return d.innerHTML;
  }

  function showNext() {
    if (queue.length == 0) { busy = false; return; }
    busy = true;

    var n = queue.shift();
    var place = String(n.location || '');
    if (place.length > 70) place = place.substring(0, 70) + '...';

    var t = document.createElement('div');
    t.className = 'staff-toast' + (n.emergency ? ' emergency' : '');
    t.innerHTML =
      '<div><b>' + (n.emergency ? 'EMERGENCY: ' : 'New report: ') + esc(n.category) + '</b><br>' +
      esc(place) + '<br><small>' + esc(n.ref) + ' &middot; ' + esc(n.time) + '</small></div>' +
      '<div class="staff-toast-actions">' +
      '<a href="incident_details.php?id=' + n.id + '">' + (n.emergency ? 'Respond' : 'Open') + '</a>' +
      '<button type="button" aria-label="Close">&times;</button></div>';
    t.querySelector('button').onclick = function () { t.remove(); };
    box.appendChild(t);

    if (!n.emergency) {
      seen[n.id] = 1;
      try { localStorage.setItem(KEY, JSON.stringify(seen)); } catch (e) {}
      setTimeout(function () { t.remove(); }, 10000);   // normal ones close by themselves
    }
    setTimeout(showNext, 700);                           // next one comes in after a short delay
  }

  function check() {
    fetch('staff_alerts.php')
      .then(function (r) { return r.json(); })
      .then(function (list) {
        list.forEach(function (n) {
          if (n.emergency) {
            if (shownNow[n.id]) return;
            shownNow[n.id] = 1;
          } else {
            if (seen[n.id] || shownNow[n.id]) return;
            shownNow[n.id] = 1;
          }
          queue.push(n);
        });
        if (!busy) showNext();
      })
      .catch(function () {});
  }

  check();
  setInterval(check, 10000);   // look for new reports every 10 seconds
})();
</script>