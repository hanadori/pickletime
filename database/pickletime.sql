-- Pickletime Database Schema
-- Reservation system for pickleball courts (hourly slots, payments, refunds, waiting list)
--
-- NOTE: this file starts with DROP DATABASE, so importing it again resets the
-- database to the sample data below. Export your own data first if you need it.

DROP DATABASE IF EXISTS pickletime;
CREATE DATABASE pickletime CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pickletime;

-- Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'customer') DEFAULT 'customer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Courts table (a court is either open for booking or closed for maintenance;
-- who is using it is tracked per hour in the reservations table)
CREATE TABLE courts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL,
    status ENUM('available', 'maintenance') DEFAULT 'available',
    hourly_rate DECIMAL(8,2) NOT NULL DEFAULT 300.00,
    description TEXT,
    image VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Reservations table: one row = one court for one hour
CREATE TABLE reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    court_id INT NOT NULL,
    reservation_date DATE NOT NULL,
    time_slot VARCHAR(20) NOT NULL,
    status ENUM('pending', 'confirmed', 'completed', 'cancelled', 'no_show') DEFAULT 'pending',
    amount DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    payment_status ENUM('unpaid', 'paid', 'refund_pending', 'refunded', 'no_refund') DEFAULT 'unpaid',
    payment_method VARCHAR(20) DEFAULT NULL,
    payment_ref VARCHAR(50) DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    refund_amount DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    cancel_reason VARCHAR(255) DEFAULT NULL,
    cancelled_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_slot (court_id, reservation_date, time_slot),
    -- RESTRICT keeps booking and payment records: a court or user with bookings cannot be deleted
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (court_id) REFERENCES courts(id) ON DELETE RESTRICT
);

-- Waiting list table (court_id NULL means any court)
CREATE TABLE waiting_list (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    court_id INT NULL,
    preferred_date DATE NOT NULL,
    preferred_time VARCHAR(20) NOT NULL,
    status ENUM('waiting', 'assigned', 'cancelled', 'expired') DEFAULT 'waiting',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (court_id) REFERENCES courts(id) ON DELETE CASCADE
);

-- Sample data
-- All three accounts use the password: password
INSERT INTO users (username, email, password, role) VALUES
('admin', 'admin@pickletime.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('customer1', 'customer1@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer'),
('customer2', 'customer2@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer');

INSERT INTO courts (name, status, hourly_rate, description) VALUES
('Court 1', 'available', 300.00, 'Main outdoor court with good lighting'),
('Court 2', 'available', 350.00, 'Indoor court, air-conditioned'),
('Court 3', 'maintenance', 300.00, 'Under repair, expected back soon');

-- Dates are relative to the day you import, so the demo data is always current
INSERT INTO reservations
    (user_id, court_id, reservation_date, time_slot, status, amount, payment_status, payment_method, payment_ref, paid_at, refund_amount, cancel_reason, cancelled_at)
VALUES
-- Tomorrow: customer1 and customer2 on Court 1, both paid
(2, 1, CURDATE() + INTERVAL 1 DAY, '09:00-10:00', 'confirmed', 300.00, 'paid', 'GCash', 'GC1234567', NOW(), 0.00, NULL, NULL),
(3, 1, CURDATE() + INTERVAL 1 DAY, '10:00-11:00', 'confirmed', 300.00, 'paid', 'Maya', 'MY7654321', NOW(), 0.00, NULL, NULL),
-- A cancelled booking that was fully refunded
(2, 2, CURDATE() + INTERVAL 2 DAY, '16:00-17:00', 'cancelled', 350.00, 'refunded', 'GCash', 'GC2223334', NOW(), 350.00, 'Change of plans', NOW()),
-- Yesterday: one finished booking, and one that still needs the admin to mark Completed or No-show
(2, 1, CURDATE() - INTERVAL 1 DAY, '08:00-09:00', 'completed', 300.00, 'paid', 'Cash', NULL, NOW(), 0.00, NULL, NULL),
(3, 2, CURDATE() - INTERVAL 1 DAY, '07:00-08:00', 'confirmed', 350.00, 'paid', 'GCash', 'GC9998887', NOW(), 0.00, NULL, NULL);

-- customer2 is waiting for Court 1 tomorrow at 09:00 (customer1 holds it: cancel it to see the waiting list work)
INSERT INTO waiting_list (user_id, court_id, preferred_date, preferred_time, status) VALUES
(3, 1, CURDATE() + INTERVAL 1 DAY, '09:00-10:00', 'waiting');
