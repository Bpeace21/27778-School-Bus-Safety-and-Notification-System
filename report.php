<?php
require_once 'includes/layout.php';
require_role('COORDINATOR');
$trips = rows('SELECT t.id, t.trip_date, r.name FROM trips t JOIN routes r ON r.id = t.route_id ORDER BY t.trip_date DESC, t.id DESC LIMIT 50');
$id = (int)($_GET['id'] ?? ($trips ? $trips[0]['id'] : 0));

page_start('Safety reports');
echo '<form method="get" class="row"><div><label>Trip</label><select name="id" onchange="this.form.submit()">';
foreach ($trips as $t) echo '<option value="' . $t['id'] . '"' . ($t['id'] == $id ? ' selected' : '') . '>#' . $t['id'] . ' - ' . h($t['trip_date'] . ' - ' . $t['name']) . '</option>';
echo '</select></div><button>Show</button></form><br>';
if ($id) {
    echo '<pre>' . h(safety_report(get_trip($id))) . '</pre><button onclick="window.print()">Print</button>';
}
page_end();
