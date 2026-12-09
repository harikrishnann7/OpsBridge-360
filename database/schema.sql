
CREATE DATABASE IF NOT EXISTS opsbridge_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE opsbridge_db;

-- ==========================================
-- 1. USER MANAGEMENT
-- ==========================================

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(191) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','engineer','customer')
        NOT NULL DEFAULT 'customer',
    status ENUM('active','inactive')
        NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ==========================================
-- 2. SERVER INVENTORY
-- ==========================================

CREATE TABLE IF NOT EXISTS servers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    hostname VARCHAR(150) NOT NULL UNIQUE,
    ip_address VARCHAR(45),
    operating_system VARCHAR(100),
    instance_id VARCHAR(50),
    availability_zone VARCHAR(30),
    environment ENUM('production','development','testing')
        DEFAULT 'production',
    status ENUM('online','offline','maintenance','unknown')
        DEFAULT 'unknown',
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ==========================================
-- 3. SLA POLICIES
-- ==========================================

CREATE TABLE IF NOT EXISTS sla_policies (
    priority ENUM('P1','P2','P3','P4') PRIMARY KEY,
    description VARCHAR(100) NOT NULL,
    response_minutes INT UNSIGNED NOT NULL,
    resolution_minutes INT UNSIGNED NOT NULL
) ENGINE=InnoDB;

-- ==========================================
-- 4. INCIDENT MANAGEMENT
-- ==========================================

CREATE TABLE IF NOT EXISTS incidents (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('P1','P2','P3','P4')
        NOT NULL DEFAULT 'P3',
    status ENUM(
        'open',
        'assigned',
        'in_progress',
        'pending',
        'resolved',
        'closed'
    ) NOT NULL DEFAULT 'open',
    category VARCHAR(100),
    server_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NOT NULL,
    assigned_to INT UNSIGNED NULL,
    response_due_at DATETIME,
    resolution_due_at DATETIME,
    responded_at DATETIME NULL,
    resolved_at DATETIME NULL,
    resolution_notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (server_id)
        REFERENCES servers(id) ON DELETE SET NULL,

    FOREIGN KEY (created_by)
        REFERENCES users(id),

    FOREIGN KEY (assigned_to)
        REFERENCES users(id) ON DELETE SET NULL,

    FOREIGN KEY (priority)
        REFERENCES sla_policies(priority),

    INDEX idx_incident_status (status),
    INDEX idx_incident_priority (priority),
    INDEX idx_incident_sla (resolution_due_at)
) ENGINE=InnoDB;

-- ==========================================
-- 5. INCIDENT COMMENTS
-- ==========================================

CREATE TABLE IF NOT EXISTS incident_comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    incident_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (incident_id)
        REFERENCES incidents(id) ON DELETE CASCADE,

    FOREIGN KEY (user_id)
        REFERENCES users(id)
) ENGINE=InnoDB;

-- ==========================================
-- 6. CHANGE MANAGEMENT
-- ==========================================

CREATE TABLE IF NOT EXISTS change_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    change_type ENUM('standard','normal','emergency')
        DEFAULT 'normal',
    risk_level ENUM('low','medium','high')
        DEFAULT 'medium',
    status ENUM(
        'requested',
        'approved',
        'rejected',
        'scheduled',
        'in_progress',
        'completed',
        'failed'
    ) DEFAULT 'requested',
    requested_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    scheduled_start DATETIME,
    scheduled_end DATETIME,
    implementation_plan TEXT,
    rollback_plan TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (requested_by)
        REFERENCES users(id),

    FOREIGN KEY (approved_by)
        REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ==========================================
-- 7. MAINTENANCE SCHEDULING
-- ==========================================

CREATE TABLE IF NOT EXISTS maintenance (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    server_id INT UNSIGNED NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    status ENUM(
        'scheduled',
        'in_progress',
        'completed',
        'cancelled'
    ) DEFAULT 'scheduled',
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (server_id)
        REFERENCES servers(id),

    FOREIGN KEY (created_by)
        REFERENCES users(id)
) ENGINE=InnoDB;

-- ==========================================
-- 8. AUDIT LOGS
-- ==========================================

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(100) NOT NULL,
    module VARCHAR(100) NOT NULL,
    record_id INT UNSIGNED NULL,
    details TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE SET NULL,

    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

-- ==========================================
-- 9. NOTIFICATIONS
-- ==========================================

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('pending','sent','failed')
        DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at DATETIME NULL,

    FOREIGN KEY (user_id)
        REFERENCES users(id)
) ENGINE=InnoDB;

-- ==========================================
-- 10. SHARED APPLICATION SESSIONS
-- ==========================================

CREATE TABLE IF NOT EXISTS sessions (
    id VARCHAR(128)
        CHARACTER SET ascii COLLATE ascii_bin
        PRIMARY KEY,
    data MEDIUMBLOB NOT NULL,
    last_activity INT UNSIGNED NOT NULL,

    INDEX idx_session_activity (last_activity)
) ENGINE=InnoDB;

