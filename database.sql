DROP DATABASE IF EXISTS schoolbus;
CREATE DATABASE schoolbus CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE schoolbus;

CREATE TABLE users (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    role          ENUM('GUARDIAN','DRIVER','COORDINATOR') NOT NULL,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(120) NOT NULL UNIQUE,
    phone         VARCHAR(30),
    password_hash VARCHAR(255) NOT NULL,
    address       VARCHAR(200),
    alert_channel ENUM('PUSH','SMS') NOT NULL DEFAULT 'PUSH',
    licence_no    VARCHAR(40)
) ENGINE=InnoDB;

CREATE TABLE vehicles (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    plate_no  VARCHAR(20) NOT NULL UNIQUE,
    seats     INT NOT NULL,
    tracker_id VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE routes (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(80) NOT NULL,
    direction     ENUM('MORNING','AFTERNOON') NOT NULL,
    planned_start TIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE stops (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    route_id       INT NOT NULL,
    label          VARCHAR(80) NOT NULL,
    latitude       DOUBLE NOT NULL,
    longitude      DOUBLE NOT NULL,
    scheduled_time TIME NOT NULL,
    seq            INT NOT NULL,
    UNIQUE (route_id, seq),
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pupils (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    grade     VARCHAR(20),
    tag_id        VARCHAR(40) NOT NULL UNIQUE,
    stop_id   INT NULL,
    FOREIGN KEY (stop_id) REFERENCES stops(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE guardian_pupils (
    guardian_id INT NOT NULL,
    pupil_id    INT NOT NULL,
    PRIMARY KEY (guardian_id, pupil_id),
    FOREIGN KEY (guardian_id) REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (pupil_id)    REFERENCES pupils(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE pickup_windows (
    guardian_id INT NOT NULL,
    pupil_id    INT NOT NULL,
    window_from TIME NOT NULL,
    window_to   TIME NOT NULL,
    PRIMARY KEY (guardian_id, pupil_id),
    FOREIGN KEY (guardian_id) REFERENCES users(id)  ON DELETE CASCADE,
    FOREIGN KEY (pupil_id)    REFERENCES pupils(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE absences (
    pupil_id    INT NOT NULL,
    absent_date DATE NOT NULL,
    reported_by INT NULL,
    PRIMARY KEY (pupil_id, absent_date),
    FOREIGN KEY (pupil_id) REFERENCES pupils(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE trips (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    trip_date    DATE NOT NULL,
    route_id     INT NOT NULL,
    vehicle_id   INT NOT NULL,
    driver_id    INT NOT NULL,
    status       ENUM('PLANNED','READY','ON_SCHEDULE','DELAYED','SUSPENDED','COMPLETED','CANCELLED','ABORTED') NOT NULL DEFAULT 'PLANNED',
    actual_start DATETIME NULL,
    actual_end   DATETIME NULL,
    FOREIGN KEY (route_id)   REFERENCES routes(id),
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (driver_id)  REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE trip_events (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trip_id     INT NOT NULL,
    pupil_id    INT NOT NULL,
    event_type  ENUM('BOARDED','DROPPED_OFF','ABSENT','HANDOVER_FAILED') NOT NULL,
    recorded_at DATETIME NOT NULL,
    UNIQUE (trip_id, pupil_id, event_type),
    FOREIGN KEY (trip_id)  REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (pupil_id) REFERENCES pupils(id)
) ENGINE=InnoDB;

CREATE TABLE pings (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trip_id     INT NOT NULL,
    latitude    DOUBLE NOT NULL,
    longitude   DOUBLE NOT NULL,
    speed_kmh   DOUBLE NOT NULL,
    recorded_at DATETIME NOT NULL,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE alerts (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    guardian_id   INT NOT NULL,
    alert_type    ENUM('ARRIVAL','DELAY','EMERGENCY') NOT NULL,
    message       VARCHAR(400) NOT NULL,
    channel       ENUM('PUSH','SMS') NOT NULL,
    sent_at       DATETIME NOT NULL,
    FOREIGN KEY (guardian_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE arrival_alerts_sent (
    trip_id INT NOT NULL,
    stop_id INT NOT NULL,
    PRIMARY KEY (trip_id, stop_id),
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (stop_id) REFERENCES stops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE office_notices (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    message    VARCHAR(400) NOT NULL,
    created_at DATETIME NOT NULL,
    handled    TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT INTO users (id, role, full_name, email, phone, password_hash, address, alert_channel, licence_no) VALUES
 (1,'COORDINATOR','Eric Habimana','eric@school.rw','0788000001','$2y$10$EEASb6bSfIb.R1WOAlEh0O38PAn5ZDR9JrB9elUaUA0uEYK2t.pmK',NULL,'PUSH',NULL),
 (2,'DRIVER','Jean Mugabo','jean@school.rw','0788000002','$2y$10$wJpcWvzuwcJEaZlq6iDTd.fgtA3KayxNJ1sjCyJhCmNpFffOF6Xku',NULL,'PUSH','LIC-4471'),
 (3,'GUARDIAN','Aline Uwase','aline@mail.rw','0788100001','$2y$10$cvwR9OkkIDuG9Pxx4bI/DO6Qq3ZVySTzJYwnanUXqwgw20N/5KqJ6','Kimironko','PUSH',NULL),
 (4,'GUARDIAN','Samuel Nkusi','samuel@mail.rw','0788100002','$2y$10$cvwR9OkkIDuG9Pxx4bI/DO6Qq3ZVySTzJYwnanUXqwgw20N/5KqJ6','Kimironko','SMS',NULL),
 (5,'GUARDIAN','Mary Ingabire','mary@mail.rw','0788100003','$2y$10$cvwR9OkkIDuG9Pxx4bI/DO6Qq3ZVySTzJYwnanUXqwgw20N/5KqJ6','Remera','PUSH',NULL),
 (6,'GUARDIAN','Paul Ingabire','paul@mail.rw','0788100004','$2y$10$cvwR9OkkIDuG9Pxx4bI/DO6Qq3ZVySTzJYwnanUXqwgw20N/5KqJ6','Remera','SMS',NULL);

INSERT INTO vehicles (id, plate_no, seats, tracker_id) VALUES
 (1,'RAB 123A',40,'TRK-9001'),
 (2,'RAB 456B',30,'TRK-9002');

INSERT INTO routes (id, name, direction, planned_start) VALUES (1,'East Line','AFTERNOON','15:30');

INSERT INTO stops (id, route_id, label, latitude, longitude, scheduled_time, seq) VALUES
 (1,1,'Kimironko Gate',-1.9500,30.0600,'15:50',1),
 (2,1,'Remera Market', -1.9300,30.0800,'16:10',2);

INSERT INTO pupils (id, full_name, grade, tag_id, stop_id) VALUES
 (1,'Beni','P4','TAG-BENI',1),
 (2,'Cathy','P2','TAG-CATHY',1),
 (3,'Dina','P5','TAG-DINA',1),
 (4,'Eli','P3','TAG-ELI',2);

INSERT INTO guardian_pupils (guardian_id, pupil_id) VALUES (3,1),(3,2),(4,3),(5,4),(6,4);

INSERT INTO trips (trip_date, route_id, vehicle_id, driver_id, status) VALUES
 (CURDATE(),1,1,2,'PLANNED'),
 (DATE_ADD(CURDATE(), INTERVAL 1 DAY),1,1,2,'PLANNED');
