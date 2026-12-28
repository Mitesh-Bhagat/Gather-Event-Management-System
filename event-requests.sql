-- Optional reference for an existing Gather installation. PHP runs these automatically.
USE gather_local;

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
