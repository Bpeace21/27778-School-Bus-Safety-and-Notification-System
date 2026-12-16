<?php
require_once 'includes/layout.php';
$me = require_role('GUARDIAN');
$alerts = rows('SELECT * FROM alerts WHERE guardian_id = ? ORDER BY id DESC LIMIT 200', [$me['id']]);

page_start('Alerts', 10);
echo '<p class="muted">This page refreshes by itself every 10 seconds. Your alerts come by ' . h($me['alert_channel']) . '.</p><div class="card"><table>';
echo '<tr><th>Time</th><th>Type</th><th>Message</th><th>Channel</th></tr>';
foreach ($alerts as $a) {
    echo '<tr><td>' . h(substr($a['sent_at'], 11, 5)) . ' <span class="muted">' . h(substr($a['sent_at'], 0, 10)) . '</span></td><td>'
       . badge($a['alert_type']) . '</td><td>' . h($a['message']) . '</td><td>' . h($a['channel']) . '</td></tr>';
}
if (!$alerts) echo '<tr><td colspan="4" class="muted">No alerts yet.</td></tr>';
echo '</table></div>';
page_end();
