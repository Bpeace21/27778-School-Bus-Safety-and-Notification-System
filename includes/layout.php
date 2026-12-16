<?php
require_once __DIR__ . '/functions.php';

function menu_for($role) {
    if ($role === 'GUARDIAN')    return ['guardian.php' => 'My children', 'guardian_map.php' => 'Live bus map', 'guardian_alerts.php' => 'Alerts'];
    if ($role === 'DRIVER')      return ['driver.php' => 'My trips'];
    if ($role === 'COORDINATOR') return ['coordinator.php' => 'Trips', 'setup.php' => 'Setup', 'report.php' => 'Safety reports', 'notices.php' => 'Notices & alerts'];
    return [];
}

function page_start($title, $refreshSeconds = 0) {
    $u = current_user();
    $here = basename($_SERVER['SCRIPT_NAME']);
    echo "<!DOCTYPE html>\n<html lang=\"en\"><head><meta charset=\"utf-8\">\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n";
    if ($refreshSeconds) echo '<meta http-equiv="refresh" content="' . (int)$refreshSeconds . '">' . "\n";
    echo '<title>' . h($title) . ' - School Bus</title><link rel="stylesheet" href="style.css"></head><body>' . "\n";
    if ($u) {
        echo '<header><div class="brand">School Bus</div><nav>';
        foreach (menu_for($u['role']) as $file => $label) {
            echo '<a href="' . $file . '"' . ($file === $here ? ' class="on"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><div class="who">' . h($u['full_name']) . ' (' . strtolower($u['role']) . ') <a href="logout.php">Sign out</a></div></header>' . "\n";
    }
    echo '<main>';
    if (!empty($_SESSION['flash'])) {
        list($text, $type) = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="msg ' . $type . '">' . h($text) . '</div>';
    }
    echo '<h1>' . h($title) . '</h1>';
}

function page_end() { echo "</main></body></html>"; }

function badge($text) {
    return '<span class="badge ' . strtolower($text) . '">' . h(str_replace('_', ' ', $text)) . '</span>';
}

function select_box($name, $rowsList, $label, $selected = null) {
    $s = '<select name="' . h($name) . '" required>';
    foreach ($rowsList as $r) {
        $s .= '<option value="' . h($r['id']) . '"' . ($selected == $r['id'] ? ' selected' : '') . '>' . h($label($r)) . '</option>';
    }
    return $s . '</select>';
}

function bus_map_svg($stops, $pings) {
    $pts = [];
    foreach ($stops as $s) $pts[] = [$s['latitude'], $s['longitude']];
    foreach ($pings as $p) $pts[] = [$p['latitude'], $p['longitude']];
    if (!$pts) return '<p class="muted">Nothing to draw yet.</p>';
    $minLat = min(array_column($pts, 0)); $maxLat = max(array_column($pts, 0));
    $minLng = min(array_column($pts, 1)); $maxLng = max(array_column($pts, 1));
    $w = 700; $h = 380; $pad = 50;
    $x = function ($lng) use ($minLng, $maxLng, $w, $pad) { return $maxLng == $minLng ? $w / 2 : $pad + ($lng - $minLng) / ($maxLng - $minLng) * ($w - 2 * $pad); };
    $y = function ($lat) use ($minLat, $maxLat, $h, $pad) { return $maxLat == $minLat ? $h / 2 : $h - $pad - ($lat - $minLat) / ($maxLat - $minLat) * ($h - 2 * $pad); };

    $svg = "<svg viewBox=\"0 0 $w $h\" class=\"map\">";
    $line = '';
    foreach ($stops as $s) $line .= round($x($s['longitude'])) . ',' . round($y($s['latitude'])) . ' ';
    $svg .= '<polyline points="' . $line . '" fill="none" stroke="#9aa7c7" stroke-width="3" stroke-dasharray="8 6"/>';
    if (count($pings) > 1) {
        $trail = '';
        foreach ($pings as $p) $trail .= round($x($p['longitude'])) . ',' . round($y($p['latitude'])) . ' ';
        $svg .= '<polyline points="' . $trail . '" fill="none" stroke="#f2a900" stroke-width="3"/>';
    }
    foreach ($stops as $s) {
        $cx = round($x($s['longitude'])); $cy = round($y($s['latitude']));
        $svg .= "<circle cx=\"$cx\" cy=\"$cy\" r=\"9\" fill=\"#1b2a49\"/><text x=\"$cx\" y=\"" . ($cy + 4) . "\" text-anchor=\"middle\" fill=\"#fff\" font-size=\"11\">{$s['seq']}</text>";
        $svg .= "<text x=\"$cx\" y=\"" . ($cy - 15) . "\" text-anchor=\"middle\" font-size=\"13\" fill=\"#1b2a49\">" . h($s['label']) . ' (' . hm($s['scheduled_time']) . ')</text>';
    }
    if ($pings) {
        $last = end($pings);
        $cx = round($x($last['longitude'])); $cy = round($y($last['latitude']));
        $svg .= "<rect x=\"" . ($cx - 14) . "\" y=\"" . ($cy - 9) . "\" width=\"28\" height=\"18\" rx=\"4\" fill=\"#f2a900\" stroke=\"#1b2a49\" stroke-width=\"2\"/>";
        $svg .= "<text x=\"$cx\" y=\"" . ($cy + 31) . "\" text-anchor=\"middle\" font-size=\"12\" font-weight=\"bold\" fill=\"#1b2a49\">BUS</text>";
    }
    return $svg . '</svg>';
}
