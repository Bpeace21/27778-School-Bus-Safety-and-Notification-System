<?php
require_once __DIR__ . '/../config.php';
session_start();

function db() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        } catch (PDOException $e) {
            die('<p style="font-family:sans-serif;padding:20px">Cannot connect to the database. Is MySQL started in XAMPP, '
              . 'and did you import <b>database.sql</b> in phpMyAdmin?<br><small>' . htmlspecialchars($e->getMessage()) . '</small></p>');
        }
    }
    return $pdo;
}

function rows($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
function row($sql, $params = []) {
    $r = rows($sql, $params);
    return $r ? $r[0] : null;
}
function run($sql, $params = []) {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function h($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
function now()    { return date('Y-m-d H:i:s'); }
function hm($t)   { return substr((string)$t, 0, 5); }

function redirect($url) { header('Location: ' . $url); exit; }

function flash($text, $type = 'ok') { $_SESSION['flash'] = [$text, $type]; }

function act($okMessage, $function) {
    try {
        db()->beginTransaction();
        $function();
        db()->commit();
        if ($okMessage) flash($okMessage);
    } catch (Exception $e) {
        if (db()->inTransaction()) db()->rollBack();
        $msg = $e instanceof PDOException ? 'Database error: ' . $e->getMessage() : $e->getMessage();
        flash($msg, 'error');
    }
}

function rule($condition, $message) { if (!$condition) throw new Exception($message); }

function login($email, $password) {
    $u = row('SELECT * FROM users WHERE email = ?', [trim($email)]);
    if (!$u || !password_verify($password, $u['password_hash'])) return false;
    $_SESSION['user'] = $u['id'];
    return true;
}

function current_user() {
    if (empty($_SESSION['user'])) return null;
    return row('SELECT * FROM users WHERE id = ?', [$_SESSION['user']]);
}

function require_role($role) {
    $u = current_user();
    if (!$u || $u['role'] !== $role) redirect('index.php');
    return $u;
}

function send_alert($guardian, $type, $message) {
    run('INSERT INTO alerts (guardian_id, alert_type, message, channel, sent_at) VALUES (?,?,?,?,?)',
        [$guardian['id'], $type, $message, $guardian['alert_channel'], now()]);
}

function notify_office($message) {
    run('INSERT INTO office_notices (message, created_at) VALUES (?, ?)', [$message, now()]);
}

function guardians_of($pupilId) {
    return rows('SELECT u.* FROM users u JOIN guardian_pupils gp ON gp.guardian_id = u.id WHERE gp.pupil_id = ?', [$pupilId]);
}

function group_by_guardian($pupils) {
    $map = [];
    foreach ($pupils as $p) {
        foreach (guardians_of($p['id']) as $g) {
            $map[$g['id']]['guardian'] = $g;
            $map[$g['id']]['names'][] = $p['full_name'];
        }
    }
    return $map;
}

function alert_all_waiting($trip, $type, $message) {
    $waiting = array_filter(trip_roster($trip), function ($p) use ($trip) { return !has_outcome($trip, $p['id']); });
    foreach (group_by_guardian($waiting) as $g) send_alert($g['guardian'], $type, $message);
}

function in_transit($status) { return $status === 'ON_SCHEDULE' || $status === 'DELAYED'; }

function get_trip($id) {
    $t = row('SELECT t.*, r.name AS route_name, r.direction, v.plate_no, v.tracker_id, u.full_name AS driver_name
              FROM trips t JOIN routes r ON r.id = t.route_id JOIN vehicles v ON v.id = t.vehicle_id JOIN users u ON u.id = t.driver_id
              WHERE t.id = ?', [$id]);
    rule($t, 'Trip not found');
    return $t;
}

function get_my_trip($id, $driver) {
    $t = get_trip($id);
    rule($t['driver_id'] == $driver['id'], $driver['full_name'] . ' is not the driver of this trip');
    return $t;
}

function trip_roster($trip) {
    return rows('SELECT p.*, s.label AS stop_label, s.seq FROM pupils p JOIN stops s ON s.id = p.stop_id
                 WHERE s.route_id = ? ORDER BY s.seq, p.full_name', [$trip['route_id']]);
}

function trip_stops($trip) {
    return rows('SELECT * FROM stops WHERE route_id = ? ORDER BY seq', [$trip['route_id']]);
}

function has_event($trip, $pupilId, $type) {
    return (bool)row('SELECT id FROM trip_events WHERE trip_id = ? AND pupil_id = ? AND event_type = ?', [$trip['id'], $pupilId, $type]);
}

function has_outcome($trip, $pupilId) {
    return (bool)row("SELECT id FROM trip_events WHERE trip_id = ? AND pupil_id = ? AND event_type <> 'BOARDED'", [$trip['id'], $pupilId]);
}

function is_absent($pupilId, $date) {
    return (bool)row('SELECT pupil_id FROM absences WHERE pupil_id = ? AND absent_date = ?', [$pupilId, $date]);
}

function next_stops($trip) {
    $stops = [];
    foreach (trip_roster($trip) as $p) {
        if (!has_outcome($trip, $p['id'])) $stops[$p['stop_id']] = true;
    }
    return array_values(array_filter(trip_stops($trip), function ($s) use ($stops) { return isset($stops[$s['id']]); }));
}

function pupils_still_waiting($trip) {
    $names = [];
    foreach (trip_roster($trip) as $p) if (!has_outcome($trip, $p['id'])) $names[] = $p['full_name'];
    return $names;
}

function move_trip($trip, $to, $note, $allowedFrom) {
    rule(in_array($trip['status'], $allowedFrom), 'Illegal change: ' . $trip['status'] . ' -> ' . $to);
    run('UPDATE trips SET status = ? WHERE id = ?', [$to, $trip['id']]);
    $from = $trip['status'];
    $trip['status'] = $to;

    $bus = $trip['plate_no'];
    if ($to === 'ON_SCHEDULE' && $from === 'READY')    alert_all_waiting($trip, 'ARRIVAL', "Bus $bus has left school");
    if ($to === 'ON_SCHEDULE' && $from === 'SUSPENDED') alert_all_waiting($trip, 'EMERGENCY', 'The bus is moving again');
    if ($to === 'SUSPENDED') {
        alert_all_waiting($trip, 'EMERGENCY', "Trip suspended: $note");
        notify_office("Trip #{$trip['id']} suspended: $note");
    }
    if ($to === 'ABORTED') {
        alert_all_waiting($trip, 'EMERGENCY', "Trip aborted: $note. The school will contact you.");
        notify_office("Trip #{$trip['id']} aborted: $note");
    }
    if ($to === 'CANCELLED') alert_all_waiting($trip, 'EMERGENCY', "Today's trip is cancelled");
    return $trip;
}

function record_event($trip, $pupil, $type) {
    rule($trip['status'] === 'READY' || in_transit($trip['status']), 'Events can only be recorded on an active trip');
    $name = $pupil['full_name'];
    rule(!has_outcome($trip, $pupil['id']), "$name already has an outcome on this trip");
    if ($type === 'BOARDED') {
        rule(!is_absent($pupil['id'], $trip['trip_date']), "$name was reported absent today");
        rule(!has_event($trip, $pupil['id'], 'BOARDED'), "$name has already boarded");
    } elseif ($type !== 'ABSENT') {
        rule(has_event($trip, $pupil['id'], 'BOARDED'), "$name never boarded this trip");
    }
    run('INSERT INTO trip_events (trip_id, pupil_id, event_type, recorded_at) VALUES (?,?,?,?)', [$trip['id'], $pupil['id'], $type, now()]);

    $stop = $pupil['stop_label'] ?? '';
    foreach (guardians_of($pupil['id']) as $g) {
        if ($type === 'BOARDED')     send_alert($g, 'ARRIVAL', "$name has boarded the bus");
        if ($type === 'DROPPED_OFF') send_alert($g, 'ARRIVAL', "$name was handed over at $stop");
        if ($type === 'HANDOVER_FAILED') send_alert($g, 'EMERGENCY', "No adult met $name at $stop. $name stays with the driver; the school office is arranging collection.");
    }
    if ($type === 'HANDOVER_FAILED') {
        notify_office("Missed hand-over: $name at $stop (trip #{$trip['id']}). Please arrange school-office collection.");
    }
}

function find_pupil_on_trip($trip, $pupilId) {
    foreach (trip_roster($trip) as $p) if ($p['id'] == $pupilId) return $p;
    throw new Exception('That pupil is not on this trip');
}

function pre_trip_check($trip, $passed) {
    rule($passed, 'The pre-trip checklist has not been passed');
    move_trip($trip, 'READY', 'Pre-trip check passed', ['PLANNED']);
}

function start_trip($trip) {
    rule($trip['status'] === 'READY', 'Illegal change: ' . $trip['status'] . ' -> ON_SCHEDULE');
    foreach (trip_roster($trip) as $p) {
        if (is_absent($p['id'], $trip['trip_date'])) record_event($trip, $p, 'ABSENT');
    }
    run('UPDATE trips SET actual_start = ? WHERE id = ?', [now(), $trip['id']]);
    move_trip($trip, 'ON_SCHEDULE', 'Trip started', ['READY']);
}

function confirm_boarding($trip, $tag) {
    $tag = trim($tag);
    foreach (trip_roster($trip) as $p) {
        if ($p['tag_id'] === $tag) { record_event($trip, $p, 'BOARDED'); return $p['full_name']; }
    }
    throw new Exception("Tag $tag is not on this trip's roster");
}

function drop_off($trip, $pupilId)        { record_event($trip, find_pupil_on_trip($trip, $pupilId), 'DROPPED_OFF'); }
function handover_failed($trip, $pupilId) { record_event($trip, find_pupil_on_trip($trip, $pupilId), 'HANDOVER_FAILED'); }

function mark_no_show($trip, $pupilId) {
    $p = find_pupil_on_trip($trip, $pupilId);
    rule(!has_event($trip, $p['id'], 'BOARDED'), $p['full_name'] . ' is already on the bus');
    record_event($trip, $p, 'ABSENT');
}

function raise_emergency($trip, $reason) {
    rule(trim($reason) !== '', 'Please write the reason');
    move_trip($trip, 'SUSPENDED', trim($reason), ['ON_SCHEDULE', 'DELAYED']);
}

function complete_trip($trip) {
    rule(!next_stops($trip), 'Some pupils have not been handled yet: ' . implode(', ', pupils_still_waiting($trip)));
    move_trip($trip, 'COMPLETED', 'Trip completed', ['ON_SCHEDULE', 'DELAYED']);
    run('UPDATE trips SET actual_end = ? WHERE id = ?', [now(), $trip['id']]);
}

function set_pickup_window($guardianId, $pupilId, $from, $to) {
    rule($from < $to, 'The window must start before it ends');
    rule(guardian_has_pupil($guardianId, $pupilId), 'This is not your child');
    run('REPLACE INTO pickup_windows (guardian_id, pupil_id, window_from, window_to) VALUES (?,?,?,?)', [$guardianId, $pupilId, $from, $to]);
}

function guardian_has_pupil($guardianId, $pupilId) {
    return (bool)row('SELECT 1 FROM guardian_pupils WHERE guardian_id = ? AND pupil_id = ?', [$guardianId, $pupilId]);
}

function report_absence($guardianId, $pupilId, $date) {
    rule(guardian_has_pupil($guardianId, $pupilId), 'This is not your child');
    rule($date >= date('Y-m-d'), 'Choose today or a later date');
    $trips = rows('SELECT t.* FROM trips t JOIN stops s ON s.route_id = t.route_id JOIN pupils p ON p.stop_id = s.id
                   WHERE p.id = ? AND t.trip_date = ?', [$pupilId, $date]);
    foreach ($trips as $t) {
        $late = !in_array($t['status'], ['PLANNED', 'READY', 'CANCELLED']);
        rule(!$late && !has_event($t, $pupilId, 'BOARDED'), 'The bus has already left, or your child is already on board. Please call the school office.');
    }
    run('INSERT IGNORE INTO absences (pupil_id, absent_date, reported_by) VALUES (?,?,?)', [$pupilId, $date, $guardianId]);
}

function schedule_trip($routeId, $vehicleId, $driverId, $date) {
    rule($routeId && $vehicleId && $driverId && $date, 'Please fill in every field');
    rule(!row("SELECT id FROM trips WHERE trip_date = ? AND route_id = ? AND status <> 'CANCELLED'", [$date, $routeId]), 'This route already has a trip on that date');
    run("INSERT INTO trips (trip_date, route_id, vehicle_id, driver_id, status) VALUES (?,?,?,?, 'PLANNED')", [$date, $routeId, $vehicleId, $driverId]);
}

function change_vehicle($trip, $vehicleId) {
    rule(in_array($trip['status'], ['PLANNED', 'READY']), 'The bus can only be changed before departure');
    run('UPDATE trips SET vehicle_id = ? WHERE id = ?', [$vehicleId, $trip['id']]);
}

function cancel_trip($trip) { move_trip($trip, 'CANCELLED', 'Trip cancelled', ['PLANNED', 'READY']); }
function resume_trip($trip) { move_trip($trip, 'ON_SCHEDULE', 'Cleared to continue', ['SUSPENDED']); }
function abort_trip($trip, $reason) {
    move_trip($trip, 'ABORTED', trim($reason) ?: 'Aborted by the office', ['SUSPENDED']);
}

function safety_report($trip) {
    $out  = "SAFETY REPORT - Trip #{$trip['id']}\n";
    $out .= "  Route   : {$trip['route_name']} ({$trip['direction']})\n";
    $out .= "  Date    : {$trip['trip_date']}\n";
    $out .= "  Bus     : {$trip['plate_no']}   Driver: {$trip['driver_name']}\n";
    $out .= "  Status  : {$trip['status']}\n";
    $n = row('SELECT COUNT(*) AS n FROM pings WHERE trip_id = ?', [$trip['id']]);
    $out .= "  GPS pings stored: {$n['n']}\n  Events:\n";
    $events = rows('SELECT e.*, p.full_name FROM trip_events e JOIN pupils p ON p.id = e.pupil_id WHERE e.trip_id = ? ORDER BY e.recorded_at, e.id', [$trip['id']]);
    if (!$events) $out .= "    (none)\n";
    foreach ($events as $e) $out .= '    ' . substr($e['recorded_at'], 11, 5) . '  ' . $e['event_type'] . '  ' . $e['full_name'] . "\n";
    $a = row('SELECT COUNT(*) AS n FROM alerts WHERE sent_at >= ?', [$trip['trip_date'] . ' 00:00:00']);
    $out .= "  Alerts sent on this day: {$a['n']}\n";
    return $out;
}

function distance_km($lat1, $lon1, $lat2, $lon2) {
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function compute_eta($lat, $lng, $speed, $stop) {
    $km = distance_km($lat, $lng, $stop['latitude'], $stop['longitude']);
    return (int)ceil($km / max($speed, 10) * 60);
}

function add_ping($trip, $lat, $lng, $speed, $clock = '') {
    rule($speed >= 0, 'Speed cannot be negative');
    rule($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180, 'Not a valid GPS position');
    $time = preg_match('/^\d\d:\d\d$/', $clock) ? $trip['trip_date'] . ' ' . $clock . ':00' : now();
    run('INSERT INTO pings (trip_id, latitude, longitude, speed_kmh, recorded_at) VALUES (?,?,?,?,?)', [$trip['id'], $lat, $lng, $speed, $time]);
    if (!in_transit($trip['status'])) return;

    $next = next_stops($trip);
    if (!$next) return;
    $stop = $next[0];
    $eta = compute_eta($lat, $lng, $speed, $stop);

    $expected = strtotime($time) + $eta * 60;
    $scheduled = strtotime($trip['trip_date'] . ' ' . $stop['scheduled_time']);
    $delay = (int)(($expected - $scheduled) / 60);

    $waiting = array_filter(trip_roster($trip), function ($p) use ($trip, $stop) {
        return $p['stop_id'] == $stop['id'] && !has_outcome($trip, $p['id']);
    });
    $groups = group_by_guardian($waiting);

    if ($delay > 5 && $trip['status'] === 'ON_SCHEDULE') {
        move_trip($trip, 'DELAYED', 'Bus is running late', ['ON_SCHEDULE']);
        foreach ($groups as $g) {
            send_alert($g['guardian'], 'DELAY', "Bus {$trip['plate_no']} is running about $delay min late to {$stop['label']} (" . implode(', ', $g['names']) . ')');
        }
    } elseif ($delay <= 5 && $trip['status'] === 'DELAYED') {
        move_trip($trip, 'ON_SCHEDULE', 'Bus is back on schedule', ['DELAYED']);
    }

    if ($eta <= 5) {
        $new = run('INSERT IGNORE INTO arrival_alerts_sent (trip_id, stop_id) VALUES (?,?)', [$trip['id'], $stop['id']])->rowCount();
        if ($new) {
            foreach ($groups as $g) {
                send_alert($g['guardian'], 'ARRIVAL', "Bus {$trip['plate_no']} reaches {$stop['label']} in about $eta min (" . implode(', ', $g['names']) . ')');
            }
        }
    }
}
