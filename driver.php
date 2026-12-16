<?php
require_once 'includes/layout.php';
$me = require_role('DRIVER');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['trip_id'] ?? 0);
    $do = $_POST['do'] ?? '';
    act('', function () use ($me, $id, $do) {
        $trip = get_my_trip($id, $me);
        switch ($do) {
            case 'check':
                $ok = isset($_POST['c1'], $_POST['c2'], $_POST['c3'], $_POST['c4']);
                pre_trip_check($trip, $ok);
                flash('Pre-trip check passed. The trip is READY.');
                break;
            case 'board':     $name = confirm_boarding($trip, $_POST['tag'] ?? ''); flash("$name boarded"); break;
            case 'start':     start_trip($trip); flash('Trip started'); break;
            case 'drop':      drop_off($trip, (int)$_POST['pupil_id']); flash('Pupil handed over'); break;
            case 'nobody':    handover_failed($trip, (int)$_POST['pupil_id']); flash('Recorded: nobody came. The office was told.'); break;
            case 'noshow':    mark_no_show($trip, (int)$_POST['pupil_id']); flash('Pupil marked absent'); break;
            case 'emergency': raise_emergency($trip, $_POST['reason'] ?? ''); flash('Emergency raised. Guardians and the office were told.'); break;
            case 'complete':  complete_trip($trip); flash('Trip completed'); break;
            case 'ping':
                add_ping($trip, (float)$_POST['lat'], (float)$_POST['lng'], (float)$_POST['speed'], trim($_POST['clock'] ?? ''));
                flash('Position sent');
                break;
        }
    });
    redirect('driver.php?id=' . $id);
}

$id = (int)($_GET['id'] ?? 0);

if (!$id) {
    $trips = rows('SELECT t.*, r.name AS route_name, v.plate_no FROM trips t JOIN routes r ON r.id = t.route_id JOIN vehicles v ON v.id = t.vehicle_id
                   WHERE t.driver_id = ? AND t.trip_date >= CURDATE() - INTERVAL 7 DAY ORDER BY t.trip_date DESC, t.id DESC', [$me['id']]);
    page_start('My trips');
    echo '<div class="card"><table><tr><th>Date</th><th>Route</th><th>Bus</th><th>Status</th><th></th></tr>';
    foreach ($trips as $t) {
        echo '<tr><td>' . h($t['trip_date']) . '</td><td>' . h($t['route_name']) . '</td><td>' . h($t['plate_no']) . '</td><td>' . badge($t['status'])
           . '</td><td><a class="btn" href="driver.php?id=' . $t['id'] . '">Open</a></td></tr>';
    }
    if (!$trips) echo '<tr><td colspan="5" class="muted">No trips assigned to you.</td></tr>';
    echo '</table></div>';
    page_end();
    exit;
}

$trip = get_my_trip($id, $me);
$st = $trip['status'];
$roster = trip_roster($trip);
$stops = trip_stops($trip);
$pings = rows('SELECT * FROM pings WHERE trip_id = ? ORDER BY id', [$id]);

function hidden($id, $do) { return '<input type="hidden" name="trip_id" value="' . $id . '"><input type="hidden" name="do" value="' . $do . '">'; }

page_start('Trip: ' . $trip['route_name'] . ' (' . $trip['trip_date'] . ')');
echo '<p><a href="driver.php">&laquo; All my trips</a> &nbsp; Bus <b>' . h($trip['plate_no']) . '</b> ' . badge($st) . '</p>';

if ($st === 'PLANNED') { ?>
  <div class="card"><h2>1. Pre-trip check</h2>
    <form method="post"><?= hidden($id, 'check') ?>
      <p><label><input type="checkbox" name="c1"> Tyres and brakes checked</label></p>
      <p><label><input type="checkbox" name="c2"> Lights and mirrors checked</label></p>
      <p><label><input type="checkbox" name="c3"> Fuel level OK</label></p>
      <p><label><input type="checkbox" name="c4"> First-aid kit on board</label></p>
      <button class="green">Pass pre-trip check</button>
    </form></div>
<?php }

if ($st === 'READY') { ?>
  <div class="card"><h2>2. Boarding</h2>
    <form method="post" class="row"><?= hidden($id, 'board') ?>
      <div><label>Scan or type the pupil's tag</label><input name="tag" placeholder="TAG-BENI" autofocus required></div>
      <button>Confirm boarding</button>
    </form>
    <p class="muted">Tags on this trip: <?= h(implode(', ', array_column($roster, 'tag_id'))) ?></p>
    <form method="post"><?= hidden($id, 'start') ?><button class="green">Start trip</button></form>
  </div>
<?php }

if (in_transit($st) || $st === 'SUSPENDED') {
    echo '<div class="card"><h2>Pupils</h2><table><tr><th>Pupil</th><th>Stop</th><th>Status</th><th></th></tr>';
    foreach ($roster as $p) {
        $boarded = has_event($trip, $p['id'], 'BOARDED');
        $done = rows("SELECT event_type FROM trip_events WHERE trip_id = ? AND pupil_id = ? AND event_type <> 'BOARDED'", [$id, $p['id']]);
        echo '<tr><td>' . h($p['full_name']) . '</td><td>' . h($p['stop_label']) . '</td><td>';
        if ($done) echo badge($done[0]['event_type']);
        else echo $boarded ? 'On the bus' : 'Not on the bus';
        echo '</td><td>';
        if (!$done && in_transit($st)) {
            if ($boarded) {
                echo '<form method="post" class="inline">' . hidden($id, 'drop') . '<input type="hidden" name="pupil_id" value="' . $p['id'] . '"><button class="green">Confirm drop-off</button></form> ';
                echo '<form method="post" class="inline">' . hidden($id, 'nobody') . '<input type="hidden" name="pupil_id" value="' . $p['id'] . '"><button class="red">Nobody came</button></form>';
            } else {
                echo '<form method="post" class="inline">' . hidden($id, 'noshow') . '<input type="hidden" name="pupil_id" value="' . $p['id'] . '"><button class="grey">Did not turn up</button></form>';
            }
        }
        echo '</td></tr>';
    }
    echo '</table></div>';
}

if (in_transit($st)) { ?>
  <div class="card"><h2>GPS simulator</h2>
    <p class="muted">Stands in for the bus tracker. Send a position and the system works out the ETA and sends alerts.</p>
    <form method="post" class="row"><?= hidden($id, 'ping') ?>
      <div><label>Latitude</label><input name="lat" size="9" value="<?= h($pings ? end($pings)['latitude'] : ($stops ? $stops[0]['latitude'] - 0.04 : -1.99)) ?>" required></div>
      <div><label>Longitude</label><input name="lng" size="9" value="<?= h($pings ? end($pings)['longitude'] : ($stops ? $stops[0]['longitude'] : 30.06)) ?>" required></div>
      <div><label>Speed km/h</label><input name="speed" size="5" value="30" required></div>
      <div><label>Pretend time (optional)</label><input type="time" name="clock" title="Leave empty to use the real time"></div>
      <button>Send position</button>
    </form>
    <?php if ($stops) echo '<p class="muted">Stops: ' . implode(' | ', array_map(function ($s) { return h($s['label']) . ' (' . $s['latitude'] . ', ' . $s['longitude'] . ')'; }, $stops)) . '</p>'; ?>
  </div>

  <div class="grid">
    <div class="card"><h2>Finish</h2>
      <form method="post"><?= hidden($id, 'complete') ?><button class="green">Complete trip</button></form></div>
    <div class="card"><h2>Emergency</h2>
      <form method="post" class="row"><?= hidden($id, 'emergency') ?>
        <div><label>Reason</label><input name="reason" placeholder="Breakdown, accident ..." required></div>
        <button class="red">Raise emergency</button></form></div>
  </div>
<?php }

if ($st === 'SUSPENDED') echo '<div class="msg error">The trip is suspended. The transport office must clear it or abort it.</div>';
if (in_array($st, ['COMPLETED', 'CANCELLED', 'ABORTED'])) echo '<div class="card muted">This trip is finished (' . h($st) . ').</div>';

if ($pings) echo '<div class="card"><h2>Bus map</h2>' . bus_map_svg($stops, $pings) . '</div>';
page_end();
