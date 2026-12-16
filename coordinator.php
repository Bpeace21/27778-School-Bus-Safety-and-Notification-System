<?php
require_once 'includes/layout.php';
$me = require_role('COORDINATOR');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = $_POST['do'] ?? '';
    act('Done', function () use ($do) {
        if ($do === 'schedule') {
            schedule_trip((int)$_POST['route_id'], (int)$_POST['vehicle_id'], (int)$_POST['driver_id'], $_POST['date']);
            return;
        }
        $trip = get_trip((int)$_POST['trip_id']);
        if ($do === 'bus')    change_vehicle($trip, (int)$_POST['vehicle_id']);
        if ($do === 'cancel') cancel_trip($trip);
        if ($do === 'resume') resume_trip($trip);
        if ($do === 'abort')  abort_trip($trip, $_POST['reason'] ?? '');
    });
    redirect('coordinator.php');
}

$routes   = rows('SELECT * FROM routes ORDER BY name');
$vehicles = rows('SELECT * FROM vehicles ORDER BY plate_no');
$drivers  = rows("SELECT * FROM users WHERE role = 'DRIVER' ORDER BY full_name");
$trips = rows('SELECT t.*, r.name AS route_name, v.plate_no, u.full_name AS driver_name FROM trips t
               JOIN routes r ON r.id = t.route_id JOIN vehicles v ON v.id = t.vehicle_id JOIN users u ON u.id = t.driver_id
               ORDER BY t.trip_date DESC, t.id DESC LIMIT 50');

page_start('Trips');
?>
<div class="card"><h2>Assign bus &amp; driver (schedule a trip)</h2>
  <form method="post" class="row"><input type="hidden" name="do" value="schedule">
    <div><label>Route</label><?= select_box('route_id', $routes, function ($r) { return $r['name'] . ' (' . $r['direction'] . ')'; }) ?></div>
    <div><label>Bus</label><?= select_box('vehicle_id', $vehicles, function ($v) { return $v['plate_no']; }) ?></div>
    <div><label>Driver</label><?= select_box('driver_id', $drivers, function ($d) { return $d['full_name']; }) ?></div>
    <div><label>Date</label><input type="date" name="date" value="<?= date('Y-m-d') ?>" required></div>
    <button class="green">Schedule trip</button>
  </form></div>

<div class="card"><h2>All trips</h2>
<table><tr><th>Date</th><th>Route</th><th>Bus</th><th>Driver</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($trips as $t): ?>
  <tr><td><?= h($t['trip_date']) ?></td><td><?= h($t['route_name']) ?></td><td><?= h($t['plate_no']) ?></td>
      <td><?= h($t['driver_name']) ?></td><td><?= badge($t['status']) ?></td><td>
    <?php if (in_array($t['status'], ['PLANNED', 'READY'])): ?>
      <form method="post" class="inline"><input type="hidden" name="do" value="bus"><input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
        <?= select_box('vehicle_id', $vehicles, function ($v) { return $v['plate_no']; }, $t['vehicle_id']) ?> <button class="grey">Change bus</button></form>
      <form method="post" class="inline"><input type="hidden" name="do" value="cancel"><input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
        <button class="red" onclick="return confirm('Cancel this trip? Guardians will be told.')">Cancel</button></form>
    <?php elseif ($t['status'] === 'SUSPENDED'): ?>
      <form method="post" class="inline"><input type="hidden" name="do" value="resume"><input type="hidden" name="trip_id" value="<?= $t['id'] ?>"><button class="green">Resume</button></form>
      <form method="post" class="inline"><input type="hidden" name="do" value="abort"><input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
        <input name="reason" placeholder="Reason" required> <button class="red">Abort</button></form>
    <?php endif; ?>
  </td></tr>
<?php endforeach; if (!$trips) echo '<tr><td colspan="6" class="muted">No trips yet.</td></tr>'; ?>
</table></div>
<?php page_end();
