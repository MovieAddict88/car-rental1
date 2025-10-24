<?php
session_start();
require_once('config/config.php');

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: user/login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and retrieve POST data
    $booking_id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    $payment_method = filter_input(INPUT_POST, 'payment_method', FILTER_SANITIZE_STRING);
    $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_FLOAT);
    $sender_number = filter_input(INPUT_POST, 'sender_number', FILTER_SANITIZE_STRING);
    $sender_name = filter_input(INPUT_POST, 'sender_name', FILTER_SANITIZE_STRING);
    $reference_number = filter_input(INPUT_POST, 'reference_number', FILTER_SANITIZE_STRING);
    $user_id = $_SESSION['user_id'];

    if ($booking_id && $payment_method && $amount && $sender_number && $sender_name && $reference_number) {
        try {
            $pdo->beginTransaction();

            // Insert into payments table
            $stmt = $pdo->prepare("INSERT INTO payments (booking_id, user_id, payment_method, amount, status, sender_name, sender_number, reference_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$booking_id, $user_id, $payment_method, $amount, 'Pending', $sender_name, $sender_number, $reference_number]);
            $payment_id = $pdo->lastInsertId();

            // Update booking status
            $stmt = $pdo->prepare("UPDATE bookings SET payment_status = ?, status = ? WHERE id = ? AND user_id = ?");
            $stmt->execute(['Pending', 'Pending Confirmation', $booking_id, $user_id]);

            $pdo->commit();

            $_SESSION['success_message'] = "Your payment details have been submitted for verification. You will be notified once it's confirmed.";
            header("Location: user/booking_history.php");
            exit();

        } catch (Exception $e) {
            $pdo->rollBack();
            $_SESSION['error_message'] = "An error occurred: " . $e->getMessage();
            header("Location: gcash_paymaya_payment.php?booking_id=" . $booking_id . "&method=" . strtolower($payment_method));
            exit();
        }
    } else {
        $_SESSION['error_message'] = "Invalid data submitted. Please check the form and try again.";
        header("Location: gcash_paymaya_payment.php?booking_id=" . $_POST['booking_id'] . "&method=" . strtolower($_POST['payment_method']));
        exit();
    }
} else {
    header("Location: index.php");
    exit();
}
?>