<?php

session_start();
require_once '../../includes/auth.php';
require_once '../../includes/functions.php';

require_role('admin');

$page_title = 'Manage Courts';
$errors = [];
$old = ['name' => '', 'hourly_rate' => '300', 'status' => 'available', 'description' => ''];


function court_name_exists($pdo, $name, $except_id = 0) {
    $stmt = $pdo->prepare("SELECT id FROM courts WHERE name = ? AND id <> ?");
    $stmt->execute([$name, $except_id]);
    return (bool) $stmt->fetch();
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    try {
        if ($action === 'create') {
            $old = [
                'name'        => sanitize_input($_POST['name'] ?? ''),
                'hourly_rate' => sanitize_input($_POST['hourly_rate'] ?? ''),
                'status'      => sanitize_input($_POST['status'] ?? 'available'),
                'description' => sanitize_input($_POST['description'] ?? ''),
            ];
            $errors = validate_court_input($old['name'], $old['hourly_rate'], $old['status'], $old['description']);
            if (empty($errors['name']) && court_name_exists($pdo, $old['name'])) {
                $errors['name'] = 'A court with this name already exists.';
            }

            if (empty($errors)) {
                $stmt = $pdo->prepare("INSERT INTO courts (name, description, status, hourly_rate) VALUES (?, ?, ?, ?)");
                $stmt->execute([$old['name'], $old['description'], $old['status'], $old['hourly_rate']]);
                redirect('courts.php', 'Court created successfully.');
            }
        } elseif ($action === 'update') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = sanitize_input($_POST['name'] ?? '');
            $rate = sanitize_input($_POST['hourly_rate'] ?? '');
            $status = sanitize_input($_POST['status'] ?? 'available');
            $description = sanitize_input($_POST['description'] ?? '');

            $problems = validate_court_input($name, $rate, $status, $description);
            if (empty($problems['name']) && court_name_exists($pdo, $name, $id)) {
                $problems['name'] = 'A court with this name already exists.';
            }
            if (!empty($problems)) {
                redirect('courts.php', reset($problems), 'error');
            }

            $stmt = $pdo->prepare("SELECT status FROM courts WHERE id = ?");
            $stmt->execute([$id]);
            $current = $stmt->fetch();
            if (!$current) {
                redirect('courts.php', 'Court not found.', 'error');
            }

            $stmt = $pdo->prepare("UPDATE courts SET name = ?, description = ?, status = ?, hourly_rate = ? WHERE id = ?");
            $stmt->execute([$name, $description, $status, $rate, $id]);
            $message = 'Court updated successfully.';

            
            if ($status === 'maintenance' && $current['status'] !== 'maintenance') {
                $stmt = $pdo->prepare("SELECT id, reservation_date, time_slot FROM reservations
                                       WHERE court_id = ? AND status IN ('pending', 'confirmed') AND reservation_date >= CURDATE()");
                $stmt->execute([$id]);
                $closed = 0;
                foreach ($stmt->fetchAll() as $res) {
                    if (slot_start_timestamp($res['reservation_date'], $res['time_slot']) > time()) {
                        cancel_reservation($pdo, $res['id'], 'Court closed for maintenance', 'admin');
                        $closed++;
                    }
                }
                if ($closed > 0) {
                    $message .= " $closed upcoming booking(s) were cancelled and set for a full refund.";
                }
            }
            redirect('courts.php', $message);
        } elseif ($action === 'delete') {
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM courts WHERE id = ?");
            $stmt->execute([$id]);
            redirect('courts.php', 'Court deleted successfully.');
        }
    } catch (PDOException $e) {
        log_error("Admin courts error: " . $e->getMessage());
        
        if (isset($e->errorInfo[1]) && $e->errorInfo[1] == 1451) {
            redirect('courts.php', 'This court has booking records, so it cannot be deleted. Set it to Maintenance instead.', 'error');
        }
        redirect('courts.php', 'An error occurred.', 'error');
    }
}


$courts = [];
try {
    $courts = get_all_courts($pdo);
} catch (PDOException $e) {
    log_error("List courts error: " . $e->getMessage());
}

include '../../includes/header.php';
?>

<h2>Manage Courts</h2>

<div class="card">
    <h3>Add New Court</h3>
    <form method="POST">
        <input type="hidden" name="action" value="create">

        <label for="name">Name</label>
        <input type="text" id="name" name="name" maxlength="50" value="<?php echo htmlspecialchars($old['name']); ?>" required>
        <?php if (isset($errors['name'])): ?><span class="error"><?php echo htmlspecialchars($errors['name']); ?></span><?php endif; ?>

        <label for="hourly_rate">Price per hour (₱)</label>
        <input type="number" id="hourly_rate" name="hourly_rate" min="1" max="10000" step="0.01" value="<?php echo htmlspecialchars($old['hourly_rate']); ?>" required>
        <?php if (isset($errors['hourly_rate'])): ?><span class="error"><?php echo htmlspecialchars($errors['hourly_rate']); ?></span><?php endif; ?>

        <label for="description">Description</label>
        <textarea id="description" name="description" maxlength="255"><?php echo htmlspecialchars($old['description']); ?></textarea>
        <?php if (isset($errors['description'])): ?><span class="error"><?php echo htmlspecialchars($errors['description']); ?></span><?php endif; ?>

        <label for="status">Status</label>
        <select id="status" name="status">
            <option value="available" <?php echo $old['status'] === 'available' ? 'selected' : ''; ?>>Available for booking</option>
            <option value="maintenance" <?php echo $old['status'] === 'maintenance' ? 'selected' : ''; ?>>Maintenance (closed)</option>
        </select>
        <?php if (isset($errors['status'])): ?><span class="error"><?php echo htmlspecialchars($errors['status']); ?></span><?php endif; ?>

        <button type="submit">Add Court</button>
    </form>
</div>

<h3 class="section-title">Existing Courts</h3>
<p>Who is using a court is shown hour by hour on the booking schedule. Here you only open or close a court.</p>
<div class="table-scroll">
<table>
    <tr><th>ID</th><th>Name</th><th>Price / hour</th><th>Status</th><th>Description</th><th>Actions</th></tr>
    <?php foreach ($courts as $court): ?>
        <tr>
            <td><?php echo $court['id']; ?></td>
            <td><?php echo htmlspecialchars($court['name']); ?></td>
            <td><?php echo format_money($court['hourly_rate']); ?></td>
            <td><?php echo status_badge($court['status']); ?></td>
            <td><?php echo htmlspecialchars($court['description'] ?? ''); ?></td>
            <td>
                <form method="POST" class="table-form" onsubmit="return this.status.value !== 'maintenance' || confirm('Close this court? Its upcoming bookings will be cancelled and refunded in full.');">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?php echo $court['id']; ?>">
                    <input type="text" name="name" value="<?php echo htmlspecialchars($court['name']); ?>" required placeholder="Court name" maxlength="50">
                    <input type="number" name="hourly_rate" value="<?php echo htmlspecialchars($court['hourly_rate']); ?>" min="1" max="10000" step="0.01" required placeholder="Price per hour">
                    <textarea name="description" rows="2" placeholder="Description" maxlength="255"><?php echo htmlspecialchars($court['description'] ?? ''); ?></textarea>
                    <select name="status">
                        <option value="available" <?php echo $court['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                        <option value="maintenance" <?php echo $court['status'] === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                    </select>
                    <button type="submit">Update</button>
                </form>
                <form method="POST" class="table-form" style="margin-top: 0.5rem;" onsubmit="return confirm('Delete this court? Courts that have booking records cannot be deleted.');">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo $court['id']; ?>">
                    <button type="submit" class="btn-danger">Delete</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
</table>
</div>

<?php include '../../includes/footer.php'; ?>
