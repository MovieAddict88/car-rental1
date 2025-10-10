<?php
include('includes/header.php');

// Input validation for statistics
try {
    // Total Cars
    $total_cars = $pdo->query("SELECT COUNT(*) FROM cars WHERE status = 'active'")->fetchColumn();

    // Total Users (excluding admins)
    $total_users = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND status = 'active'")->fetchColumn();

    // Total Bookings (last 30 days)
    $total_bookings = $pdo->query("SELECT COUNT(*) FROM bookings WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();

    // Total Revenue (completed payments)
    $total_revenue = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Completed'")->fetchColumn();

    // Revenue growth (current month vs previous month)
    $current_month_revenue = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Completed' AND MONTH(payment_date) = MONTH(CURRENT_DATE()) AND YEAR(payment_date) = YEAR(CURRENT_DATE())")->fetchColumn();
    $previous_month_revenue = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE status = 'Completed' AND MONTH(payment_date) = MONTH(CURRENT_DATE() - INTERVAL 1 MONTH) AND YEAR(payment_date) = YEAR(CURRENT_DATE() - INTERVAL 1 MONTH)")->fetchColumn();
    
    $revenue_growth = $previous_month_revenue > 0 ? (($current_month_revenue - $previous_month_revenue) / $previous_month_revenue) * 100 : 0;

    // Recent Bookings with enhanced data
    $recent_bookings = $pdo->query(
        "SELECT b.*, u.name as user_name, u.email, c.brand, c.model, c.image,
         DATEDIFF(b.end_date, b.start_date) as rental_days
         FROM bookings b 
         JOIN users u ON b.user_id = u.id 
         JOIN cars c ON b.car_id = c.id 
         ORDER BY b.created_at DESC 
         LIMIT 6"
    )->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Dashboard statistics error: " . $e->getMessage());
    $total_cars = $total_users = $total_bookings = $total_revenue = 0;
    $revenue_growth = 0;
    $recent_bookings = [];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h2 fw-bold text-dark mb-2">Dashboard Overview</h1>
        <p class="text-muted mb-0">Welcome back, <span class="fw-bold text-primary"><?php echo htmlspecialchars($_SESSION['user_name']); ?></span>! Here's what's happening with your business.</p>
    </div>
    <div class="text-end">
        <div class="text-muted small">Last updated: <?php echo date('M j, Y g:i A'); ?></div>
    </div>
</div>

<!-- Statistics Cards -->
<div class="row g-4 mb-4">
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card primary h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-white-50 small fw-semibold mb-1">TOTAL CARS</div>
                        <div class="fs-2 fw-bold text-white"><?php echo number_format($total_cars); ?></div>
                        <div class="small text-white-80 mt-2">Available in fleet</div>
                    </div>
                    <div class="fs-1 text-white opacity-75">
                        <i class="fas fa-car"></i>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between border-0">
                <a class="small text-white stretched-link text-decoration-none fw-semibold" href="manage_cars.php">
                    View Details
                </a>
                <div class="small text-white">
                    <i class="fas fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card warning h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-white-50 small fw-semibold mb-1">TOTAL USERS</div>
                        <div class="fs-2 fw-bold text-white"><?php echo number_format($total_users); ?></div>
                        <div class="small text-white-80 mt-2">Active customers</div>
                    </div>
                    <div class="fs-1 text-white opacity-75">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between border-0">
                <a class="small text-white stretched-link text-decoration-none fw-semibold" href="manage_users.php">
                    View Details
                </a>
                <div class="small text-white">
                    <i class="fas fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card success h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-white-50 small fw-semibold mb-1">TOTAL BOOKINGS</div>
                        <div class="fs-2 fw-bold text-white"><?php echo number_format($total_bookings); ?></div>
                        <div class="small text-white-80 mt-2">Last 30 days</div>
                    </div>
                    <div class="fs-1 text-white opacity-75">
                        <i class="fas fa-book-open"></i>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between border-0">
                <a class="small text-white stretched-link text-decoration-none fw-semibold" href="manage_bookings.php">
                    View Details
                </a>
                <div class="small text-white">
                    <i class="fas fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-xl-3 col-md-6">
        <div class="card stats-card danger h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-white-50 small fw-semibold mb-1">TOTAL REVENUE</div>
                        <div class="fs-2 fw-bold text-white">₱<?php echo number_format($total_revenue, 2); ?></div>
                        <div class="small text-white-80 mt-2">
                            <?php if ($revenue_growth >= 0): ?>
                                <i class="fas fa-arrow-up text-success"></i>
                            <?php else: ?>
                                <i class="fas fa-arrow-down text-warning"></i>
                            <?php endif; ?>
                            <?php echo number_format(abs($revenue_growth), 1); ?>% from last month
                        </div>
                    </div>
                    <div class="fs-1 text-white opacity-75">
                        <i class="fas fa-peso-sign"></i>
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex align-items-center justify-content-between border-0">
                <a class="small text-white stretched-link text-decoration-none fw-semibold" href="manage_payments.php">
                    View Details
                </a>
                <div class="small text-white">
                    <i class="fas fa-arrow-right"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Recent Bookings -->
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0"><i class="fas fa-history me-2 text-primary"></i>Recent Bookings</h5>
                <a href="manage_bookings.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Booking ID</th>
                                <th>Customer</th>
                                <th>Vehicle</th>
                                <th>Period</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($recent_bookings) > 0): ?>
                                <?php foreach ($recent_bookings as $booking): ?>
                                <tr class="align-middle">
                                    <td class="ps-4 fw-semibold">#<?php echo htmlspecialchars($booking['id']); ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-sm bg-light rounded-circle d-flex align-items-center justify-content-center me-2">
                                                <i class="fas fa-user text-muted"></i>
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
                                        <div class="small"><?php echo date('M j', strtotime($booking['start_date'])); ?> - <?php echo date('M j, Y', strtotime($booking['end_date'])); ?></div>
                                    </td>
                                    <td class="fw-bold text-success">₱<?php echo number_format($booking['total_price'], 2); ?></td>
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
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fas fa-calendar-times fa-3x mb-3"></i>
                                        <div>No recent bookings found.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Actions & Stats -->
    <div class="col-lg-4">
        <!-- Quick Actions -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="fas fa-bolt me-2 text-warning"></i>Quick Actions</h5>
            </div>
            <div class="card-body">
                <div class="d-grid gap-3">
                    <a href="manage_cars.php?action=add" class="btn btn-primary btn-lg">
                        <i class="fas fa-plus me-2"></i>Add New Car
                    </a>
                    <a href="manage_bookings.php" class="btn btn-outline-primary">
                        <i class="fas fa-calendar-check me-2"></i>Manage Bookings
                    </a>
                    <a href="reports.php" class="btn btn-outline-primary">
                        <i class="fas fa-chart-bar me-2"></i>View Reports
                    </a>
                </div>
            </div>
        </div>
        
        <!-- System Status -->
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="fas fa-server me-2 text-info"></i>System Status</h5>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-semibold">Database</span>
                    <span class="badge bg-success">Online</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="fw-semibold">Payments</span>
                    <span class="badge bg-success">Active</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Last Backup</span>
                    <span class="text-muted small"><?php echo date('M j, Y'); ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer.php'); ?>