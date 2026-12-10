<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$successOrder = $_SESSION['order_success'] ?? null;
unset($_SESSION['order_success']);

$error = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function getCartProducts($pdo, $cart)
{
    if (empty($cart)) {
        return [];
    }

    $ids = array_keys($cart);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("
        SELECT *
        FROM products_final
        WHERE id IN ($placeholders)
        AND status = 'active'
    ");

    $stmt->execute($ids);

    return $stmt->fetchAll();
}

function paystackRequest($endpoint, $secretKey, $data = null)
{
    $ch = curl_init('https://api.paystack.co/' . $endpoint);

    $headers = [
        'Authorization: Bearer ' . $secretKey,
        'Content-Type: application/json'
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    if ($data !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false || $curlError !== '') {
        throw new Exception('Could not connect to the payment service. Please try again.');
    }

    $result = json_decode($response, true);

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        !is_array($result) ||
        empty($result['status'])
    ) {
        throw new Exception('Paystack could not start the payment. Please try again.');
    }

    return $result;
}

$products = getCartProducts($pdo, $_SESSION['cart']);
$total = 0;

foreach ($products as $product) {
    $quantity = (int) ($_SESSION['cart'][$product['id']] ?? 0);
    $total += $product['price'] * $quantity;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {

        $error = "Invalid request. Please refresh the page and try again.";

    } else {

        $name = trim($_POST['customer_name'] ?? '');
        $email = strtolower(trim($_POST['customer_email'] ?? ''));
        $phone = trim($_POST['customer_phone'] ?? '');
        $address = trim($_POST['address_line'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $region = trim($_POST['region'] ?? '');
        $country = trim($_POST['country'] ?? '');

        $paymentMethod = $_POST['payment_method'] ?? 'cod';

        if (
            $name === '' ||
            strlen($name) > 100 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150 ||
            $phone === '' ||
            !preg_match('/^[0-9+\s()\-]{7,30}$/', $phone) ||
            $address === '' ||
            $city === '' ||
            $country === '' ||
            !in_array($paymentMethod, ['cod', 'paystack'], true)
        ) {

            $error = "Please complete all required fields with valid information.";

        } elseif (empty($_SESSION['cart'])) {

            $error = "Your cart is empty. Please add products before checkout.";

        } else {

            try {

                $paystackSettings = null;

                if ($paymentMethod === 'paystack') {

                    $configFile = __DIR__ . '/../config/paystack.php';

                    if (!file_exists($configFile)) {
                        throw new Exception('Paystack configuration file was not found.');
                    }

                    $paystackSettings = require $configFile;

                    $secretKey = $paystackSettings['secret_key'] ?? '';

                    if (
                        !is_string($secretKey) ||
                        strpos($secretKey, 'sk_test_') !== 0
                    ) {
                        throw new Exception(
                            'A valid Paystack test secret key must be configured.'
                        );
                    }

                    if (!function_exists('curl_init')) {
                        throw new Exception(
                            'PHP cURL is not enabled. Please check your PHP configuration.'
                        );
                    }
                }

                $pdo->beginTransaction();

                $ids = array_keys($_SESSION['cart']);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));

                $stmt = $pdo->prepare("
                    SELECT *
                    FROM products_final
                    WHERE id IN ($placeholders)
                    AND status = 'active'
                    FOR UPDATE
                ");

                $stmt->execute($ids);
                $orderProducts = $stmt->fetchAll();

                if (count($orderProducts) !== count($ids)) {
                    throw new Exception(
                        "One or more products are no longer available."
                    );
                }

                $total = 0;

                foreach ($orderProducts as $product) {

                    $quantity = $_SESSION['cart'][$product['id']] ?? 0;

                    if (
                        !is_int($quantity) ||
                        $quantity < 1 ||
                        $quantity > (int) $product['stock_quantity']
                    ) {
                        throw new Exception(
                            "Not enough stock for " . $product['name'] . "."
                        );
                    }

                    $total += $product['price'] * $quantity;
                }

                $userId = $_SESSION['user_id'] ?? null;

                if ($userId !== null) {

                    $userStmt = $pdo->prepare("
                        SELECT id
                        FROM users_final
                        WHERE id = ?
                        AND role = 'customer'
                    ");

                    $userStmt->execute([$userId]);

                    if (!$userStmt->fetch()) {
                        throw new Exception(
                            "Your customer session is no longer valid. Please log in again."
                        );
                    }
                }

                $stmt = $pdo->prepare("
                    INSERT INTO addresses_final
                    (
                        user_id,
                        customer_name,
                        phone,
                        address_line,
                        city,
                        region,
                        country
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $name,
                    $phone,
                    $address,
                    $city,
                    $region,
                    $country
                ]);

                $addressId = $pdo->lastInsertId();

                $stmt = $pdo->prepare("
                    INSERT INTO orders_final
                    (
                        user_id,
                        address_id,
                        total_amount,
                        order_status,
                        customer_name,
                        customer_email,
                        customer_phone
                    )
                    VALUES (?, ?, ?, 'pending', ?, ?, ?)
                ");

                $stmt->execute([
                    $userId,
                    $addressId,
                    $total,
                    $name,
                    $email,
                    $phone
                ]);

                $orderId = $pdo->lastInsertId();

                $itemStmt = $pdo->prepare("
                    INSERT INTO order_items_final
                    (
                        order_id,
                        product_id,
                        product_name,
                        quantity,
                        unit_price
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                foreach ($orderProducts as $product) {

                    $quantity = (int) $_SESSION['cart'][$product['id']];

                    $itemStmt->execute([
                        $orderId,
                        $product['id'],
                        $product['name'],
                        $quantity,
                        $product['price']
                    ]);
                }

                if ($paymentMethod === 'cod') {

                    $stockStmt = $pdo->prepare("
                        UPDATE products_final
                        SET stock_quantity = stock_quantity - ?
                        WHERE id = ?
                        AND stock_quantity >= ?
                    ");

                    foreach ($orderProducts as $product) {

                        $quantity = (int) $_SESSION['cart'][$product['id']];

                        $stockStmt->execute([
                            $quantity,
                            $product['id'],
                            $quantity
                        ]);

                        if ($stockStmt->rowCount() !== 1) {
                            throw new Exception(
                                "Stock could not be updated for " .
                                $product['name'] . ". Please try again."
                            );
                        }
                    }
                }

                if ($paymentMethod === 'cod') {
                    $paymentReference = 'COD-' . $orderId . '-' .
                        bin2hex(random_bytes(4));
                    $paymentName = 'Cash on Delivery';
                } else {
                    $paymentReference = 'GM-' . $orderId . '-' .
                        bin2hex(random_bytes(8));
                    $paymentName = 'Paystack';
                }

                $stmt = $pdo->prepare("
                    INSERT INTO payments_final
                    (
                        order_id,
                        payment_reference,
                        amount,
                        payment_method,
                        payment_status
                    )
                    VALUES (?, ?, ?, ?, 'pending')
                ");

                $stmt->execute([
                    $orderId,
                    $paymentReference,
                    $total,
                    $paymentName
                ]);

                $pdo->commit();

                if ($paymentMethod === 'cod') {

                    $_SESSION['cart'] = [];

                    $_SESSION['order_success'] = [
                        'id' => $orderId,
                        'method' => 'Cash on Delivery',
                        'status' => 'Pending'
                    ];

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header("Location: index.php");
                    exit;
                }

                $amountInPesewas = (int) round($total * 100);

                // Build Paystack's callback URL dynamically.
                $https = (
                    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
                    (($_SERVER['SERVER_PORT'] ?? '') == 443)
                );

                $scheme = $https ? 'https' : 'http';

                $scriptDirectory = rtrim(
                    dirname($_SERVER['SCRIPT_NAME']),
                    '/\\'
                );

                $callbackUrl = $scheme . '://' . $_SERVER['HTTP_HOST']
                    . $scriptDirectory . '/verify.php';

                $response = paystackRequest(
                    'transaction/initialize',
                    $secretKey,
                    [
                        'email' => $email,
                        'amount' => $amountInPesewas,
                        'currency' => 'GHS',
                        'reference' => $paymentReference,
                        'callback_url' => $callbackUrl,
                        'channels' => ['card', 'mobile_money'],
                        'metadata' => [
                            'order_id' => (int) $orderId,
                            'project' => 'Global Mamas'
                        ]
                    ]
                );

                $authorizationUrl = $response['data']['authorization_url'] ?? '';

                if (
                    !is_string($authorizationUrl) ||
                    strpos($authorizationUrl, 'https://checkout.paystack.com/') !== 0
                ) {
                    throw new Exception('The payment checkout link was not received.');
                }

                $_SESSION['pending_paystack_order'] = $orderId;

                header("Location: " . $authorizationUrl);
                exit;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Checkout database error: " . $e->getMessage());

                $error = "We could not process your order. Please try again.";

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if (
                    isset($orderId) &&
                    isset($paymentReference) &&
                    $paymentMethod === 'paystack'
                ) {
                    try {
                        $failedStmt = $pdo->prepare("
                            UPDATE payments_final
                            SET payment_status = 'failed'
                            WHERE order_id = ?
                            AND payment_reference = ?
                            AND payment_status = 'pending'
                        ");

                        $failedStmt->execute([
                            $orderId,
                            $paymentReference
                        ]);

                    } catch (PDOException $updateError) {
                        error_log($updateError->getMessage());
                    }
                }

                $error = $e->getMessage();
            }
        }
    }
}

$products = getCartProducts($pdo, $_SESSION['cart']);
$total = 0;

foreach ($products as $product) {
    $quantity = (int) ($_SESSION['cart'][$product['id']] ?? 0);
    $total += $product['price'] * $quantity;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .checkout-page {
            background: #fffaf3;
            min-height: 100vh;
            padding: 45px 20px 70px;
        }

        .checkout-container {
            max-width: 1150px;
            margin: 0 auto;
        }

        .checkout-heading {
            text-align: center;
            margin-bottom: 35px;
        }

        .checkout-heading h1 {
            color: #790f2d;
            font-size: 34px;
            margin-bottom: 10px;
        }

        .checkout-heading p {
            color: #6b625d;
        }

        .checkout-layout {
            display: grid;
            grid-template-columns: 1.4fr 0.8fr;
            gap: 30px;
            align-items: start;
        }

        .checkout-card,
        .order-summary,
        .success-card,
        .empty-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 4px 18px rgba(41, 35, 31, 0.07);
        }

        .checkout-card h2,
        .order-summary h2 {
            color: #790f2d;
            margin-bottom: 22px;
            font-size: 22px;
        }

        .checkout-form .form-group {
            margin-bottom: 18px;
        }

        .checkout-form label {
            display: block;
            color: #29231f;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .checkout-form input[type="text"],
        .checkout-form input[type="email"],
        .checkout-form input[type="tel"],
        .checkout-form textarea {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid #ded5cc;
            border-radius: 7px;
            font-size: 15px;
            font-family: inherit;
            background: #fffdf9;
        }

        .checkout-form textarea {
            min-height: 100px;
            resize: vertical;
        }

        .checkout-form input:focus,
        .checkout-form textarea:focus {
            outline: none;
            border-color: #790f2d;
            box-shadow: 0 0 0 2px rgba(121, 15, 45, 0.08);
        }

        .payment-options {
            margin-top: 28px;
        }

        .payment-option {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 16px;
            border: 1px solid #e5ddd5;
            border-radius: 8px;
            margin-bottom: 13px;
            cursor: pointer;
            background: #fffdf9;
        }

        .payment-option input {
            margin-top: 4px;
            accent-color: #790f2d;
        }

        .payment-option strong {
            display: block;
            color: #29231f;
            margin-bottom: 5px;
        }

        .payment-option small {
            color: #716963;
            line-height: 1.5;
        }

        .checkout-submit {
            width: 100%;
            border: none;
            background: #790f2d;
            color: #ffffff;
            padding: 15px;
            border-radius: 7px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 12px;
            transition: background 0.2s ease;
        }

        .checkout-submit:hover {
            background: #57091f;
        }

        .order-summary {
            position: sticky;
            top: 25px;
        }

        .summary-item {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 13px 0;
            border-bottom: 1px solid #eee7df;
            color: #514943;
        }

        .summary-item span:last-child {
            font-weight: 600;
            white-space: nowrap;
        }

        .summary-total {
            display: flex;
            justify-content: space-between;
            margin-top: 22px;
            padding-top: 17px;
            border-top: 2px solid #e0a52f;
            color: #790f2d;
            font-size: 20px;
            font-weight: 700;
        }

        .checkout-back {
            display: inline-block;
            color: #790f2d;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 25px;
        }

        .checkout-back:hover {
            color: #e0a52f;
        }

        .checkout-error {
            background: #fff0f0;
            color: #a32020;
            border: 1px solid #f0caca;
            border-radius: 7px;
            padding: 13px 16px;
            margin-bottom: 20px;
        }

        .success-card,
        .empty-card {
            max-width: 650px;
            margin: 0 auto;
            text-align: center;
        }

        .success-card h2 {
            color: #790f2d;
            margin-bottom: 15px;
        }

        .success-card p,
        .empty-card p {
            color: #625951;
            margin: 12px 0;
        }

        .success-details {
            background: #fffaf3;
            padding: 18px;
            border-radius: 8px;
            margin: 22px 0;
            text-align: left;
        }

        .success-details p {
            margin: 10px 0;
        }

        .checkout-action {
            display: inline-block;
            background: #790f2d;
            color: #ffffff;
            text-decoration: none;
            padding: 13px 25px;
            border-radius: 7px;
            margin-top: 15px;
            font-weight: 600;
        }

        .checkout-action:hover {
            background: #57091f;
        }

        @media (max-width: 800px) {
            .checkout-layout {
                grid-template-columns: 1fr;
            }

            .order-summary {
                position: static;
            }
        }

        @media (max-width: 500px) {
            .checkout-page {
                padding: 30px 14px 50px;
            }

            .checkout-card,
            .order-summary,
            .success-card,
            .empty-card {
                padding: 20px;
            }

            .checkout-heading h1 {
                font-size: 28px;
            }
        }
    </style>
</head>

<body>

<header class="navbar">
    <div class="container nav-content">
        <a href="../index.php" class="logo">Global Mamas</a>

        <ul class="nav-links">
            <li><a href="../index.php">Home</a></li>
            <li><a href="../products/shop.php">Shop</a></li>
            <li><a href="../about.php">About</a></li>
            <li><a href="../contact.php">Contact</a></li>

            <?php if (isset($_SESSION['user_id'])): ?>
                <li>
                    <span>Welcome, <?= htmlspecialchars($_SESSION['user_name'] ?? 'Customer', ENT_QUOTES, 'UTF-8') ?></span>
                </li>
                <li><a href="../logout.php">Logout</a></li>
            <?php else: ?>
                <li><a href="../auth/login.php">Login</a></li>
                <li><a href="../auth/register.php">Register</a></li>
            <?php endif; ?>

            <li><a href="../cart/index.php" class="cart-link">My Cart</a></li>
        </ul>
    </div>
</header>

<main class="checkout-page">
    <div class="checkout-container">

        <a href="../cart/index.php" class="checkout-back">
            ← Back to Cart
        </a>

        <div class="checkout-heading">
            <h1>Checkout</h1>
            <p>Complete your delivery details and place your order.</p>
        </div>

        <?php if ($successOrder): ?>

            <div class="success-card">
                <h2>Thank you for your order!</h2>

                <p>Your order has been placed successfully.</p>

                <div class="success-details">
                    <p>
                        <strong>Order number:</strong>
                        #<?= (int) $successOrder['id'] ?>
                    </p>

                    <p>
                        <strong>Payment method:</strong>
                        <?= htmlspecialchars($successOrder['method'], ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <p>
                        <strong>Payment status:</strong>
                        <?= htmlspecialchars($successOrder['status'], ENT_QUOTES, 'UTF-8') ?>
                    </p>
                </div>

                <a href="../index.php" class="checkout-action">
                    Return to Homepage
                </a>
            </div>

        <?php elseif (empty($products)): ?>

            <div class="empty-card">
                <h2>Your cart is empty.</h2>

                <p>Please add products before proceeding to checkout.</p>

                <a href="../products/shop.php" class="checkout-action">
                    Shop Now
                </a>
            </div>

        <?php else: ?>

            <?php if ($error): ?>
                <div class="checkout-error">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="checkout-layout">

                <section class="checkout-card">
                    <h2>Delivery Information</h2>

                    <form method="POST" class="checkout-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <div class="form-group">
                            <label for="customer_name">Full Name *</label>
                            <input
                                type="text"
                                id="customer_name"
                                name="customer_name"
                                maxlength="100"
                                value="<?= htmlspecialchars($_POST['customer_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="customer_email">Email Address *</label>
                            <input
                                type="email"
                                id="customer_email"
                                name="customer_email"
                                maxlength="150"
                                value="<?= htmlspecialchars($_POST['customer_email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="customer_phone">Phone Number *</label>
                            <input
                                type="tel"
                                id="customer_phone"
                                name="customer_phone"
                                maxlength="30"
                                value="<?= htmlspecialchars($_POST['customer_phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="address_line">Delivery Address *</label>
                            <textarea
                                id="address_line"
                                name="address_line"
                                required
                            ><?= htmlspecialchars($_POST['address_line'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="city">City *</label>
                            <input
                                type="text"
                                id="city"
                                name="city"
                                value="<?= htmlspecialchars($_POST['city'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="region">Region</label>
                            <input
                                type="text"
                                id="region"
                                name="region"
                                value="<?= htmlspecialchars($_POST['region'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            >
                        </div>

                        <div class="form-group">
                            <label for="country">Country *</label>
                            <input
                                type="text"
                                id="country"
                                name="country"
                                value="<?= htmlspecialchars($_POST['country'] ?? 'Ghana', ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="payment-options">
                            <h2>Payment Method</h2>

                            <label class="payment-option">
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value="cod"
                                    <?= ($_POST['payment_method'] ?? 'cod') === 'cod' ? 'checked' : '' ?>
                                >

                                <span>
                                    <strong>Cash on Delivery</strong>
                                    <small>You will pay when your order is delivered.</small>
                                </span>
                            </label>

                            <label class="payment-option">
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value="paystack"
                                    <?= ($_POST['payment_method'] ?? '') === 'paystack' ? 'checked' : '' ?>
                                >

                                <span>
                                    <strong>Pay online with Paystack</strong>
                                    <small>Pay using the payment methods available on Paystack checkout.</small>
                                </span>
                            </label>
                        </div>

                        <button type="submit" class="checkout-submit">
                            Continue to Payment
                        </button>

                    </form>
                </section>

                <aside class="order-summary">
                    <h2>Order Summary</h2>

                    <?php foreach ($products as $product): ?>

                        <?php $quantity = (int) $_SESSION['cart'][$product['id']]; ?>

                        <div class="summary-item">
                            <span>
                                <?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>
                                × <?= $quantity ?>
                            </span>

                            <span>
                                GH₵ <?= number_format($product['price'] * $quantity, 2) ?>
                            </span>
                        </div>

                    <?php endforeach; ?>

                    <div class="summary-total">
                        <span>Total</span>
                        <span>GH₵ <?= number_format($total, 2) ?></span>
                    </div>
                </aside>

            </div>

        <?php endif; ?>

    </div>
</main>

<footer class="footer">
    <div class="container">
        <p>&copy; <?= date('Y') ?> Global Mamas. All rights reserved.</p>
        <p>Celebrating handmade products from Ghana.</p>
    </div>
</footer>

</body>
</html>