<?php
include('../includes/header.php');

// Redirect if not logged in or no booking ID
if (!isset($_SESSION['user_id']) || !isset($_GET['booking_id'])) {
    header("Location: login.php");
    exit();
}

$booking_id = $_GET['booking_id'];
$user_id = $_SESSION['user_id'];

// Fetch booking details to confirm it belongs to the user
$stmt = $pdo->prepare(
    "SELECT b.*, c.brand, c.model, c.price_per_day, c.image
     FROM bookings b
     JOIN cars c ON b.car_id = c.id
     WHERE b.id = ? AND b.user_id = ? AND b.status = 'Pending'"
);
$stmt->execute([$booking_id, $user_id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    echo "<div class='alert alert-danger'>Booking not found or already processed.</div>";
    include('../includes/footer.php');
    exit();
}

// Calculate number of days for display
$date1 = new DateTime($booking['start_date']);
$date2 = new DateTime($booking['end_date']);
$interval = $date1->diff($date2);
$num_days = $interval->days;

// Fetch payment gateway settings
$stmt_settings = $pdo->query("SELECT * FROM settings WHERE setting_key LIKE '%_enabled'");
$settings_array = $stmt_settings->fetchAll(PDO::FETCH_ASSOC);
$gateway_settings = [];
foreach ($settings_array as $setting) {
    $gateway_settings[$setting['setting_key']] = $setting['setting_value'];
}
?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <h2>Booking Confirmation</h2>
        <div class="alert alert-info">Please review your booking details below and proceed to payment.</div>

        <div class="card">
            <div class="card-header">
                <h4>Booking Details</h4>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-5">
                        <img src="<?php echo BASE_URL; ?>/assets/images/<?php echo htmlspecialchars($booking['image']); ?>" class="img-fluid rounded" alt="Car Image">
                    </div>
                    <div class="col-md-7">
                        <h5><strong>Car:</strong> <?php echo htmlspecialchars($booking['brand'] . ' ' . $booking['model']); ?></h5>
                        <p><strong>Rental Period:</strong> <?php echo htmlspecialchars($booking['start_date']); ?> to <?php echo htmlspecialchars($booking['end_date']); ?></p>
                        <p><strong>Duration:</strong> <?php echo $num_days; ?> day(s)</p>
                        <p><strong>Price per day:</strong> ₱<?php echo htmlspecialchars($booking['price_per_day']); ?></p>
                        <hr>
                        <h4 class="text-primary"><strong>Total Amount: ₱<?php echo htmlspecialchars($booking['total_price']); ?></strong></h4>
                    </div>
                </div>
            </div>
            <div class="card-footer text-end">
                <button type="button" class="btn btn-success btn-lg" data-bs-toggle="modal" data-bs-target="#paymentModal">
                    Proceed to Payment
                </button>
                <a href="../public/cars.php" class="btn btn-secondary">Cancel</a>
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="paymentModalLabel">Select Payment Method</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="list-group">
                    <?php if ($gateway_settings['paypal_enabled'] ?? 0): ?>
                    <a href="../payment_gateway.php?booking_id=<?php echo $booking['id']; ?>&method=paypal" class="list-group-item list-group-item-action">
                        PayPal
                    </a>
                    <?php endif; ?>
                    <?php if ($gateway_settings['paymongo_enabled'] ?? 0): ?>
                    <a href="../payment_gateway.php?booking_id=<?php echo $booking['id']; ?>&method=paymongo" class="list-group-item list-group-item-action">
                        Paymongo
                    </a>
                    <?php endif; ?>
                    <?php if ($gateway_settings['stripe_enabled'] ?? 0): ?>
                    <a href="../payment_gateway.php?booking_id=<?php echo $booking['id']; ?>&method=stripe" class="list-group-item list-group-item-action">
                        Stripe
                    </a>
                    <?php endif; ?>
                    <?php if ($gateway_settings['gcash_enabled'] ?? 0): ?>
                    <a href="../gcash_paymaya_payment.php?booking_id=<?php echo $booking['id']; ?>&method=gcash" class="list-group-item list-group-item-action">
                        GCash
                    </a>
                    <?php endif; ?>
                    <?php if ($gateway_settings['paymaya_enabled'] ?? 0): ?>
                    <a href="../gcash_paymaya_payment.php?booking_id=<?php echo $booking['id']; ?>&method=paymaya" class="list-group-item list-group-item-action">
                        PayMaya
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('../includes/footer.php'); ?>