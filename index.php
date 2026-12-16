<?php
require_once 'includes/layout.php';

$homes = ['GUARDIAN' => 'guardian.php', 'DRIVER' => 'driver.php', 'COORDINATOR' => 'coordinator.php'];
$u = current_user();
if ($u) redirect($homes[$u['role']]);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (login($_POST['email'] ?? '', $_POST['password'] ?? '')) {
        $u = current_user();
        redirect($homes[$u['role']]);
    }
    $error = 'Wrong e-mail or password';
}
page_start('School Bus Tracking & Safety');
?>
<div class="card login">
  <h2>Sign in</h2>
  <?php if ($error) echo '<div class="msg error">' . h($error) . '</div>'; ?>
  <form method="post">
    <label>E-mail</label><br><input type="email" name="email" id="email" required>
    <label>Password</label><br><input type="password" name="password" id="password" required>
    <button type="submit">Sign in</button>
  </form>
  <p class="muted" style="margin-top:20px">Demo accounts (click to fill in):</p>
  <p class="demo">
    <button type="button" class="grey" onclick="fill('eric@school.rw','office!')">Coordinator</button>
    <button type="button" class="grey" onclick="fill('jean@school.rw','secret')">Driver</button>
    <button type="button" class="grey" onclick="fill('aline@mail.rw','pw')">Guardian</button>
  </p>
</div>
<script>
function fill(e, p) { document.getElementById('email').value = e; document.getElementById('password').value = p; }
</script>
<?php page_end();
