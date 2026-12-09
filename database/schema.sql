CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('owner', 'mechanic', 'customer') NOT NULL,
    active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 120
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE service_bays (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE shop_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    opens_at TIME NOT NULL,
    closes_at TIME NOT NULL,
    working_days VARCHAR(7) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vehicles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    plate VARCHAR(20) NOT NULL,
    vehicle_type VARCHAR(40) NOT NULL,
    make VARCHAR(50) NOT NULL,
    model VARCHAR(50) NOT NULL,
    UNIQUE KEY customer_vehicle (customer_id, plate),
    FOREIGN KEY (customer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE appointments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    mechanic_id INT UNSIGNED NULL,
    bay_id INT UNSIGNED NULL,
    requested_at DATETIME NOT NULL,
    scheduled_at DATETIME NULL,
    scheduled_end DATETIME NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    booking_status ENUM('pending', 'proposed', 'confirmed', 'declined', 'cancelled') NOT NULL DEFAULT 'pending',
    repair_status ENUM('confirmed', 'waiting_inspection', 'inspecting', 'diagnosed', 'waiting_repair', 'repairing', 'completed') NULL,
    reported_problem VARCHAR(1000) NOT NULL,
    owner_note VARCHAR(500) NOT NULL DEFAULT '',
    schedule_warning VARCHAR(500) NOT NULL DEFAULT '',
    diagnosis VARCHAR(2000) NOT NULL DEFAULT '',
    recommended_service VARCHAR(500) NOT NULL DEFAULT '',
    arrived_at DATETIME NULL,
    inspection_started_at DATETIME NULL,
    repair_started_at DATETIME NULL,
    estimated_finish_at DATETIME NULL,
    completed_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY schedule_lookup (booking_status, scheduled_at, scheduled_end),
    KEY mechanic_schedule (mechanic_id, booking_status, scheduled_at),
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (service_id) REFERENCES services(id),
    FOREIGN KEY (mechanic_id) REFERENCES users(id),
    FOREIGN KEY (bay_id) REFERENCES service_bays(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE repair_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    appointment_id INT UNSIGNED NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    status ENUM('confirmed', 'waiting_inspection', 'inspecting', 'diagnosed', 'waiting_repair', 'repairing', 'completed') NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (appointment_id) REFERENCES appointments(id),
    FOREIGN KEY (changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO shop_settings VALUES (1, '08:00:00', '17:00:00', '123456');
INSERT INTO service_bays (name) VALUES ('Bay 1'), ('Bay 2');
INSERT INTO services (name) VALUES
    ('General inspection'), ('Oil change'), ('Brake service'),
    ('Electrical diagnostics'), ('Engine repair');
