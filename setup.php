<?php
require_once 'includes/layout.php';
$me = require_role('COORDINATOR');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = $_POST['do'] ?? '';
    $p = array_map('trim', $_POST);
    act('Saved', function () use ($do, $p) {
        switch ($do) {
            case 'route':
                rule($p['name'] !== '', 'Please enter a name');
                run('INSERT INTO routes (name, direction, planned_start) VALUES (?,?,?)', [$p['name'], $p['direction'], $p['start']]);
                break;
            case 'stop':
                $next = row('SELECT COALESCE(MAX(seq),0) + 1 AS n FROM stops WHERE route_id = ?', [$p['route_id']]);
                run('INSERT INTO stops (route_id, label, latitude, longitude, scheduled_time, seq) VALUES (?,?,?,?,?,?)',
                    [$p['route_id'], $p['label'], (float)$p['lat'], (float)$p['lng'], $p['time'], $next['n']]);
                break;
            case 'vehicle':
                rule((int)$p['seats'] > 0, 'Seats must be more than 0');
                run('INSERT INTO vehicles (plate_no, seats, tracker_id) VALUES (?,?,?)', [$p['plate'], (int)$p['seats'], $p['tracker']]);
                break;
            case 'pupil':
                run('INSERT INTO pupils (full_name, grade, tag_id, stop_id) VALUES (?,?,?,?)', [$p['name'], $p['grade'], $p['tag'], $p['stop_id'] ?: null]);
                break;
            case 'assign':
                run('UPDATE pupils SET stop_id = ? WHERE id = ?', [$p['stop_id'] ?: null, $p['pupil_id']]);
                break;
            case 'link':
                run('INSERT IGNORE INTO guardian_pupils (guardian_id, pupil_id) VALUES (?,?)', [$p['guardian_id'], $p['pupil_id']]);
                break;
            case 'guardian':
                rule(strlen($p['password']) >= 2, 'Please choose a password');
                run("INSERT INTO users (role, full_name, email, phone, password_hash, address, alert_channel) VALUES ('GUARDIAN',?,?,?,?,?,?)",
                    [$p['name'], $p['email'], $p['phone'], password_hash($_POST['password'], PASSWORD_DEFAULT), $p['address'], $p['channel']]);
                break;
            case 'driver':
                rule(strlen($p['password']) >= 2, 'Please choose a password');
                run("INSERT INTO users (role, full_name, email, phone, password_hash, licence_no) VALUES ('DRIVER',?,?,?,?,?)",
                    [$p['name'], $p['email'], $p['phone'], password_hash($_POST['password'], PASSWORD_DEFAULT), $p['licence']]);
                break;
        }
    });
    redirect('setup.php');
}

$routes    = rows('SELECT * FROM routes ORDER BY name');
$stops     = rows('SELECT s.*, r.name AS route_name FROM stops s JOIN routes r ON r.id = s.route_id ORDER BY r.name, s.seq');
$vehicles  = rows('SELECT * FROM vehicles ORDER BY plate_no');
$pupils    = rows('SELECT p.*, s.label AS stop_label FROM pupils p LEFT JOIN stops s ON s.id = p.stop_id ORDER BY p.full_name');
$guardians = rows("SELECT u.*, (SELECT GROUP_CONCAT(p.full_name SEPARATOR ', ') FROM guardian_pupils gp JOIN pupils p ON p.id = gp.pupil_id WHERE gp.guardian_id = u.id) AS kids
                   FROM users u WHERE u.role = 'GUARDIAN' ORDER BY u.full_name");
$drivers   = rows("SELECT * FROM users WHERE role = 'DRIVER' ORDER BY full_name");
$stopLabel = function ($s) { return $s['route_name'] . ' #' . $s['seq'] . ' ' . $s['label']; };

page_start('Setup');
?>
<div class="card"><h2>Routes &amp; stops</h2>
  <table><tr><th>Route</th><th>Direction</th><th>Start</th><th>Stops</th></tr>
  <?php foreach ($routes as $r) {
      $list = [];
      foreach ($stops as $s) if ($s['route_id'] == $r['id']) $list[] = $s['seq'] . '. ' . $s['label'] . ' (' . hm($s['scheduled_time']) . ')';
      echo '<tr><td>' . h($r['name']) . '</td><td>' . h($r['direction']) . '</td><td>' . hm($r['planned_start']) . '</td><td>' . h(implode('  ·  ', $list)) . '</td></tr>';
  } ?></table><br>
  <form method="post" class="row"><input type="hidden" name="do" value="route">
    <div><label>New route name</label><input name="name" required></div>
    <div><label>Direction</label><select name="direction"><option>MORNING</option><option>AFTERNOON</option></select></div>
    <div><label>Start time</label><input type="time" name="start" value="15:30" required></div>
    <button>Add route</button></form><br>
  <form method="post" class="row"><input type="hidden" name="do" value="stop">
    <div><label>Route</label><?= select_box('route_id', $routes, function ($r) { return $r['name']; }) ?></div>
    <div><label>Stop name</label><input name="label" required></div>
    <div><label>Latitude</label><input name="lat" size="8" placeholder="-1.95" required></div>
    <div><label>Longitude</label><input name="lng" size="8" placeholder="30.06" required></div>
    <div><label>Time</label><input type="time" name="time" required></div>
    <button>Add stop (goes last)</button></form>
</div>

<div class="card"><h2>Buses</h2>
  <table><tr><th>Plate</th><th>Seats</th><th>Tracker</th></tr>
  <?php foreach ($vehicles as $v) echo '<tr><td>' . h($v['plate_no']) . '</td><td>' . $v['seats'] . '</td><td>' . h($v['tracker_id']) . '</td></tr>'; ?></table><br>
  <form method="post" class="row"><input type="hidden" name="do" value="vehicle">
    <div><label>Plate</label><input name="plate" required></div>
    <div><label>Seats</label><input type="number" name="seats" min="1" value="30" required></div>
    <div><label>Tracker id</label><input name="tracker" required></div>
    <button>Add bus</button></form>
</div>

<div class="card"><h2>Drivers</h2>
  <table><tr><th>Name</th><th>E-mail</th><th>Licence</th></tr>
  <?php foreach ($drivers as $d) echo '<tr><td>' . h($d['full_name']) . '</td><td>' . h($d['email']) . '</td><td>' . h($d['licence_no']) . '</td></tr>'; ?></table><br>
  <form method="post" class="row"><input type="hidden" name="do" value="driver">
    <div><label>Name</label><input name="name" required></div><div><label>E-mail</label><input type="email" name="email" required></div>
    <div><label>Phone</label><input name="phone"></div><div><label>Licence no.</label><input name="licence" required></div>
    <div><label>Password</label><input type="password" name="password" required></div>
    <button>Add driver</button></form>
</div>

<div class="card"><h2>Pupils</h2>
  <table><tr><th>Name</th><th>Grade</th><th>Tag</th><th>Stop</th></tr>
  <?php foreach ($pupils as $pu): ?>
    <tr><td><?= h($pu['full_name']) ?></td><td><?= h($pu['grade']) ?></td><td><?= h($pu['tag_id']) ?></td><td>
      <form method="post" class="inline"><input type="hidden" name="do" value="assign"><input type="hidden" name="pupil_id" value="<?= $pu['id'] ?>">
        <select name="stop_id"><option value="">(none)</option>
          <?php foreach ($stops as $s) echo '<option value="' . $s['id'] . '"' . ($pu['stop_id'] == $s['id'] ? ' selected' : '') . '>' . h($stopLabel($s)) . '</option>'; ?>
        </select> <button class="grey">Set stop</button></form></td></tr>
  <?php endforeach; ?></table><br>
  <form method="post" class="row"><input type="hidden" name="do" value="pupil">
    <div><label>Name</label><input name="name" required></div><div><label>Grade</label><input name="grade" size="5"></div>
    <div><label>Tag id</label><input name="tag" required></div>
    <div><label>Stop</label><select name="stop_id"><option value="">(none)</option>
      <?php foreach ($stops as $s) echo '<option value="' . $s['id'] . '">' . h($stopLabel($s)) . '</option>'; ?></select></div>
    <button>Add pupil</button></form>
</div>

<div class="card"><h2>Guardians</h2>
  <table><tr><th>Name</th><th>E-mail</th><th>Alerts by</th><th>Children</th></tr>
  <?php foreach ($guardians as $g) echo '<tr><td>' . h($g['full_name']) . '</td><td>' . h($g['email']) . '</td><td>' . h($g['alert_channel']) . '</td><td>' . h($g['kids'] ?: '-') . '</td></tr>'; ?></table><br>
  <form method="post" class="row"><input type="hidden" name="do" value="guardian">
    <div><label>Name</label><input name="name" required></div><div><label>E-mail</label><input type="email" name="email" required></div>
    <div><label>Phone</label><input name="phone"></div><div><label>Address</label><input name="address"></div>
    <div><label>Alerts by</label><select name="channel"><option>PUSH</option><option>SMS</option></select></div>
    <div><label>Password</label><input type="password" name="password" required></div>
    <button>Add guardian</button></form><br>
  <form method="post" class="row"><input type="hidden" name="do" value="link">
    <div><label>Link guardian</label><?= select_box('guardian_id', $guardians, function ($g) { return $g['full_name']; }) ?></div>
    <div><label>to pupil</label><?= select_box('pupil_id', $pupils, function ($p) { return $p['full_name']; }) ?></div>
    <button>Link</button></form>
</div>
<?php page_end();
