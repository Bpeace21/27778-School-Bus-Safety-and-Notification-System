<?php
require_once 'includes/layout.php';
require_role('COORDINATOR');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    run('UPDATE office_notices SET handled = 1 WHERE id = ?', [(int)$_POST['id']]);
    redirect('notices.php');
}
$notices = rows('SELECT * FROM office_notices ORDER BY handled, id DESC LIMIT 200');
$alerts  = rows('SELECT a.*, u.full_name FROM alerts a JOIN users u ON u.id = a.guardian_id ORDER BY a.id DESC LIMIT 100');

page_start('Notices & alerts', 15);
echo '<div class="card"><h2>Messages for the transport office</h2><table><tr><th>Time</th><th>Message</th><th></th></tr>';
foreach ($notices as $n) {
    echo '<tr><td>' . h($n['created_at']) . '</td><td>' . h($n['message']) . '</td><td>';
    echo $n['handled'] ? '<span class="muted">handled</span>' : '<form method="post" class="inline"><input type="hidden" name="id" value="' . $n['id'] . '"><button class="green">Mark handled</button></form>';
    echo '</td></tr>';
}
if (!$notices) echo '<tr><td colspan="3" class="muted">No notices.</td></tr>';
echo '</table></div><div class="card"><h2>Every alert sent to guardians</h2><table><tr><th>Time</th><th>To</th><th>Type</th><th>Message</th><th>Channel</th></tr>';
foreach ($alerts as $a) {
    echo '<tr><td>' . h($a['sent_at']) . '</td><td>' . h($a['full_name']) . '</td><td>' . badge($a['alert_type']) . '</td><td>' . h($a['message']) . '</td><td>' . h($a['channel']) . '</td></tr>';
}
if (!$alerts) echo '<tr><td colspan="5" class="muted">No alerts yet.</td></tr>';
echo '</table></div>';
page_end();
