# Pickletime - Test Guide and Test Log (WS101)

Before you start: import `database/pickletime.sql` again in phpMyAdmin (it resets everything),
open `http://localhost/pickletime/`, and press **Ctrl + F5** once so the new design loads.
Accounts: `admin`, `customer1`, `customer2` - password `password` for all.

Fill the "Actual result" and "Pass/Fail" columns yourself while testing, and take a screenshot of each
test for the manuscript.

| # | Test case | Steps / Input | Expected result | Actual result | Pass/Fail |
|---|-----------|---------------|-----------------|---------------|-----------|
| 1 | Register new user | Register > username `tester1`, valid email, password 8+ chars | Account created, can log in | | |
| 2 | Register with empty field | Leave the email blank > Register | Error message, nothing saved | | |
| 3 | Register duplicate username | Register `customer1` again | "Already taken" error | | |
| 4 | Login valid | `customer1` / `password` | Goes to dashboard | | |
| 5 | Login wrong password | `customer1` / `wrong` | Error, stays on login | | |
| 6 | Remember me | Tick the box beside "Remember me", log in, log out, open login again | Checkbox is beside its label; username is pre-filled | | |
| 7 | SQL injection on login | Username `' OR '1'='1`, any password | Login refused (prepared statements) | | |
| 8 | Customer blocked from admin | Log in as customer1, open `/pickletime/pages/admin/courts.php` | Redirected away, no admin page | | |
| 9 | Book one hour | customer1 > Book a Court > tomorrow > tick a Free cell > Reserve | Booking created as Pending, shows in My Reservations | | |
| 10 | Same hour, different customer | Log in as customer2, same date | That cell for that court shows "Booked", other courts/hours still free | | |
| 11 | Double booking blocked | customer2 tries to book an hour already taken (use a second browser tab opened before) | Error, no duplicate row | | |
| 12 | Daily limit | Book 4 hours on one date as one customer | 4th is refused (max 3 hours/day) | | |
| 13 | Past date | Change URL to `reserve.php?date=2020-01-01` | Rejected / not bookable | | |
| 14 | Pay for a booking | My Reservations > Pay > GCash, reference `GC12345678` | Status Confirmed, payment Paid | | |
| 15 | Invalid payment reference | Pay with reference `12` | Validation error, still unpaid | | |
| 16 | Cancel with full refund | Cancel a paid booking that starts 24h+ from now | Message says 100% refund; payment becomes Refund pending | | |
| 17 | Cancel with partial / no refund | Admin-made booking within 2-24h (or 0-2h) then customer cancels | 50% / 0% refund shown in the confirm box | | |
| 18 | Unpaid hold expires | Leave a booking unpaid for more than 30 minutes (or change `PAYMENT_HOLD_MINUTES` to 1 in `config/config.php`) | Booking released automatically | | |
| 19 | Join waiting list | customer2 > a "Booked" cell > Join waiting list | Entry appears under My Waiting List and in Admin > Waiting Lists with the time slot | | |
| 20 | Waiting list auto-promote | customer1 cancels the booking customer2 is waiting for | customer2 gets that hour automatically (Pending) | | |
| 21 | Admin marks refund sent | Admin > All Reservations > Refund pending row > Mark refunded | Payment becomes Refunded | | |
| 22 | Admin completes / no-show | Admin > past Confirmed booking > Mark completed | Status Completed | | |
| 23 | Court CRUD | Admin > Manage Courts > add, edit price, delete an unused court | Each action works, messages shown | | |
| 24 | Court validation | Add court with empty name or price `-5` | Error shown, nothing saved | | |
| 25 | Delete court that has bookings | Delete Court 1 | Blocked with a friendly message | | |
| 26 | Court maintenance | Set a court to Maintenance | Its upcoming bookings are cancelled with refund; hours show Closed | | |
| 27 | XSS in court name | Add court named `<script>alert(1)</script>` | Shown as plain text, no popup | | |
| 28 | Search / filter | Admin > All Reservations > search `customer1`, status Cancelled | Only matching rows | | |
| 29 | Excel report | Admin > All Reservations > Export report to Excel | Green formatted .xlsx with centered title, readable columns, summary | | |
| 30 | CSV report | Click Export CSV | CSV with title, details and summary | | |
| 31 | Logout | Click Logout, then press Back and open Dashboard | Session ended, redirected to login | | |

Tip: tests 1-8 take 10 minutes; tests 9-22 are the "real life" part your instructor asked for.
