# School Bus System - web version (PHP + MySQL on XAMPP)

The same system as the Java project, but it runs in the browser. Plain PHP, no framework, no libraries.

## Install (5 minutes)

1. Install and open **XAMPP**. Start **Apache** and **MySQL**.
2. Copy the folder `schoolbus` into `C:\xampp\htdocs\`  (so you have `C:\xampp\htdocs\schoolbus\index.php`).
3. Open **http://localhost/phpmyadmin** -> tab **Import** -> choose `database.sql` -> **Import**.
   (This creates the database `schoolbus` with the tables and sample data.)
4. Open **http://localhost/schoolbus/** in the browser.

If your MySQL has a password, change it in `config.php`.

## Demo logins

| Role | E-mail | Password |
|---|---|---|
| Coordinator | eric@school.rw | office! |
| Driver | jean@school.rw | secret |
| Guardian | aline@mail.rw (also samuel@, mary@, paul@) | pw |

Tip: open three browser windows (one normal, one private, one in another browser) and log in as the three roles.
The guardian map refreshes itself every 5 seconds.

## Try the story

1. **Guardian** Samuel: *My children* -> *Report absence* for Dina (today).
2. **Driver** Jean: *My trips* -> *Open* today's trip -> tick the checklist -> *Pass pre-trip check*.
3. Type tags `TAG-BENI`, `TAG-CATHY`, `TAG-ELI` -> *Confirm boarding*. (`TAG-DINA` is refused: she is absent.)
4. *Start trip*. Guardians get "bus has left school".
5. *GPS simulator*: send `-1.99 / 30.06`, speed 15, pretend time `15:40` -> a **delay alert** is sent (status DELAYED).
   Then send `-1.951 / 30.06`, speed 40 -> "bus reaches Kimironko Gate in about 1 min".
6. *Confirm drop-off* for Beni and Cathy. At Remera Market press *Nobody came* for Eli -> alert + notice to the office.
7. *Complete trip*. The coordinator sees it in *Safety reports* and *Notices & alerts*.

## Files

    database.sql            tables + sample data (import once)
    config.php              database user / password
    style.css               the look
    index.php, logout.php   login
    guardian.php            My children (pickup window, report absence)
    guardian_map.php        Live bus map (drawn as SVG, works offline)
    guardian_alerts.php     Alerts
    driver.php              My trips: pre-trip check, boarding, drop-off, GPS simulator, emergency, complete
    coordinator.php         Trips: schedule, change bus, cancel, resume, abort
    setup.php               Routes & stops, buses, drivers, pupils, guardians
    report.php              Safety reports
    notices.php             Office notices + every alert sent
    includes/functions.php  ALL the rules (trip states, alerts, ETA) - read this one to understand the system
    includes/layout.php     menu and page header, map drawing

## What changed from the Java version

* Java Swing screens -> web pages. Menus per role are the same.
* PostgreSQL -> MySQL (XAMPP). 17 tables were simplified to 14: one `users` table holds guardians, drivers and the coordinator.
* The rules are the same: the trip state machine, one outcome per pupil, absent pupils cannot board,
  a trip cannot complete while a pupil is still on board, ETA by distance/speed, delay > 5 min, one arrival alert per stop.
* Passwords are stored with PHP `password_hash()` (bcrypt) instead of plain SHA-256.
* Alerts are saved in the `alerts` table and shown on the pages (no real SMS/push is sent).
