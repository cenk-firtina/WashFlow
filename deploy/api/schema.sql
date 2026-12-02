-- WashFlow / Palms Garage - MySQL semasi (Prisma schema.prisma karsiligi)
-- cPanel MySQL'de calistir (phpMyAdmin > SQL). Tablolar yoksa olusturur.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('ADMIN','OPERATOR') NOT NULL DEFAULT 'OPERATOR',
  created_at    DATETIME NOT NULL,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  name                 VARCHAR(160) NOT NULL,
  phone                VARCHAR(20) NOT NULL,
  allow_marketing_sms  TINYINT(1) NOT NULL DEFAULT 1,
  created_at           DATETIME NOT NULL,
  UNIQUE KEY uq_customers_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vehicles (
  id                     INT AUTO_INCREMENT PRIMARY KEY,
  customer_id            INT NOT NULL,
  plate                  VARCHAR(16) NOT NULL,
  brand_model            VARCHAR(120) NULL,
  segment                VARCHAR(40) NOT NULL DEFAULT 'SEDAN',
  last_visit_at          DATETIME NULL,
  last_retention_sms_at  DATETIME NULL,
  UNIQUE KEY uq_vehicles_plate (plate),
  KEY idx_vehicles_customer (customer_id),
  KEY idx_vehicles_lastvisit (last_visit_at),
  CONSTRAINT fk_vehicles_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS services (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  name             VARCHAR(120) NOT NULL,
  category         VARCHAR(60) NOT NULL DEFAULT 'Genel',
  price            DECIMAL(10,2) NOT NULL,
  duration_minutes INT NOT NULL,
  active           TINYINT(1) NOT NULL DEFAULT 1,
  KEY idx_services_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_tickets (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  ticket_code        VARCHAR(20) NOT NULL,
  vehicle_id         INT NOT NULL,
  status             ENUM('QUEUED','WASHING','DETAILING','READY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'QUEUED',
  total_price        DECIMAL(10,2) NOT NULL DEFAULT 0,
  notes              TEXT NULL,
  tracking_token     VARCHAR(16) NOT NULL,
  estimated_ready_at DATETIME NULL,
  created_at         DATETIME NOT NULL,
  completed_at       DATETIME NULL,
  UNIQUE KEY uq_tickets_code (ticket_code),
  UNIQUE KEY uq_tickets_token (tracking_token),
  KEY idx_tickets_status (status),
  KEY idx_tickets_vehicle (vehicle_id),
  KEY idx_tickets_created (created_at),
  CONSTRAINT fk_tickets_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS job_ticket_services (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id  INT NOT NULL,
  service_id INT NOT NULL,
  price      DECIMAL(10,2) NOT NULL,
  UNIQUE KEY uq_tsvc (ticket_id, service_id),
  KEY idx_tsvc_service (service_id),
  CONSTRAINT fk_tsvc_ticket FOREIGN KEY (ticket_id) REFERENCES job_tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tsvc_service FOREIGN KEY (service_id) REFERENCES services(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS message_queue (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  phone         VARCHAR(20) NOT NULL,
  type          ENUM('INTAKE','READY','RETENTION') NOT NULL,
  template_name VARCHAR(120) NULL,
  language_code VARCHAR(10) NOT NULL DEFAULT 'tr',
  params        JSON NULL,
  preview       TEXT NOT NULL,
  status        ENUM('PENDING','SENT','FAILED') NOT NULL DEFAULT 'PENDING',
  retries       INT NOT NULL DEFAULT 0,
  error_log     TEXT NULL,
  scheduled_at  DATETIME NOT NULL,
  sent_at       DATETIME NULL,
  created_at    DATETIME NOT NULL,
  KEY idx_mq_status_sched (status, scheduled_at),
  KEY idx_mq_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS system_settings (
  `key`      VARCHAR(80) PRIMARY KEY,
  value      TEXT NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vehicle_brands (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  name       VARCHAR(80) NOT NULL,
  is_popular TINYINT(1) NOT NULL DEFAULT 0,
  active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_brands_name (name),
  KEY idx_brands_popular (is_popular),
  KEY idx_brands_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS vehicle_segments (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  code       VARCHAR(40) NOT NULL,
  label      VARCHAR(60) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  active     TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_segments_code (code),
  KEY idx_segments_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
