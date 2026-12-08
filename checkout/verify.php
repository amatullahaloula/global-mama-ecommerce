
<?php
session_start();

require_once __DIR__ . '/../config/database.php';

$message = '';
$messageType = 'error';

function verifyPaystackTransaction($reference, $secretKey)
{
    $url = 'https://api.paystack.co/transaction/verify/' .
        rawurlencode($reference);

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false || $curlError !== '') {
        throw new Exception('Could not contact Paystack. Please try again.');
    }

    $result = json_decode($response, true);

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        !is_array($result) ||
        empty($result['status'])
    ) {
        throw new Exception('Paystack could not verify this payment.');
    }

    return $result;
}

$reference = trim($_GET['reference'] ?? $_GET['trxref'] ?? '');

if ($reference === '' || !preg_match('/^[A-Za-z0-9\-]+$/', $reference)) {

    $message = 'Invalid payment reference.';

} else {

    try {

        $configFile = __DIR__ . '/../config/paystack.php';

        if (!file_exists($configFile)) {
            throw new Exception('Payment configuration was not found.');
        }

        $paystackSettings = require $configFile;
        $secretKey = $paystackSettings['secret_key'] ?? '';

        if (
            !is_string($secretKey) ||
            strpos($secretKey, 'sk_test_') !== 0
        ) {
            throw new Exception('A valid Paystack test secret key is required.');
        }

        if (!function_exists('curl_init')) {
            throw new Exception('PHP cURL is not enabled.');
        }

        $stmt = $pdo->prepare("
            SELECT
                payments_final.id AS payment_id,
                payments_final.order_id,
                payments_final.payment_reference,
                payments_final.amount,
                payments_final.payment_status,
                orders_final.customer_email
            FROM payments_final
            INNER JOIN orders_final
                ON orders_final.id = payments_final.order_id
            WHERE payments_final.payment_reference = ?
            AND payments_final.payment_method = 'Paystack'
            LIMIT 1
        ");

        $stmt->execute([$reference]);
        $payment = $stmt->fetch();

        if (!$payment) {
            throw new Exception('We could not find this payment.');
        }

        $verification = verifyPaystackTransaction(
            $reference,
            $secretKey
        );

        $transaction = $verification['data'] ?? [];

        $expectedAmount = (int) round(
            (float) $payment['amount'] * 100
        );

        $actualAmount = (int) ($transaction['amount'] ?? 0);

        $verifiedEmail = strtolower(
            trim($transaction['customer']['email'] ?? '')
        );

        $expectedEmail = strtolower(
            trim($payment['customer_email'])
        );

        $detailsMatch =
            ($transaction['reference'] ?? '') === $reference &&
            ($transaction['currency'] ?? '') === 'GHS' &&
            $actualAmount === $expectedAmount &&
            $verifiedEmail === $expectedEmail;

        if (($transaction['status'] ?? '') !== 'success') {

            $stmt = $pdo->prepare("
                UPDATE payments_final
                SET payment_status = 'failed'
                WHERE id = ?
                AND payment_status = 'pending'
            ");

            $stmt->execute([$payment['payment_id']]);

            $message = 'Your payment was not completed. Your cart has not been cleared. You can return and try again.';

        } elseif (!$detailsMatch) {

            error_log(
                'Paystack verification mismatch for reference: ' .
                $reference
            );

            $message = 'We could not confirm the payment details. Please contact the store for assistance.';

        } else {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT
                    payments_final.id AS payment_id,
                    payments_final.order_id,
                    payments_final.payment_status,
                    payments_final.amount
                FROM payments_final
                WHERE payments_final.payment_reference = ?
                FOR UPDATE
            ");

            $stmt->execute([$reference]);
            $lockedPayment = $stmt->fetch();

            if (!$lockedPayment) {
                throw new Exception('Payment record could not be found.');
            }

            $orderId = (int) $lockedPayment['order_id'];

            if ($lockedPayment['payment_status'] === 'successful') {

                $pdo->commit();

                $_SESSION['cart'] = [];

                $_SESSION['order_success'] = [
                    'id' => $orderId,
                    'method' => 'Paystack',
                    'status' => 'Successful'
                ];

                header('Location: index.php');
                exit;
            }

            if ($lockedPayment['payment_status'] !== 'pending') {
                throw new Exception('This payment has already been processed.');
            }

            $itemStmt = $pdo->prepare("
                SELECT product_id, product_name, quantity
                FROM order_items_final
                WHERE order_id = ?
            ");

            $itemStmt->execute([$orderId]);
            $orderItems = $itemStmt->fetchAll();

            if (empty($orderItems)) {
                throw new Exception('No order items were found.');
            }

            $productStmt = $pdo->prepare("
                SELECT id, stock_quantity, status
                FROM products_final
                WHERE id = ?
                FOR UPDATE
            ");

            $stockProblem = false;

            foreach ($orderItems as $item) {

                $productStmt->execute([$item['product_id']]);
                $product = $productStmt->fetch();

                if (
                    !$product ||
                    $product['status'] !== 'active' ||
                    (int) $product['stock_quantity'] < (int) $item['quantity']
                ) {
                    $stockProblem = true;
                    break;
                }
            }

            if ($stockProblem) {

                $stmt = $pdo->prepare("
                    UPDATE payments_final
                    SET payment_status = 'successful'
                    WHERE id = ?
                ");

                $stmt->execute([$lockedPayment['payment_id']]);

                $stmt = $pdo->prepare("
                    UPDATE orders_final
                    SET order_status = 'stock_issue'
                    WHERE id = ?
                ");

                $stmt->execute([$orderId]);

                $pdo->commit();

                $_SESSION['cart'] = [];

                $message = 'Your payment was received, but one or more products need stock review. Please contact the store before delivery.';

                $messageType = 'warning';

            } else {

                $stockUpdate = $pdo->prepare("
                    UPDATE products_final
                    SET stock_quantity = stock_quantity - ?
                    WHERE id = ?
                    AND stock_quantity >= ?
                ");

                foreach ($orderItems as $item) {

                    $quantity = (int) $item['quantity'];

                    $stockUpdate->execute([
                        $quantity,
                        $item['product_id'],
                        $quantity
                    ]);

                    if ($stockUpdate->rowCount() !== 1) {
                        throw new Exception(
                            'Stock update failed. Please contact the store.'
                        );
                    }
                }

                $stmt = $pdo->prepare("
                    UPDATE payments_final
                    SET payment_status = 'successful'
                    WHERE id = ?
                ");

                $stmt->execute([$lockedPayment['payment_id']]);

                $stmt = $pdo->prepare("
                    UPDATE orders_final
                    SET order_status = 'processing'
                    WHERE id = ?
                ");

                $stmt->execute([$orderId]);

                $pdo->commit();

                $_SESSION['cart'] = [];

                $_SESSION['order_success'] = [
                    'id' => $orderId,
                    'method' => 'Paystack',
                    'status' => 'Successful'
                ];

                header('Location: index.php');
                exit;
            }
        }

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Paystack verification database error: ' . $e->getMessage());

        $message = 'We could not complete payment verification. Please try again or contact the store.';

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('Paystack verification error: ' . $e->getMessage());

        $message = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Payment Verification | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .verification-page {
            background: #fffaf3;
            min-height: 75vh;
            padding: 65px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .verification-card {
            width: 100%;
            max-width: 620px;
            background: #ffffff;
            padding: 40px 30px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 4px 18px rgba(41, 35, 31, 0.08);
        }

        .verification-card h1 {
            color: #790f2d;
            font-size: 30px;
            margin-bottom: 20px;
        }

        .verification-icon {
            width: 65px;
            height: 65px;
            border-radius: 50%;
            margin: 0 auto 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            font-weight: bold;
        }

        .verification-icon.error {
            background: #fff0f0;
            color: #a32020;
        }

        .verification-icon.warning {
            background: #fff5df;
            color: #9a6810;
        }

        .verification-card p {
            color: #625951;
            line-height: 1.7;
            margin-bottom: 22px;
        }

        .verification-actions {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 25px;
        }

        .verification-button {
            display: inline-block;
            padding: 13px 22px;
            background: #790f2d;
            color: #ffffff;
            text-decoration: none;
            border-radius: 7px;
            font-weight: 600;
        }

        .verification-button:hover {
            background: #57091f;
        }

        .verification-button.secondary {
            background: #e0a52f;
            color: #29231f;
        }

        .verification-button.secondary:hover {
            background: #c58d1e;
        }

        @media (max-width: 500px) {
            .verification-card {
                padding: 30px 20px;
            }

            .verification-card h1 {
                font-size: 25px;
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

<main class="verification-page">

    <div class="verification-card">

        <div class="verification-icon <?= $messageType === 'warning' ? 'warning' : 'error' ?>">
            <?= $messageType === 'warning' ? '!' : '!' ?>
        </div>

        <h1>
            <?= $messageType === 'warning' ? 'Payment Received' : 'Payment Verification' ?>
        </h1>

        <p>
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </p>

        <div class="verification-actions">

            <a href="index.php" class="verification-button">
                Return to Checkout
            </a>

            <a href="../index.php" class="verification-button secondary">
                Return to Homepage
            </a>

        </div>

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
