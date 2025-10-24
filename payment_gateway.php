<?php
require_once('config/config.php');

require_once('includes/email_functions.php');
require_once('libraries/paymongo/vendor/autoload.php');
require_once('libraries/stripe/vendor/autoload.php');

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
$stmt_settings = $pdo->query("SELECT * FROM settings WHERE setting_key LIKE '%paypal%' OR setting_key LIKE '%paymongo%' OR setting_key LIKE '%stripe%'");
$settings_array = $stmt_settings->fetchAll(PDO::FETCH_ASSOC);
$gateway_settings = [];
foreach ($settings_array as $setting) {
    $gateway_settings[$setting['setting_key']] = $setting['setting_value'];
}

$paypal_client_id = $gateway_settings['paypal_client_id'] ?? '';
$paymongo_public_key = $gateway_settings['paymongo_public_key'] ?? '';
$stripe_secret_key = $gateway_settings['stripe_secret_key'] ?? '';
$stripe_publishable_key = $gateway_settings['stripe_publishable_key'] ?? '';

// Check if the booking is already confirmed or paid
if ($booking['status'] !== 'Pending') {
    $message = '<div class="alert alert-warning">This booking has already been processed.</div>';
}

$payment_method = $_GET['method'] ?? 'paypal'; // Default to paypal

if ($payment_method === 'stripe') {
    \Stripe\Stripe::setApiKey($stripe_secret_key);

    try {
        $checkout_session = \Stripe\Checkout\Session::create([
            'payment_method_types' => ['card'],
            'line_items' => [[
                'price_data' => [
                    'currency' => 'php',
                    'product_data' => [
                        'name' => 'Car Rental Booking #' . $booking['id'],
                    ],
                    'unit_amount' => $booking['total_price'] * 100,
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            'success_url' => BASE_URL . '/payment_processing.php?booking_id=' . $booking_id . '&payment_method=Stripe&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => BASE_URL . '/payment_gateway.php?booking_id=' . $booking_id,
        ]);

        header("HTTP/1.1 303 See Other");
        header("Location: " . $checkout_session->url);
        exit();
    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">Stripe Error: ' . $e->getMessage() . '</div>';
    }
}
?>

<?php include('includes/header.php'); ?>

<?php if ($payment_method === 'paypal'): ?>
<!-- PayPal SDK -->
<script src="https://www.paypal.com/sdk/js?client-id=<?php echo $paypal_client_id; ?>&currency=PHP"></script>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <h2>Payment</h2>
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
                <h4 class="text-success"><strong>Total Amount: ₱<?php echo htmlspecialchars($booking['total_price']); ?></strong></h4>
                <hr>

                <?php if ($payment_method === 'paypal'): ?>
                <div id="paypal-button-container"></div>
                <?php elseif ($payment_method === 'paymongo'): ?>
                <button id="paymongo-payment-button" class="btn btn-primary">Pay with Paymongo</button>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
            <a href="<?php echo BASE_URL; ?>/user/booking_history.php" class="btn btn-primary">View My Bookings</a>
        <?php endif; ?>
    </div>
</div>

<script>
<?php if ($payment_method === 'paypal'): ?>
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
            window.location.href = 'payment_processing.php?booking_id=<?php echo $booking_id; ?>&payment_method=PayPal&transaction_id=' + details.id;
        });
    }
}).render('#paypal-button-container');
<?php elseif ($payment_method === 'paymongo'): ?>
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
            window.location.href = checkout_url + '&success_url=' + encodeURIComponent(success_url);
        } else {
            console.error('Paymongo source creation failed:', source);
        }
    })
    .catch(error => console.error('Error:', error));
});
<?php endif; ?>
</script>

<?php include('includes/footer.php'); ?>