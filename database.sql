-- CSCI410 Project 2 - Peer Tutoring database

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,          -- store password_hash() output
    role ENUM('student','admin') NOT NULL DEFAULT 'student',
    is_tutor TINYINT(1) NOT NULL DEFAULT 0,
    token CHAR(64) UNIQUE,
    token_expiry DATETIME
) ENGINE=InnoDB;

-- A code is emailed here first; insert into users only after it is confirmed
CREATE TABLE email_verifications (
    email VARCHAR(100) PRIMARY KEY,
    code_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    attempts INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- One row per CAPTCHA challenge; delete it after one attempt
CREATE TABLE captchas (
    captcha_id CHAR(32) PRIMARY KEY,
    answer_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL
) ENGINE=InnoDB;

CREATE TABLE subjects (
    subject_id INT AUTO_INCREMENT PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE tutor_subjects (
    tutor_id INT NOT NULL,
    subject_id INT NOT NULL,
    PRIMARY KEY (tutor_id, subject_id),
    FOREIGN KEY (tutor_id) REFERENCES users(user_id),
    FOREIGN KEY (subject_id) REFERENCES subjects(subject_id)
) ENGINE=InnoDB;

CREATE TABLE rooms (
    room_id INT AUTO_INCREMENT PRIMARY KEY,
    room_name VARCHAR(50) NOT NULL UNIQUE,
    capacity INT NOT NULL,                   -- number of reserving students
    CHECK (capacity > 0)
) ENGINE=InnoDB;

CREATE TABLE slots (
    slot_id INT AUTO_INCREMENT PRIMARY KEY,
    tutor_id INT NOT NULL,
    subject_id INT NOT NULL,
    room_id INT NOT NULL,
    slot_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    CHECK (end_time > start_time),
    INDEX idx_tutor_date (tutor_id, slot_date),
    INDEX idx_room_date (room_id, slot_date),
    INDEX idx_subject_date (subject_id, slot_date),
    FOREIGN KEY (tutor_id, subject_id) REFERENCES tutor_subjects(tutor_id, subject_id),
    FOREIGN KEY (room_id) REFERENCES rooms(room_id)
) ENGINE=InnoDB;

CREATE TABLE reservations (
    reservation_id INT AUTO_INCREMENT PRIMARY KEY,
    slot_id INT NOT NULL,
    student_id INT NOT NULL,
    reserved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (slot_id, student_id),
    FOREIGN KEY (slot_id) REFERENCES slots(slot_id),
    FOREIGN KEY (student_id) REFERENCES users(user_id)
) ENGINE=InnoDB;