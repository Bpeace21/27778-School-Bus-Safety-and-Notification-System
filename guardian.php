<?php
require_once 'includes/layout.php';
$me = require_role('GUARDIAN');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pupil = (int)($_POST['pupil_id'] ?? 0);
    if (($_POST['do'] ?? '') === 'window') {
        act('Pickup window saved', function () use ($me, $pupil) {
            set_pickup_window($me['id'], $pupil, $_POST['from'], $_POST['to']);
        });
    } elseif (($_POST['do'] ?? '') === 'absence') {
        act('Absence reported', function () use ($me, $pupil) {
            report_absence($me['id'], $pupil, $_POST['date']);
        });
    }
    redirect('guardian.php');
}

$children = rows('SELECT p.*, s.label AS stop_label, w.window_from, w.window_to FROM pupils p
                  JOIN guardian_pupils gp ON gp.pupil_id = p.id AND gp.guardian_id = ?
                  LEFT JOIN stops s ON s.id = p.stop_id
                  LEFT JOIN pickup_windows w ON w.pupil_id = p.id AND w.guardian_id = gp.guardian_id
                  ORDER BY p.full_name', [$me['id']]);

page_start('My children');
if (!$children) echo '<p class="muted">No children are linked to your account yet. Please ask the school office.</p>';
foreach ($children as $c) {
    $abs = rows('SELECT absent_date FROM absences WHERE pupil_id = ? AND absent_date >= CURDATE() ORDER BY absent_date', [$c['id']]);
    ?>
    <div class="card">
      <h2><?= h($c['full_name']) ?> <span class="muted">grade <?= h($c['grade']) ?> &middot; stop: <?= h($c['stop_label'] ?? 'none') ?></span></h2>
      <p>Pickup window:
        <?= $c['window_from'] ? '<b>' . hm($c['window_from']) . ' - ' . hm($c['window_to']) . '</b>' : '<span class="muted">not set</span>' ?></p>
      <form method="post" class="row">
        <input type="hidden" name="do" value="window"><input type="hidden" name="pupil_id" value="<?= $c['id'] ?>">
        <div><label>From</label><input type="time" name="from" value="<?= h(hm($c['window_from'] ?? '15:45')) ?>" required></div>
        <div><label>To</label><input type="time" name="to" value="<?= h(hm($c['window_to'] ?? '16:15')) ?>" required></div>
        <button>Save pickup window</button>
      </form>
      <hr>
      <p>Reported absences: <?= $abs ? h(implode(', ', array_column($abs, 'absent_date'))) : '<span class="muted">none</span>' ?></p>
      <form method="post" class="row">
        <input type="hidden" name="do" value="absence"><input type="hidden" name="pupil_id" value="<?= $c['id'] ?>">
        <div><label>Date</label><input type="date" name="date" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required></div>
        <button class="red">Report absence</button>
      </form>
    </div>
<?php }
page_end();
