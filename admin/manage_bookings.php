<?php
include('includes/header.php');

$message = '';

// Handle status updates with improved logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    // CSRF protection
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $message = '<div class="alert alert-danger">Security token validation failed.</div>';
    } else {
        $booking_id = filter_var($_POST['booking_id'], FILTER_VALIDATE_INT);
        $new_status = htmlspecialchars($_POST['status']);
        $car_id = filter_var($_POST['car_id'], FILTER_VALIDATE_INT);

        if (!$booking_id || !$car_id) {
            $message = '<div class="alert alert-danger">Invalid booking or car ID.</div>';
        } else {
            // Begin transaction
            $pdo->beginTransaction();

            try {
                // Update booking status
                $stmt = $pdo->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $booking_id]);

                // Improved car availability logic
                if ($new_status === 'Confirmed') {
                    // Car becomes unavailable when booking is confirmed
                    $stmt = $pdo->prepare("UPDATE cars SET availability = 0 WHERE id = ?");
                    $stmt->execute([$car_id]);
                } elseif ($new_status === 'Completed' || $new_status === 'Cancelled') {
                    // Car becomes available again when booking is completed or cancelled
                    $stmt = $pdo->prepare("UPDATE cars SET availability = 1 WHERE id = ?");
                    $stmt->execute([$car_id]);
                }
                // For pending status, don't change car availability

                $pdo->commit();
                $message = '<div class="alert alert-success">Booking status updated successfully.</div>';
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = '<div class="alert alert-danger">Failed to update booking status: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        }
    }
}

echo $message;

// Fetch all bookings with enhanced data
try {
    $stmt = $pdo->query(
        "SELECT b.*, u.name as user_name, u.email, u.phone, c.brand, c.model, c.image,
         DATEDIFF(b.end_date, b.start_date) as rental_days,
         (b.total_price / DATEDIFF(b.end_date, b.start_date)) as price_per_day
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN cars c ON b.car_id = c.id
         ORDER BY b.created_at DESC"
    );
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Bookings fetch error: " . $e->getMessage());
    $bookings = [];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 fw-bold text-dark mb-2">Manage Bookings</h1>
        <p class="text-muted mb-0">View and manage all rental bookings in the system.</p>
    </div>
    <div class="text-end">
        <span class="badge bg-primary fs-6"><?php echo count($bookings); ?> Total Bookings</span>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="card-title mb-0"><i class="fas fa-calendar-check me-2 text-primary"></i>All Bookings</h5>
        <div class="d-flex gap-2">
            <button class="btn btn-sm btn-outline-primary" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Print
            </button>
        </div>
    </div>
    <div class="card-body">
        <?php if (count($bookings) > 0): ?>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead class="table-light">
                    <tr>
                        <th>Booking ID</th>
                        <th>Customer</th>
                        <th>Vehicle</th>
                        <th>Rental Period</th>
                        <th>Total Amount</th>
                        <th>Driver</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bookings as $booking): ?>
                    <tr class="align-middle">
                        <td class="fw-bold">#<?php echo htmlspecialchars($booking['id']); ?></td>
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="avatar-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-2">
                                    <i class="fas fa-user text-white"></i>
                                </div>
                                <div>
                                    <div class="fw-semibold"><?php echo htmlspecialchars($booking['user_name']); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($booking['email']); ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?php echo htmlspecialchars($booking['brand'] . ' ' . $booking['model']); ?></div>
                            <small class="text-muted"><?php echo $booking['rental_days']; ?> days</small>
                        </td>
                        <td>
                            <div class="small fw-semibold"><?php echo date('M j, Y', strtotime($booking['start_date'])); ?></div>
                            <div class="small text-muted">to <?php echo date('M j, Y', strtotime($booking['end_date'])); ?></div>
                        </td>
                        <td>
                            <div class="fw-bold text-success">₱<?php echo number_format($booking['total_price'], 2); ?></div>
                            <small class="text-muted">₱<?php echo number_format($booking['price_per_day'], 2); ?>/day</small>
                        </td>
                        <td>
                            <?php echo $booking['with_driver'] ? '<span class="badge bg-info">With Driver</span>' : '<span class="badge bg-secondary">No Driver</span>'; ?>
                        </td>
                        <td>
                            <span class="badge 
                                <?php
                                    switch ($booking['status']) {
                                        case 'Confirmed': echo 'bg-success'; break;
                                        case 'Pending': echo 'bg-warning'; break;
                                        case 'Cancelled': echo 'bg-danger'; break;
                                        case 'Completed': echo 'bg-info'; break;
                                        default: echo 'bg-secondary';
                                    }
                                ?>">
                                <span class="status-indicator status-<?php echo strtolower($booking['status']); ?>"></span>
                                <?php echo htmlspecialchars($booking['status']); ?>
                            </span>
                        </td>
                        <td>
                            <form method="POST" class="d-flex gap-2">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                <input type="hidden" name="car_id" value="<?php echo $booking['car_id']; ?>">
                                <select name="status" class="form-select form-select-sm" style="min-width: 120px;">
                                    <option value="Pending" <?php if($booking['status'] == 'Pending') echo 'selected'; ?>>Pending</option>
                                    <option value="Confirmed" <?php if($booking['status'] == 'Confirmed') echo 'selected'; ?>>Confirmed</option>
                                    <option value="Cancelled" <?php if($booking['status'] == 'Cancelled') echo 'selected'; ?>>Cancelled</option>
                                    <option value="Completed" <?php if($booking['status'] == 'Completed') echo 'selected'; ?>>Completed</option>
                                </select>
                                <button type="submit" name="update_status" class="btn btn-primary btn-sm">
                                    <i class="fas fa-sync-alt me-1"></i>Update
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="text-center py-5">
            <i class="fas fa-calendar-times fa-4x text-muted mb-3"></i>
            <h5 class="text-muted">No bookings found</h5>
            <p class="text-muted">There are no rental bookings in the system yet.</p>
            <a href="manage_cars.php" class="btn btn-primary">Add Cars to Get Started</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include('includes/footer.php'); ?>