<?php
session_start();
require_once('../config/config.php');

// Redirect if not logged in or not an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: ../user/login.php");
    exit();
}

if (isset($_GET['action']) && isset($_GET['id']) && isset($_GET['booking_id'])) {
    $action = $_GET['action'];
    $payment_id = $_GET['id'];
    $booking_id = $_GET['booking_id'];

    try {
        $pdo->beginTransaction();

        if ($action === 'approve') {
            // Update payment status
            $stmt = $pdo->prepare("UPDATE payments SET status = 'Completed' WHERE id = ?");
            $stmt->execute([$payment_id]);

            // Update booking status
            $stmt = $pdo->prepare("UPDATE bookings SET payment_status = 'Paid', status = 'Confirmed' WHERE id = ?");
            $stmt->execute([$booking_id]);

            // Mark car as unavailable
            $stmt = $pdo->prepare("UPDATE cars SET availability = 0 WHERE id = (SELECT car_id FROM bookings WHERE id = ?)");
            $stmt->execute([$booking_id]);

            $_SESSION['success_message'] = "Payment approved and booking confirmed.";

        } elseif ($action === 'reject') {
            // Update payment status
            $stmt = $pdo->prepare("UPDATE payments SET status = 'Failed' WHERE id = ?");
            $stmt->execute([$payment_id]);

            // Update booking status
            $stmt = $pdo->prepare("UPDATE bookings SET payment_status = 'Failed', status = 'Cancelled' WHERE id = ?");
            $stmt->execute([$booking_id]);

            $_SESSION['success_message'] = "Payment rejected and booking cancelled.";
        }

        $pdo->commit();

    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "An error occurred: " . $e->getMessage();
    }
}

header("Location: manage_payments.php");
exit();
?>