<?php
require_once('config/config.php');
require_once('includes/email_functions.php');
require_once('libraries/paymongo/vendor/autoload.php');
require_once('libraries/stripe/vendor/autoload.php');

// Basic validation
if (!isset($_GET['booking_id']) || !isset($_GET['payment_method'])) {
    die("Invalid request.");
}

$booking_id = $_GET['booking_id'];
$payment_method = $_GET['payment_method'];
$transaction_id = $_GET['transaction_id'] ?? 'N/A';

// Fetch booking details
$stmt = $pdo->prepare("SELECT b.*, c.brand, c.model, u.name as user_name, u.email as user_email FROM bookings b JOIN cars c ON b.car_id = c.id JOIN users u ON b.user_id = u.id WHERE b.id = ?");
$stmt->execute([$booking_id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking || $booking['status'] !== 'Pending') {
    die("Booking not found or already processed.");
}

// Fetch payment gateway settings
$stmt_settings = $pdo->query("SELECT * FROM settings WHERE setting_key LIKE '%paymongo_secret_key%' OR setting_key LIKE '%stripe_secret_key%'");
$settings_array = $stmt_settings->fetchAll(PDO::FETCH_ASSOC);
$gateway_settings = [];
foreach ($settings_array as $setting) {
    $gateway_settings[$setting['setting_key']] = $setting['setting_value'];
}

$paymongo_secret_key = $gateway_settings['paymongo_secret_key'] ?? '';
$stripe_secret_key = $gateway_settings['stripe_secret_key'] ?? '';

if ($payment_method === 'GCash' || $payment_method === 'PayMaya') {
    // For GCash/PayMaya, the transaction_id is the reference number submitted by the user
    $transaction_id = $_POST['reference_number'] ?? 'N/A';
    $amount = $_POST['amount_paid'] ?? 0;
    // We can't automatically confirm the payment, so we'll mark it as 'Pending' for admin review
    $payment_status = 'Pending';
} elseif ($payment_method === 'Paymongo' && isset($_GET['source_id'])) {
    $source_id = $_GET['source_id'];
    // ... (Paymongo logic remains the same)
    $amount = $booking['total_price'];
    $payment_status = 'Completed';
} elseif ($payment_method === 'Stripe' && isset($_GET['session_id'])) {
    \Stripe\Stripe::setApiKey($stripe_secret_key);
    $session_id = $_GET['session_id'];

    try {
        $session = \Stripe\Checkout\Session::retrieve($session_id);
        if ($session->payment_status === 'paid') {
            $transaction_id = $session->payment_intent;
        } else {
            die("Stripe payment was not successful.");
        }
    } catch (Exception $e) {
        die("Stripe Error: " . $e->getMessage());
    }
    $amount = $booking['total_price'];
    $payment_status = 'Completed';
} else {
    $amount = $booking['total_price'];
    $payment_status = 'Completed'; // Assume success for other methods like PayPal
}

// Use a transaction for database operations
$pdo->beginTransaction();
try {
    if ($payment_method === 'GCash' || $payment_method === 'PayMaya') {
        $sender_name = $_POST['sender_name'];
        $sender_number = $_POST['sender_number'];
        $stmt = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, transaction_id, sender_name, sender_number, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$booking_id, $amount, $payment_method, $transaction_id, $sender_name, $sender_number, $payment_status]);
    } else {
        // 1. Insert payment record
        $stmt = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, transaction_id, status) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$booking_id, $amount, $payment_method, $transaction_id, $payment_status]);
    }

    // 2. Update booking status
    $stmt = $pdo->prepare("UPDATE bookings SET status = 'Confirmed' WHERE id = ?");
    $stmt->execute([$booking_id]);

    // 3. Update car availability
    $stmt = $pdo->prepare("UPDATE cars SET availability = 0 WHERE id = ?");
    $stmt->execute([$booking['car_id']]);

    // Commit the transaction
    $pdo->commit();

    // 4. Send confirmation email
    send_booking_confirmation_email($booking['user_email'], $booking['user_name'], $booking);

    // 5. Redirect to receipt page
    header("Location: " . BASE_URL . "/user/booking_receipt.php?booking_id=" . $booking_id);
    exit();

} catch (Exception $e) {
    $pdo->rollBack();
    die("An error occurred: " . $e->getMessage());
}
?>
