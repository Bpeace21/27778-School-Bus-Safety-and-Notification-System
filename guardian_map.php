<?php
require_once 'includes/layout.php';
$me = require_role('GUARDIAN');

$trips = rows("SELECT DISTINCT t.id FROM trips t
               JOIN stops s ON s.route_id = t.route_id JOIN pupils p ON p.stop_id = s.id
               JOIN guardian_pupils gp ON gp.pupil_id = p.id
               WHERE gp.guardian_id = ? AND t.trip_date = CURDATE() AND t.status <> 'CANCELLED' ORDER BY t.id", [$me['id']]);

page_start('Live bus map', 5);
echo '<p class="muted">This page refreshes by itself every 5 seconds.</p>';
if (!$trips) echo '<div class="card">There is no trip today for your children.</div>';

foreach ($trips as $tr) {
    $trip = get_trip($tr['id']);
    $stops = trip_stops($trip);
    $pings = rows('SELECT * FROM pings WHERE trip_id = ? ORDER BY id', [$trip['id']]);
    $last = $pings ? end($pings) : null;
    echo '<div class="card"><h2>' . h($trip['route_name']) . ' &middot; bus ' . h($trip['plate_no']) . ' ' . badge($trip['status']) . '</h2>';
    if ($last) {
        $text = 'Last position ' . substr($last['recorded_at'], 11, 5) . ', ' . round($last['speed_kmh']) . ' km/h.';
        foreach (rows('SELECT p.full_name, p.stop_id FROM pupils p JOIN guardian_pupils gp ON gp.pupil_id = p.id WHERE gp.guardian_id = ?', [$me['id']]) as $kid) {
            foreach ($stops as $s) if ($s['id'] == $kid['stop_id'] && in_transit($trip['status'])) {
                $text .= ' ' . h($kid['full_name']) . "'s stop (" . h($s['label']) . '): about ' . compute_eta($last['latitude'], $last['longitude'], $last['speed_kmh'], $s) . ' min away.';
            }
        }
        echo '<p>' . $text . '</p>';
    } else {
        echo '<p class="muted">The bus has not sent a position yet.</p>';
    }
    echo bus_map_svg($stops, $pings) . '</div>';
}
page_end();
