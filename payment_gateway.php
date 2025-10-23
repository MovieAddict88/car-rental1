<?php
require_once('config/config.php');

require_once('includes/email_functions.php');
require_once('libraries/paymongo/vendor/autoload.php');

// Redirect if not logged in or no booking ID is provided
if (!isset($_SESSION['user_id']) || !isset($_GET['booking_id'])) {
    header("Location: " . BASE_URL . "/user/login.php");
    exit();
}

$booking_id = $_GET['booking_id'];
$user_id = $_SESSION['user_id'];
$message = '';

// Fetch booking details to ensure it belongs to the current user
$stmt = $pdo->prepare("SELECT b.*, c.brand, c.model, u.name as user_name, u.email as user_email FROM bookings b JOIN cars c ON b.car_id = c.id JOIN users u ON b.user_id = u.id WHERE b.id = ? AND b.user_id = ?");
$stmt->execute([$booking_id, $user_id]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    // Redirect if booking not found or doesn't belong to the user
    header("Location: " . BASE_URL . "/user/booking_history.php");
    exit();
}

// Fetch payment gateway settings
$stmt_settings = $pdo->query("SELECT * FROM settings WHERE setting_key LIKE '%paypal%' OR setting_key LIKE '%paymongo%'");
$settings_array = $stmt_settings->fetchAll(PDO::FETCH_ASSOC);
$gateway_settings = [];
foreach ($settings_array as $setting) {
    $gateway_settings[$setting['setting_key']] = $setting['setting_value'];
}

$paypal_client_id = $gateway_settings['paypal_client_id'] ?? '';
$paymongo_public_key = $gateway_settings['paymongo_public_key'] ?? '';

// Check if the booking is already confirmed or paid
if ($booking['status'] !== 'Pending') {
    $message = '<div class="alert alert-warning">This booking has already been processed.</div>';
}

// Handle Payment Simulation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_payment']) && $booking['status'] === 'Pending') {
    $payment_method = 'Simulated Gateway'; // In a real app, this would be 'Stripe', 'PayPal', etc.
    $transaction_id = 'SIM_' . time() . '_' . $booking_id; // Simulated transaction ID
    $amount = $booking['total_price'];
    $payment_status = 'Completed'; // Simulate a successful payment

    // Step 1: Insert payment record
    $stmt = $pdo->prepare("INSERT INTO payments (booking_id, amount, method, transaction_id, status) VALUES (?, ?, ?, ?, ?)");

    if ($stmt->execute([$booking_id, $amount, $payment_method, $transaction_id, $payment_status])) {
        // Step 2: Update booking status to 'Confirmed'
        $stmt = $pdo->prepare("UPDATE bookings SET status = 'Confirmed' WHERE id = ?");

        if ($stmt->execute([$booking_id])) {
            // Step 3: Update car availability
            $stmt = $pdo->prepare("UPDATE cars SET availability = 0 WHERE id = ?");
            $stmt->execute([$booking['car_id']]);

            // Step 4: Send confirmation email
            send_booking_confirmation_email($booking['user_email'], $booking['user_name'], $booking);

            // Redirect to a final confirmation/receipt page
            header("Location: " . BASE_URL . "/user/booking_receipt.php?booking_id=" . $booking_id);
            exit();
        } else {
            $message = '<div class="alert alert-danger">Error updating booking status.</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Error processing payment. Please try again.</div>';
    }
}
?>

<?php include('includes/header.php'); ?>

<!-- PayPal SDK -->
<script src="https://www.paypal.com/sdk/js?client-id=<?php echo $paypal_client_id; ?>&currency=PHP"></script>

<div class="row justify-content-center">
    <div class="col-md-8">
        <h2>Payment Simulation</h2>
        <?php echo $message; ?>

        <?php if ($booking && $booking['status'] === 'Pending'): ?>
        <div class="card">
            <div class="card-header">
                <h4>Confirm Your Booking</h4>
            </div>
            <div class="card-body">
                <h5>Booking Summary</h5>
                <p><strong>Car:</strong> <?php echo htmlspecialchars($booking['brand'] . ' ' . $booking['model']); ?></p>
                <p><strong>Start Date:</strong> <?php echo htmlspecialchars($booking['start_date']); ?></p>
                <p><strong>End Date:</strong> <?php echo htmlspecialchars($booking['end_date']); ?></p>
                <h4 class="text-success"><strong>Total Amount: $<?php echo htmlspecialchars($booking['total_price']); ?></strong></h4>
                <hr>

                <!--
                    REAL PAYMENT GATEWAY INTEGRATION:
                    - Replace this form with the Stripe Elements or PayPal button.
                    - On successful payment, you would receive a transaction ID from the payment provider.
                    - The server-side logic would then handle creating the payment record and updating the booking status.
                    - For example, with Stripe, you would use their PHP library to create a charge or confirm a PaymentIntent.
                -->

                <div class="payment-methods">
                    <h5>Select Payment Method</h5>
                    <div class="list-group">
                        <a href="#" class="list-group-item list-group-item-action" id="paypal-button-container">
                            <!-- PayPal button will be rendered here -->
                        </a>
                        <a href="#" class="list-group-item list-group-item-action" data-bs-toggle="modal" data-bs-target="#paymongo-modal">
                            Pay with Paymongo (GCash, PayMaya)
                        </a>
                    </div>
                </div>
            </div>
        </div>
        <?php else: ?>
            <a href="<?php echo BASE_URL; ?>/user/booking_history.php" class="btn btn-primary">View My Bookings</a>
        <?php endif; ?>
    </div>
</div>

<!-- Paymongo Modal -->
<div class="modal fade" id="paymongo-modal" tabindex="-1" aria-labelledby="paymongoModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="paymongoModalLabel">Pay with Paymongo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>You will be redirected to Paymongo to complete your payment.</p>
                <button id="paymongo-payment-button" class="btn btn-primary">Pay with Paymongo</button>
            </div>
        </div>
    </div>
</div>

<script>
paypal.Buttons({
    createOrder: function(data, actions) {
        return actions.order.create({
            purchase_units: [{
                amount: {
                    value: '<?php echo $booking['total_price']; ?>',
                    currency_code: 'PHP'
                }
            }]
        });
    },
    onApprove: function(data, actions) {
        return actions.order.capture().then(function(details) {
            // Redirect to a processing page with transaction details
            window.location.href = 'payment_processing.php?booking_id=<?php echo $booking_id; ?>&payment_method=PayPal&transaction_id=' + details.id;
        });
    }
}).render('#paypal-button-container');

document.getElementById('paymongo-payment-button').addEventListener('click', function(e) {
    e.preventDefault();

    const data = {
        data: {
            attributes: {
                amount: <?php echo $booking['total_price'] * 100; ?>,
                billing: {
                    name: '<?php echo $booking['user_name']; ?>',
                    email: '<?php echo $booking['user_email']; ?>'
                },
                type: 'gcash',
                currency: 'PHP',
                redirect: {
                    success: '<?php echo BASE_URL; ?>/payment_processing.php?booking_id=<?php echo $booking_id; ?>&payment_method=Paymongo&source_id=',
                    failed: '<?php echo BASE_URL; ?>/payment_gateway.php?booking_id=<?php echo $booking_id; ?>'
                }
            }
        }
    };

    fetch('https://api.paymongo.com/v1/sources', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Authorization': 'Basic ' + btoa('<?php echo $paymongo_public_key; ?>')
        },
        body: JSON.stringify(data)
    })
    .then(response => response.json())
    .then(source => {
        if (source.data && source.data.attributes && source.data.attributes.redirect && source.data.attributes.redirect.checkout_url) {
            const checkout_url = source.data.attributes.redirect.checkout_url;
            const success_url = data.data.attributes.redirect.success + source.data.id;

            // A bit of a hack to pass the success url to the checkout page
            window.location.href = checkout_url + '&success_url=' + encodeURIComponent(success_url);
        } else {
            console.error('Paymongo source creation failed:', source);
        }
    })
    .catch(error => console.error('Error:', error));
});
</script>

<?php include('includes/footer.php'); ?>