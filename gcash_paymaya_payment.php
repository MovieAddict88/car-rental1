<?php
include('includes/header.php');

// Redirect if not logged in or no booking ID/method
if (!isset($_SESSION['user_id']) || !isset($_GET['booking_id']) || !isset($_GET['method'])) {
    header("Location: user/login.php");
    exit();
}

$booking_id = $_GET['booking_id'];
$method = $_GET['method'];
$user_id = $_SESSION['user_id'];
$message = '';

// Fetch booking details
$stmt = $pdo->prepare("SELECT b.*, c.brand, c.model FROM bookings b JOIN cars c ON b.car_id = c.id WHERE b.id = ? AND b.user_id = ?");
$stmt->execute([$booking_id, $user_id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    header("Location: user/booking_history.php");
    exit();
}

// Fetch GCash/PayMaya number
$key = ($method === 'gcash') ? 'gcash_number' : 'paymaya_number';
$stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ?");
$stmt->execute([$key]);
$payment_number = $stmt->fetchColumn();

?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <h2>Pay with <?php echo ucfirst($method); ?></h2>
        <?php echo $message; ?>

        <div class="card">
            <div class="card-header">
                <h4>Payment Instructions</h4>
            </div>
            <div class="card-body">
                <p>Please send your payment to the following <?php echo ucfirst($method); ?> number:</p>
                <h3 class="text-center"><?php echo htmlspecialchars($payment_number); ?></h3>
                <hr>
                <p>After sending the payment, please fill out the form below with your payment details.</p>

                <form action="payment_processing.php" method="POST">
                    <input type="hidden" name="booking_id" value="<?php echo $booking_id; ?>">
                    <input type="hidden" name="payment_method" value="<?php echo ucfirst($method); ?>">
                    <input type="hidden" name="amount" value="<?php echo $booking['total_price']; ?>">

                    <div class="mb-3">
                        <label for="sender_number" class="form-label"><?php echo ucfirst($method); ?> Number</label>
                        <input type="text" class="form-control" id="sender_number" name="sender_number" required>
                    </div>
                    <div class="mb-3">
                        <label for="sender_name" class="form-label"><?php echo ucfirst($method); ?> Name</label>
                        <input type="text" class="form-control" id="sender_name" name="sender_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="reference_number" class="form-label">Reference Number</label>
                        <input type="text" class="form-control" id="reference_number" name="reference_number" required>
                    </div>
                    <div class="mb-3">
                        <label for="amount_paid" class="form-label">Amount Paid</label>
                        <input type="number" step="0.01" class="form-control" id="amount_paid" name="amount_paid" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">Submit Payment Details</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include('includes/footer.php'); ?>
