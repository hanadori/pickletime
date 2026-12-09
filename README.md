# Pickletime - Pickleball Court Reservation System

A PHP and MySQL web application for booking pickleball courts hour by hour.
Student project for WS101 (plain PHP, no frameworks).

Team members: Beejay Arquero
              Ibanez Rhey Marc
              Junrich Yvez Ligan
              David Alejandro Estilles
              Vann Phillippe Roldan

## Features

- Register, login, logout with password hashing, "Remember me" cookie
- Two roles: Admin and Customer
- **Hourly timeline:** every court has a slot for every hour (6 AM to 10 PM). Many customers can use the same court at different hours; each hour is booked separately
- Each court has its own price per hour. Customers can tick several hours and book them at once
- **Payment:** a new booking is held for 30 minutes. The customer pays (GCash, Maya or Card, simulated) to confirm it, or the hour is released. The admin can record cash payments
- **Cancellation and refunds:** 24 hours or more before the start = 100% refund, 2 to 24 hours = 50%, less than 2 hours = no refund. Cancellations by the admin (or a court closed for maintenance) are refunded in full. The admin marks refunds as sent
- **No-show and completed:** the admin closes bookings after the hour starts
- **Waiting list:** when an hour is fully booked, customers join the waiting list (a specific court or any court). When a booking is cancelled or its payment hold expires, the hour is offered to the person who waited longest. The admin can also assign a free court by hand
- Admin: courts (full CRUD with prices), all reservations with search and filters, waiting lists, formal Excel (.xlsx) report with CSV option
- Server-side validation, prepared statements, output escaping, sessions, cookies, error log, activity log

## Setup Instructions

1. Install XAMPP (or similar with PHP 8+ and MySQL).
2. Copy the `pickletime` folder to your web root (e.g. `C:\xampp\htdocs\pickletime`).
3. Start Apache and MySQL in the XAMPP Control Panel.
4. Open phpMyAdmin (`http://localhost/phpmyadmin`), click **Import**, choose `database/pickletime.sql` and click **Import**.
   The file starts with `DROP DATABASE`, so importing it again resets the database to the sample data.
5. Update `config/database.php` if your MySQL credentials differ (default: root, no password).
6. Update `config/config.php` and set `BASE_URL` to your folder path (e.g. `/pickletime`, or `''` if at the web root).
7. Open `http://localhost/pickletime/`.

## Default Accounts (password for all: `password`)

- **Admin**: `admin`
- **Customer**: `customer1`
- **Customer**: `customer2`

## Settings you can change (`config/config.php`)

Opening hours, how many days ahead customers can book, the daily hour limit, the payment hold time, and the refund policy numbers.

## Demo ideas

- `customer1` holds Court 1 tomorrow at 9 AM and `customer2` is on the waiting list for it. Cancel the booking as `customer1` and watch the hour move to `customer2`.
- Book an hour, pay for it, then cancel it to see the refund. As `admin`, open All Reservations and mark the refund as sent.
- As `admin`, set a court to Maintenance: its upcoming bookings are cancelled and refunded.
- Export the Excel report (or CSV) from All Reservations (it follows the filters you chose).

## Project Structure

```
pickletime/
  index.php
  config/        config.php (settings), database.php (PDO connection)
  includes/      auth.php, functions.php (general helpers), booking.php (booking, payment, refund and waiting list rules), header.php, footer.php
  pages/         login, register, logout, dashboard, courts, reserve (timeline), my_reservations
  pages/admin/   courts, reservations, waiting, export
  assets/        css/style.css, images/
  database/      pickletime.sql
  logs/          error.log, activity.log
```

## Notes

This is a student project for WS101. Payments are simulated (no real payment gateway).
