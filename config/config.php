<?php
// config/config.php
// Application settings. Change the numbers here to change how the system behaves.

date_default_timezone_set('Asia/Manila'); // Use Philippine time for dates
define('BASE_URL', '/pickletime'); // Adjust this to your folder name, e.g. '' if root, or '/yourfolder'

// Opening hours: one bookable slot for every hour from OPEN_HOUR to CLOSE_HOUR
define('OPEN_HOUR', 6);              // first slot starts at 06:00
define('CLOSE_HOUR', 22);            // last slot ends at 22:00

// Booking rules
define('MAX_ADVANCE_DAYS', 30);      // customers can book up to 30 days ahead
define('MAX_HOURS_PER_DAY', 3);      // most hours one customer can hold on the same day
define('PAYMENT_HOLD_MINUTES', 30);  // an unpaid booking is released after 30 minutes

// Cancellation policy (how much money is refunded when a customer cancels a paid booking)
define('REFUND_FULL_HOURS', 24);     // cancel 24 hours or more before start = full refund
define('REFUND_PARTIAL_HOURS', 2);   // cancel 2 hours or more before start = partial refund
define('REFUND_PARTIAL_PERCENT', 50); // the partial refund percentage; later than that = no refund
?>
