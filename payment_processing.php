<?php
require_once('config/config.php');
require_once('includes/email_functions.php');
require_once('libraries/paymongo/vendor/autoload.php');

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

// Fetch Paymongo secret key
$stmt_settings = $pdo->query("SELECT setting_value FROM settings WHERE setting_key = 'paymongo_secret_key'");
$paymongo_secret_key = $stmt_settings->fetchColumn();

if ($payment_method === 'Paymongo' && isset($_GET['source_id'])) {
    $source_id = $_GET['source_id'];

    $client = new \Paymongo\PaymongoClient($paymongo_secret_key);
    $payment = $client->payments->create([
        'data' => [
            'attributes' => [
                'amount' => $booking['total_price'] * 100,
                'source' => [
                    'id' => $source_id,
                    'type' => 'source'
                ],
                'currency' => 'PHP'
            ]
        ]
    ]);

    $transaction_id = $payment->id;
}

$amount = $booking['total_price'];
$payment_status = 'Completed'; // Assume success for this example

// Use a transaction for database operations
$pdo->beginTransaction();
try {
    // 1. Insert payment record
    $stmt = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, transaction_id, status) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$booking_id, $amount, $payment_method, $transaction_id, $payment_status]);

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
