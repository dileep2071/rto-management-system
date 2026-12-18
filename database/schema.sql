-- RTO Connect educational simulation only
-- Importing this file resets all RTO Connect tables and demo records
CREATE DATABASE IF NOT EXISTS rto_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rto_management;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS challans;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS appointment_slots;
DROP TABLE IF EXISTS application_events;
DROP TABLE IF EXISTS vehicle_applications;
DROP TABLE IF EXISTS licence_applications;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS contact_messages;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(20) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','customer') NOT NULL DEFAULT 'customer',
    address VARCHAR(255) NULL,
    city VARCHAR(100) NULL,
    state VARCHAR(100) NULL,
    pincode VARCHAR(10) NULL,
    status ENUM('active','suspended') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicle_applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    chassis_number VARCHAR(17) NOT NULL UNIQUE,
    engine_number VARCHAR(30) NOT NULL,
    make VARCHAR(60) NOT NULL,
    model VARCHAR(60) NOT NULL,
    vehicle_class ENUM('motorcycle','car','transport','other') NOT NULL,
    fuel_type ENUM('petrol','diesel','electric','cng','hybrid') NOT NULL,
    purchase_date DATE NOT NULL,
    status ENUM('submitted','in_review','info_required','approved','rejected','cancelled') NOT NULL DEFAULT 'submitted',
    registration_number VARCHAR(20) NULL UNIQUE,
    certificate_number VARCHAR(32) NULL UNIQUE,
    admin_note VARCHAR(500) NULL,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_vehicle_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_vehicle_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    INDEX idx_vehicle_user_status (user_id, status),
    INDEX idx_vehicle_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE licence_applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    licence_type ENUM('learner','permanent','renewal') NOT NULL,
    licence_class ENUM('MCWG','LMV','HMV') NOT NULL,
    date_of_birth DATE NOT NULL,
    blood_group VARCHAR(5) NULL,
    status ENUM('submitted','in_review','info_required','approved','rejected','cancelled') NOT NULL DEFAULT 'submitted',
    licence_number VARCHAR(32) NULL UNIQUE,
    issue_date DATE NULL,
    expiry_date DATE NULL,
    admin_note VARCHAR(500) NULL,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_licence_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_licence_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    INDEX idx_licence_user_status (user_id, status),
    INDEX idx_licence_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE application_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    application_type ENUM('vehicle','licence') NOT NULL,
    application_id INT UNSIGNED NOT NULL,
    status VARCHAR(30) NOT NULL,
    note VARCHAR(500) NOT NULL,
    changed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_event_user FOREIGN KEY (changed_by) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE SET NULL,
    INDEX idx_application_events (application_type, application_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointment_slots (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    capacity INT UNSIGNED NOT NULL DEFAULT 4,
    booked_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_slot (appointment_date, start_time),
    CONSTRAINT chk_slot_capacity CHECK (capacity BETWEEN 1 AND 20),
    CONSTRAINT chk_slot_booked CHECK (booked_count <= capacity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    service_type ENUM('vehicle_registration','driving_test','licence_service','challan_help','general_support') NOT NULL,
    related_type ENUM('vehicle','licence') NULL,
    related_id INT UNSIGNED NULL,
    appointment_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    status ENUM('booked','confirmed','completed','cancelled','no_show') NOT NULL DEFAULT 'booked',
    notes VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_appointment_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    INDEX idx_appointment_user_date (user_id, appointment_date, status),
    INDEX idx_appointment_date_status (appointment_date, status),
    INDEX idx_appointment_related (related_type, related_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE challans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reference VARCHAR(32) NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    vehicle_application_id INT UNSIGNED NULL,
    offense VARCHAR(150) NOT NULL,
    location VARCHAR(150) NOT NULL,
    amount DECIMAL(10,2) UNSIGNED NOT NULL,
    status ENUM('unpaid','paid','void') NOT NULL DEFAULT 'unpaid',
    due_date DATE NOT NULL,
    issued_by INT UNSIGNED NOT NULL,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at TIMESTAMP NULL,
    receipt_number VARCHAR(40) NULL UNIQUE,
    admin_note VARCHAR(500) NULL,
    CONSTRAINT fk_challan_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_challan_vehicle FOREIGN KEY (vehicle_application_id) REFERENCES vehicle_applications(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_challan_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT chk_challan_amount CHECK (amount >= 100.00),
    INDEX idx_challan_user_status (user_id, status),
    INDEX idx_challan_status_due (status, due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    challan_id INT UNSIGNED NOT NULL UNIQUE,
    user_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) UNSIGNED NOT NULL,
    method ENUM('simulated_upi','simulated_card','simulated_netbanking') NOT NULL,
    receipt_number VARCHAR(40) NOT NULL UNIQUE,
    client_reference CHAR(32) NOT NULL UNIQUE,
    status ENUM('completed') NOT NULL DEFAULT 'completed',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_payment_challan FOREIGN KEY (challan_id) REFERENCES challans(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_payment_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    message VARCHAR(500) NOT NULL,
    type ENUM('info','success','warning','danger') NOT NULL DEFAULT 'info',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE RESTRICT,
    INDEX idx_notification_user_read (user_id, is_read, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contact_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20) NULL,
    subject VARCHAR(150) NOT NULL,
    message VARCHAR(2000) NOT NULL,
    status ENUM('new','in_progress','resolved') NOT NULL DEFAULT 'new',
    admin_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_message_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE activity_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    description VARCHAR(500) NOT NULL,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE RESTRICT ON DELETE SET NULL,
    INDEX idx_activity_created (created_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (setting_key, setting_value) VALUES
('office_name', 'RTO Connect Demo Office'),
('slot_capacity', '4'),
('booking_horizon', '21'),
('support_email', 'support@rtoconnect.local'),
('announcement', 'Educational simulation only. No government affiliation, real payment or official document is involved.');

-- Demo passwords are Admin@123 and Customer@123
INSERT INTO users (id, name, email, phone, password, role, address, city, state, pincode, status) VALUES
(1, 'RTO Administrator', 'admin@rtoconnect.local', '9000011111', '$2y$12$C6QDicn/QqLEbm6uHPgf3.0Ku3F0GhjtWHB6l78L9vt.ebtnsYcqy', 'admin', 'RTO Connect Demo Office', 'Tirupati', 'Andhra Pradesh', '517501', 'active'),
(2, 'Aarav Sharma', 'arav@example.com', '9000022222', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', 'customer', '18, Lake View Road', 'Tirupati', 'Andhra Pradesh', '517501', 'active'),
(3, 'Meera Patel', 'meera@example.com', '9000033333', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', 'customer', '27, Temple Street', 'Vijayawada', 'Andhra Pradesh', '520001', 'active'),
(4, 'Kabir Reddy', 'suspended@example.com', '9000044444', '$2y$12$rpm3R5SDjVNb.z8UxxeTj.MSps/ybUzbTRvs/DD39Cfqw0zijd1Fa', 'customer', '42, Hill Colony', 'Tirupati', 'Andhra Pradesh', '517501', 'suspended');

INSERT INTO vehicle_applications (id, reference, user_id, chassis_number, engine_number, make, model, vehicle_class, fuel_type, purchase_date, status, registration_number, certificate_number, admin_note, reviewed_by, reviewed_at, created_at) VALUES
(1, 'RTO-V-DEMO1001', 2, 'RTODEMO0000000001', 'DEMO-ENG-1001', 'Toyota', 'Innova Crysta', 'car', 'diesel', DATE_SUB(CURRENT_DATE, INTERVAL 400 DAY), 'approved', 'AP39ZD1001', 'RTO-CERT-DEMO1001', 'Demo registration approved', 1, DATE_SUB(NOW(), INTERVAL 300 DAY), DATE_SUB(NOW(), INTERVAL 305 DAY)),
(2, 'RTO-V-DEMO1002', 2, 'RTODEMO0000000002', 'DEMO-ENG-1002', 'Hyundai', 'Creta', 'car', 'petrol', DATE_SUB(CURRENT_DATE, INTERVAL 20 DAY), 'submitted', NULL, NULL, NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 2 DAY)),
(3, 'RTO-V-DEMO1003', 3, 'RTODEMO0000000003', 'DEMO-ENG-1003', 'TVS', 'Jupiter', 'motorcycle', 'petrol', DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY), 'in_review', NULL, NULL, 'Verifying demo chassis details', 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY));

INSERT INTO licence_applications (id, reference, user_id, licence_type, licence_class, date_of_birth, blood_group, status, licence_number, issue_date, expiry_date, admin_note, reviewed_by, reviewed_at, created_at) VALUES
(1, 'RTO-L-DEMO1001', 2, 'permanent', 'LMV', '1998-05-14', 'O+', 'approved', 'RTO-DL-DEMO1001', DATE_SUB(CURRENT_DATE, INTERVAL 1 YEAR), DATE_ADD(CURRENT_DATE, INTERVAL 5 YEAR), 'Demo licence issued', 1, DATE_SUB(NOW(), INTERVAL 1 YEAR), DATE_SUB(NOW(), INTERVAL 1 YEAR)),
(2, 'RTO-L-DEMO1002', 2, 'learner', 'MCWG', '1998-05-14', 'O+', 'submitted', NULL, NULL, NULL, NULL, NULL, NULL, DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 'RTO-L-DEMO1003', 3, 'permanent', 'LMV', '1996-08-22', 'B+', 'info_required', NULL, NULL, NULL, 'Please review and resubmit your date of birth details', 1, DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY));

INSERT INTO application_events (application_type, application_id, status, note, changed_by, created_at)
SELECT 'vehicle', id, status, 'Seeded demonstration event', COALESCE(reviewed_by, user_id), created_at FROM vehicle_applications;
INSERT INTO application_events (application_type, application_id, status, note, changed_by, created_at)
SELECT 'licence', id, status, 'Seeded demonstration event', COALESCE(reviewed_by, user_id), created_at FROM licence_applications;

INSERT INTO appointment_slots (id, appointment_date, start_time, end_time, capacity, booked_count) VALUES
(1, DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), '09:00:00', '10:00:00', 4, 1),
(2, DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY), '10:00:00', '11:00:00', 4, 1),
(3, DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY), '11:00:00', '12:00:00', 4, 1);

INSERT INTO appointments (id, reference, user_id, service_type, related_type, related_id, appointment_date, start_time, end_time, status, notes, created_at) VALUES
(1, 'RTO-A-DEMO1001', 2, 'vehicle_registration', 'vehicle', 2, DATE_ADD(CURRENT_DATE, INTERVAL 1 DAY), '09:00:00', '10:00:00', 'confirmed', 'Bring the demo chassis and purchase records', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'RTO-A-DEMO1002', 3, 'driving_test', 'licence', 3, DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY), '10:00:00', '11:00:00', 'booked', 'Demo driving test slot', NOW()),
(3, 'RTO-A-DEMO1003', 2, 'general_support', NULL, NULL, DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY), '11:00:00', '12:00:00', 'completed', 'Completed demo support visit', DATE_SUB(NOW(), INTERVAL 3 DAY));

INSERT INTO challans (id, reference, user_id, vehicle_application_id, offense, location, amount, status, due_date, issued_by, issued_at, paid_at, receipt_number, admin_note) VALUES
(1, 'RTO-C-DEMO1001', 2, 1, 'Demo over-speeding in a school zone', 'Demo Ring Road', 1500.00, 'unpaid', DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY), 1, DATE_SUB(NOW(), INTERVAL 2 DAY), NULL, NULL, NULL),
(2, 'RTO-C-DEMO1002', 2, 1, 'Demo parking violation', 'Demo Market Road', 500.00, 'paid', DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY), 1, DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), 'RTO-RCPT-DEMO1001', NULL),
(3, 'RTO-C-DEMO1003', 3, NULL, 'Demo signal violation', 'Demo Junction', 2000.00, 'unpaid', DATE_ADD(CURRENT_DATE, INTERVAL 10 DAY), 1, DATE_SUB(NOW(), INTERVAL 1 DAY), NULL, NULL, NULL);

INSERT INTO payments (id, challan_id, user_id, amount, method, receipt_number, client_reference, created_at) VALUES
(1, 2, 2, 500.00, 'simulated_upi', 'RTO-RCPT-DEMO1001', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', DATE_SUB(NOW(), INTERVAL 3 DAY));

INSERT INTO notifications (user_id, title, message, type) VALUES
(2, 'Welcome to RTO Connect', 'Your fictional vehicle, licence, appointment and challan records are ready to explore.', 'info'),
(2, 'Appointment confirmed', 'RTO-A-DEMO1001 is confirmed for your demo vehicle registration visit.', 'success'),
(2, 'Challan payment due', 'RTO-C-DEMO1001 is unpaid. Any payment in this project is only a simulation.', 'warning'),
(3, 'Information required', 'Review RTO-L-DEMO1003 and resubmit the requested licence details.', 'warning');

INSERT INTO contact_messages (name, email, phone, subject, message, status) VALUES
('Demo Visitor', 'visitor@example.com', '9000055555', 'Appointment guidance', 'Please explain how demo appointment slots work.', 'new');
