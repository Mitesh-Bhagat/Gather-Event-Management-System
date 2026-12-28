-- Gather | LDCE faculty demonstration | MySQL / MariaDB (XAMPP)
-- Import this entire file in phpMyAdmin on the LOCAL DEMO database only.
-- First export gather_local as a backup. Pause application writes during import.
-- WARNING: ALL event data in the six tables listed below will be replaced, including
-- any real events, registrations, check-ins, funding requests and event proposals.
-- No changes to admin_credentials, failures, passwords or configuration.
-- Fictional programme, names, budgets, contact details and simulated purchases.
-- Dates follow the Asia/Kolkata calendar on the import day.
-- This script does not reset AUTO_INCREMENT. Previous pass and request IDs stay retired.
-- For a new visitor pass, book with a fresh email address after importing.
-- Codes at the end are for this local demonstration only. Do not publish this file.

USE gather_local;
SET NAMES utf8mb4;

-- Create optional module tables if they have never been opened on this installation.
-- The existing application must already have created the events table.
-- DDL is outside the transaction. All row replacements run inside the transaction.

CREATE TABLE IF NOT EXISTS gather_event_info (
    event_id INT PRIMARY KEY,
    category VARCHAR(60) NOT NULL,
    organizer VARCHAR(200) NOT NULL,
    end_time TIME NOT NULL,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS event_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    requester VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    title VARCHAR(120) NOT NULL,
    category VARCHAR(60) NOT NULL,
    starts DATETIME NOT NULL,
    end_time TIME NOT NULL,
    location VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    notes TEXT NULL,
    submitted_at DATETIME NOT NULL,
    status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    decided_at DATETIME NULL,
    decided_by VARCHAR(120) NULL,
    event_id INT NULL UNIQUE,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL,
    INDEX (status, submitted_at),
    INDEX (submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gather_request_funds (
    request_id INT PRIMARY KEY,
    access_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE,
    support_status ENUM('None','Pending','Accepted','Rejected') NOT NULL DEFAULT 'None',
    original_amount DECIMAL(12,2) NULL,
    support_amount DECIMAL(12,2) NULL,
    support_reason VARCHAR(500) NOT NULL DEFAULT '',
    review_note VARCHAR(500) NOT NULL DEFAULT '',
    charge_status ENUM('None','Requested','Agreed','Declined','Withdrawn') NOT NULL DEFAULT 'None',
    charge_amount DECIMAL(12,2) NULL,
    charge_note VARCHAR(500) NOT NULL DEFAULT '',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    changed_at DATETIME NOT NULL,
    FOREIGN KEY (request_id) REFERENCES event_requests(id) ON DELETE CASCADE,
    INDEX (support_status), INDEX (charge_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gather_box_office (
        event_id INT PRIMARY KEY, price INT UNSIGNED NOT NULL, capacity INT UNSIGNED NOT NULL,
        is_open TINYINT NOT NULL DEFAULT 0, demo_key VARCHAR(12) UNIQUE,
        FOREIGN KEY(event_id) REFERENCES events(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gather_registrations (
        id INT AUTO_INCREMENT PRIMARY KEY,event_id INT NOT NULL,attendee VARCHAR(120) NOT NULL,
        email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
        pass_hash CHAR(64) CHARACTER SET ascii NOT NULL UNIQUE, fee INT UNSIGNED NOT NULL,
        method ENUM('Free','Simulated') NOT NULL, registered_at DATETIME NOT NULL,
        checked_at DATETIME NULL, checked_by VARCHAR(120) NULL,
        UNIQUE KEY one_registration(event_id,email),
        FOREIGN KEY(event_id) REFERENCES gather_box_office(event_id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Remove only this demo helper if an earlier import stopped before cleanup.
DROP PROCEDURE IF EXISTS gather_faculty_demo_84d1;
DELIMITER $$
CREATE PROCEDURE gather_faculty_demo_84d1()
SQL SECURITY INVOKER
BEGIN
    DECLARE today_ist DATE;
    DECLARE first_sat DATE;
    DECLARE event_no INT;
    DECLARE req_no INT;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET today_ist = DATE(DATE_ADD(UTC_TIMESTAMP(), INTERVAL 330 MINUTE));
    -- First Saturday at least 5 days from today.
    SET first_sat = ADDDATE(today_ist, 5 + MOD(7 - WEEKDAY(today_ist), 7));
    IF (SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema=DATABASE() AND engine='InnoDB'
        AND table_name IN ('events','gather_event_info','event_requests',
           'gather_request_funds','gather_box_office','gather_registrations')) <> 6 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Expected six InnoDB event tables. No records cleared.';
    END IF;

    START TRANSACTION;
    -- Delete children before parents. Do not disable foreign-key checks.
    DELETE FROM gather_registrations;
    DELETE FROM gather_box_office;
    DELETE FROM gather_request_funds;
    DELETE FROM event_requests;
    DELETE FROM gather_event_info;
    DELETE FROM events;


    -- 1. Alumni Connect: First Jobs in Engineering
    INSERT INTO events (title,description,starts,location)
    VALUES ('Alumni Connect: First Jobs in Engineering',
        'Meet alumni working in software, manufacturing and infrastructure. After a short panel, join a small group to discuss your first job offer, workplace expectations and the skills you want to build. Bring one question for a mentor.',
        TIMESTAMP(ADDDATE(first_sat,0),'10:00:00'), 'Main Auditorium, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Networking', 'Meera Shah', '12:30');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 150, 1, 'free');
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Meera Shah', 'meera@example.org', '+91 00000 00109', 'Alumni Connect: First Jobs in Engineering', 'Networking',
        TIMESTAMP(ADDDATE(first_sat,0),'10:00:00'), '12:30', 'Main Auditorium, LDCE',
        'Meet alumni working in software, manufacturing and infrastructure. After a short panel, join a small group to discuss your first job offer, workplace expectations and the skills you want to build. Bring one question for a mentor.', 'Please arrange two wireless microphones.',
        TIMESTAMP(ADDDATE(today_ist,-9),'10:00:00'), 'Approved', TIMESTAMP(ADDDATE(today_ist,-8),'15:30:00'), 'Admin123', event_no);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('6882a18c49dbf5f4ce1ef67ab9352025',256),
        'None', NULL, NULL, '', '', 'None', NULL, '', TIMESTAMP(ADDDATE(today_ist,-8),'15:30:00'));
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Ananya Trivedi', 'guest1@example.org',SHA2('GT-F1795095B27BC38CD404E86FA7CC033B',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-2),'11:10:00'),
        NULL,NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Dev Joshi', 'guest2@example.org',SHA2('GT-7B563D81705AD6F337D368D59104467E',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-2),'11:11:00'),
        NULL,NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Kavya Rao', 'guest3@example.org',SHA2('GT-553050673BBD7AFC930B6615FDFF7477',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-2),'11:12:00'),
        NULL,NULL);

    -- 2. Secure Web Development Lab
    INSERT INTO events (title,description,starts,location)
    VALUES ('Secure Web Development Lab',
        'Build a registration form in PHP and MySQL. Practise input validation, password hashing and session management, then review the finished application with a partner. Bring a laptop with XAMPP installed.',
        TIMESTAMP(ADDDATE(first_sat,4),'14:00:00'), 'Computer Engineering Lab 2, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Workshop', 'Arjun Desai', '17:00');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 100, 40, 1, 'paid');
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Arjun Desai', 'arjun@example.org', '+91 00000 00107', 'Secure Web Development Lab', 'Workshop',
        TIMESTAMP(ADDDATE(first_sat,4),'14:00:00'), '17:00', 'Computer Engineering Lab 2, LDCE',
        'Build a registration form in PHP and MySQL. Practise input validation, password hashing and session management, then review the finished application with a partner. Bring a laptop with XAMPP installed.', 'Participants will work in pairs.',
        TIMESTAMP(ADDDATE(today_ist,-7),'10:00:00'), 'Approved', TIMESTAMP(ADDDATE(today_ist,-6),'15:30:00'), 'Admin123', event_no);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('06f4cfae55f6fd0f4ade06a5e5534b06',256),
        'Accepted', 5000, 3500, 'Lab consumables and printed guides', 'Approved for printing and consumables only.', 'None', NULL, '', TIMESTAMP(ADDDATE(today_ist,-6),'15:30:00'));
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Parth Shah', 'guest4@example.org',SHA2('GT-61B83D0A983E7A0B21B4C28D5C98C8DE',256),
        100, 'Simulated',TIMESTAMP(ADDDATE(today_ist,-2),'11:13:00'),
        NULL,NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Isha Nair', 'guest5@example.org',SHA2('GT-A73FFB5A68A9F8D4A8BC8F9BA9BA79D6',256),
        100, 'Simulated',TIMESTAMP(ADDDATE(today_ist,-2),'11:14:00'),
        NULL,NULL);

    -- 3. Engineering Design Expo
    INSERT INTO events (title,description,starts,location)
    VALUES ('Engineering Design Expo',
        'Explore final-year prototypes in assistive technology, water conservation and smart manufacturing. Teams will demonstrate their designs and explain how feedback changed their prototypes. The audience choice vote closes at 3 PM.',
        TIMESTAMP(ADDDATE(first_sat,7),'09:30:00'), 'Innovation Centre, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Technical', 'Student Innovation Cell', '16:00');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 200, 1, NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Aarav Patel', 'guest6@example.org',SHA2('GT-6F17F767C5F75A387A02D99EBFD934EF',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-2),'11:15:00'),
        NULL,NULL);

    -- 4. From Campus to GATE: An Alumni Panel
    INSERT INTO events (title,description,starts,location)
    VALUES ('From Campus to GATE: An Alumni Panel',
        'Recent graduates share how they balanced project deadlines with GATE preparation. Compare revision schedules, discuss mock test mistakes and take home a sample weekly study plan.',
        TIMESTAMP(ADDDATE(first_sat,11),'15:00:00'), 'Seminar Hall 1, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Seminar', 'Nisha Patel', '16:30');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 90, 1, NULL);
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Nisha Patel', 'nisha@example.org', '+91 00000 00105', 'From Campus to GATE: An Alumni Panel', 'Seminar',
        TIMESTAMP(ADDDATE(first_sat,11),'15:00:00'), '16:30', 'Seminar Hall 1, LDCE',
        'Recent graduates share how they balanced project deadlines with GATE preparation. Compare revision schedules, discuss mock test mistakes and take home a sample weekly study plan.', 'Reserve the first row for panel members.',
        TIMESTAMP(ADDDATE(today_ist,-5),'10:00:00'), 'Approved', TIMESTAMP(ADDDATE(today_ist,-4),'15:30:00'), 'Admin123', event_no);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('43b6d10195178bdcf763d424e204579f',256),
        'None', NULL, NULL, '', '', 'None', NULL, '', TIMESTAMP(ADDDATE(today_ist,-4),'15:30:00'));
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Zoya Khan', 'guest7@example.org',SHA2('GT-80A2669E67B3C9AAB474DBEC02BD79F8',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-2),'11:16:00'),
        NULL,NULL);

    -- 5. Ahmedabad Heritage Photo Walk
    INSERT INTO events (title,description,starts,location)
    VALUES ('Ahmedabad Heritage Photo Walk',
        'Join alumni photographers for a guided walk through the university neighbourhood. Practise composition and visual storytelling using a phone or camera. Meet at the main gate and bring water and comfortable shoes.',
        TIMESTAMP(ADDDATE(first_sat,15),'07:30:00'), 'Main Gate, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Cultural', 'Photography Club', '10:00');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 100, 30, 1, NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Harsh Makwana', 'guest8@example.org',SHA2('GT-D79A1F8194D0179A983968C3F4C18567',256),
        100, 'Simulated',TIMESTAMP(ADDDATE(today_ist,-2),'11:17:00'),
        NULL,NULL);

    -- 6. Data Dashboards with Python
    INSERT INTO events (title,description,starts,location)
    VALUES ('Data Dashboards with Python',
        'Turn an anonymised campus transport dataset into an interactive dashboard. Clean the records, compare peak travel hours and present one recommendation. Basic Python knowledge is helpful.',
        TIMESTAMP(ADDDATE(first_sat,21),'10:00:00'), 'Computer Engineering Lab 1, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Workshop', 'Kunal Mehta', '13:00');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 100, 45, 1, NULL);
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Kunal Mehta', 'kunal@example.org', '+91 00000 00104', 'Data Dashboards with Python', 'Workshop',
        TIMESTAMP(ADDDATE(first_sat,21),'10:00:00'), '13:00', 'Computer Engineering Lab 1, LDCE',
        'Turn an anonymised campus transport dataset into an interactive dashboard. Clean the records, compare peak travel hours and present one recommendation. Basic Python knowledge is helpful.', 'Please confirm projector availability.',
        TIMESTAMP(ADDDATE(today_ist,-4),'10:00:00'), 'Approved', TIMESTAMP(ADDDATE(today_ist,-3),'15:30:00'), 'Admin123', event_no);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('c1254719ff9fa9868389ab2079f6792a',256),
        'None', NULL, NULL, '', '', 'Agreed', 750, 'Lab preparation and equipment support', TIMESTAMP(ADDDATE(today_ist,-3),'15:30:00'));
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Diya Vyas', 'guest9@example.org',SHA2('GT-421A416C65E2AE39CB130792068D1DC8',256),
        100, 'Simulated',TIMESTAMP(ADDDATE(today_ist,-2),'11:18:00'),
        NULL,NULL);

    -- 7. Founders and Mentors Roundtable
    INSERT INTO events (title,description,starts,location)
    VALUES ('Founders and Mentors Roundtable',
        'Student founders will pitch early-stage ideas to alumni mentors in small groups. Bring a one-page summary of the problem you want to solve and the customer you hope to reach.',
        TIMESTAMP(ADDDATE(first_sat,28),'16:00:00'), 'Alumni Hall, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Networking', 'Entrepreneurship Cell', '18:30');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 60, 1, NULL);

    -- 8. Smart Mobility for Ahmedabad
    INSERT INTO events (title,description,starts,location)
    VALUES ('Smart Mobility for Ahmedabad',
        'Discuss how engineers evaluate bus routes, metro connections and pedestrian access. Work through a campus commute case study and suggest one measurable improvement.',
        TIMESTAMP(ADDDATE(first_sat,32),'11:00:00'), 'Civil Engineering Seminar Hall, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Seminar', 'Civil Engineering Department', '12:30');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 100, 1, NULL);

    -- 9. Alumni Resume Review Clinic
    INSERT INTO events (title,description,starts,location)
    VALUES ('Alumni Resume Review Clinic',
        'Alumni volunteers reviewed student resumes in individual appointments. Each student received feedback on project descriptions, technical skills and interview preparation.',
        TIMESTAMP(ADDDATE(today_ist,-12),'14:00:00'), 'Training and Placement Centre, LDCE');
    SET event_no = LAST_INSERT_ID();
    INSERT INTO gather_event_info (event_id,category,organizer,end_time)
    VALUES (event_no, 'Networking', 'Alumni Mentoring Team', '17:00');
    INSERT INTO gather_box_office (event_id,price,capacity,is_open,demo_key)
    VALUES (event_no, 0, 35, 0, NULL);
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Rohan Iyer', 'guest10@example.org',SHA2('GT-BE6B33157A0201CAE6B1DB6CF7874435',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-16),'11:19:00'),
        TIMESTAMP(ADDDATE(today_ist,-12),'13:45:00'),'Admin123');
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Neel Shah', 'guest11@example.org',SHA2('GT-58EF504D5ED9A16AAE5642C2432D3958',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-15),'11:20:00'),
        TIMESTAMP(ADDDATE(today_ist,-12),'13:46:00'),'Admin123');
    INSERT INTO gather_registrations
        (event_id,attendee,email,pass_hash,fee,method,registered_at,checked_at,checked_by)
    VALUES (event_no,'Aditi Dave', 'guest12@example.org',SHA2('GT-382EEDDC75A3EBA3ECB2B4C8BAAFA856',256),
        0, 'Free',TIMESTAMP(ADDDATE(today_ist,-14),'11:21:00'),
        NULL,NULL);

    -- Unpublished proposals. These must not appear on the public listing.
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Riya Shah', 'riya@example.org', '+91 00000 00101', 'Solar Energy Design Sprint', 'Technical',
        TIMESTAMP(ADDDATE(first_sat,35),'09:00:00'), '15:30', 'Electrical Engineering Lab, LDCE',
        'Design a small solar charging station for a campus study area. Teams will estimate energy demand, select components and present a cost sheet.', 'Requesting access to six laboratory benches.',
        TIMESTAMP(ADDDATE(today_ist,-1),'10:00:00'), 'Pending', NULL, NULL, NULL);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('14269380e1aaede912fae97d0be78a42',256),
        'Pending', 4500, 4500, 'Solar cells, connectors and mounting materials', '', 'None', NULL, '', TIMESTAMP(ADDDATE(today_ist,-1),'12:15:00'));
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Manav Joshi', 'manav@example.org', '+91 00000 00102', 'Public Speaking for Engineers', 'Workshop',
        TIMESTAMP(ADDDATE(first_sat,39),'14:00:00'), '16:00', 'Seminar Hall 2, LDCE',
        'Students will deliver a three-minute technical presentation and receive feedback from alumni speakers.', 'A microphone and projector are needed.',
        TIMESTAMP(ADDDATE(today_ist,-2),'10:00:00'), 'Pending', NULL, NULL, NULL);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('a7138d4c702c72b6b281811a9402ea9a',256),
        'None', NULL, NULL, '', '', 'Requested', 600, 'Audio equipment and room setup', TIMESTAMP(ADDDATE(today_ist,-2),'12:15:00'));
    INSERT INTO event_requests
        (requester,email,phone,title,category,starts,end_time,location,description,notes,
         submitted_at,status,decided_at,decided_by,event_id)
    VALUES ('Tara Vyas', 'tara@example.org', '+91 00000 00106', 'Student Research Poster Session', 'Technical',
        TIMESTAMP(ADDDATE(first_sat,7),'10:00:00'), '14:00', 'Innovation Centre, LDCE',
        'Research teams will present posters and answer questions about their experimental methods and findings.', 'Requested the same hall and time slot as the Engineering Design Expo.',
        TIMESTAMP(ADDDATE(today_ist,-6),'10:00:00'), 'Rejected', TIMESTAMP(ADDDATE(today_ist,-5),'15:30:00'), 'Admin123', NULL);
    SET req_no = LAST_INSERT_ID();
    INSERT INTO gather_request_funds
        (request_id,access_hash,support_status,original_amount,support_amount,support_reason,
         review_note,charge_status,charge_amount,charge_note,changed_at)
    VALUES (req_no, SHA2('fdfe1d2b3980332256e1a9b34b291bcd',256),
        'Rejected', 2000, 2000, 'Poster printing', 'The venue is already reserved for the Engineering Design Expo. Please propose a new date.', 'None', NULL, '', TIMESTAMP(ADDDATE(today_ist,-5),'15:30:00'));

    IF (SELECT COUNT(*) FROM events) <> 9
       OR (SELECT COUNT(*) FROM gather_event_info) <> 9
       OR (SELECT COUNT(*) FROM gather_box_office WHERE is_open=1) <> 8
       OR (SELECT COUNT(*) FROM gather_registrations) <> 12
       OR (SELECT COUNT(*) FROM event_requests) <> 7
       OR (SELECT COUNT(*) FROM gather_request_funds) <> 7
       OR (SELECT COUNT(*) FROM event_requests WHERE status='Approved' AND event_id IS NOT NULL) <> 4
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unexpected demo counts. Changes rolled back.';
    END IF;
    COMMIT;
END$$
DELIMITER ;

CALL gather_faculty_demo_84d1();
DROP PROCEDURE gather_faculty_demo_84d1;

-- Expected dashboard: 9 events, 2 pending, 4 approved and 1 rejected.
SELECT (SELECT COUNT(*) FROM events) AS total_events,
       SUM(status='Pending') AS pending_requests, SUM(status='Approved') AS approved_requests,
       SUM(status='Rejected') AS rejected_requests FROM event_requests;

SELECT e.title, e.starts, i.category, b.price AS fee_inr, b.capacity, b.is_open AS booking_open
FROM events e JOIN gather_event_info i ON i.event_id=e.id
JOIN gather_box_office b ON b.event_id=e.id ORDER BY e.starts;

-- Private test references for the presenter. No real payment is collected.
SELECT 'Solar Energy Design Sprint' AS request_title,
       '14269380e1aaede912fae97d0be78a42' AS private_tracking_code;
SELECT 'Alumni Connect: First Jobs in Engineering' AS event_title,
       'Ananya Trivedi' AS attendee, 'GT-F1795095B27BC38CD404E86FA7CC033B' AS single_use_check_in_code;
