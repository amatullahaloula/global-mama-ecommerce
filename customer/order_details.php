
<?php
require_once __DIR__ . '/../includes/customer_auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = $_SESSION['user_id'];
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId) {
    die("Invalid order number.");
}

// Get the order and its delivery address
$stmt = $pdo->prepare("
    SELECT
        o.id,
        o.total_amount,
        o.order_status,
        o.created_at,
        o.customer_name,
        o.customer_email,
        o.customer_phone,
        a.address_line,
        a.city,
        a.region,
        a.country
    FROM orders_final o
    LEFT JOIN addresses_final a ON o.address_id = a.id
    WHERE o.id = ? AND o.user_id = ?
");

$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

// Make sure the order belongs to this customer
if (!$order) {
    die("Order not found.");
}

// Get products in this order
$stmt = $pdo->prepare("
    SELECT product_name, quantity, unit_price
    FROM order_items_final
    WHERE order_id = ?
");
$stmt->execute([$orderId]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get payment information
$stmt = $pdo->prepare("
    SELECT payment_method, payment_status, payment_reference
    FROM payments_final
    WHERE order_id = ?
    ORDER BY id DESC
    LIMIT 1
");
$stmt->execute([$orderId]);
$payment = $stmt->fetch(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Details - Global Mamas</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f7f7f7;
            color: #333;
            margin: 0;
            padding: 30px 15px;
        }

        .container {
            max-width: 850px;
            margin: 20px auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }

        h1, h2 {
            color: #333;
        }

        .section {
            margin-top: 30px;
        }

        .info {
            background: #f8f5f1;
            padding: 15px;
            border-radius: 6px;
            line-height: 1.8;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 13px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        th {
            background: #f1ece6;
        }

        .total {
            text-align: right;
            font-size: 19px;
            font-weight: bold;
            margin-top: 20px;
        }

        .back {
            display: inline-block;
            margin-top: 25px;
            color: #8b4513;
            text-decoration: none;
            font-weight: bold;
        }

        @media (max-width: 600px) {
            .container {
                padding: 18px;
            }

            th, td {
                padding: 9px 5px;
                font-size: 13px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Order Details</h1>

    <div class="info">
        <strong>Order Number:</strong> #<?= e($order['id']) ?><br>
        <strong>Order Date:</strong>
        <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?><br>
        <strong>Order Status:</strong>
        <?= e(ucfirst($order['order_status'])) ?>
    </div>

    <div class="section">
        <h2>Products Ordered</h2>

        <?php if (count($items) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Quantity</th>
                        <th>Unit Price</th>
                        <th>Subtotal</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= e($item['product_name']) ?></td>
                            <td><?= e($item['quantity']) ?></td>
                            <td>GH₵<?= number_format((float)$item['unit_price'], 2) ?></td>
                            <td>
                                GH₵<?= number_format(
                                    (float)$item['unit_price'] * (int)$item['quantity'],
                                    2
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p>No products were found for this order.</p>
        <?php endif; ?>

        <p class="total">
            Total: GH₵<?= number_format((float)$order['total_amount'], 2) ?>
        </p>
    </div>

    <div class="section">
        <h2>Delivery Information</h2>

        <div class="info">
            <strong>Customer:</strong> <?= e($order['customer_name']) ?><br>
            <strong>Email:</strong> <?= e($order['customer_email']) ?><br>
            <strong>Phone:</strong> <?= e($order['customer_phone']) ?><br>
            <strong>Address:</strong> <?= e($order['address_line']) ?><br>
            <strong>City:</strong> <?= e($order['city']) ?><br>
            <strong>Region:</strong> <?= e($order['region']) ?><br>
            <strong>Country:</strong> <?= e($order['country']) ?>
        </div>
    </div>

    <div class="section">
        <h2>Payment Information</h2>

        <div class="info">
            <?php if ($payment): ?>
                <strong>Payment Method:</strong>
                <?= e($payment['payment_method']) ?><br>

                <strong>Payment Status:</strong>
                <?= e(ucfirst($payment['payment_status'])) ?><br>

                <?php if (!empty($payment['payment_reference'])): ?>
                    <strong>Payment Reference:</strong>
                    <?= e($payment['payment_reference']) ?>
                <?php endif; ?>
            <?php else: ?>
                Payment information is not available.
            <?php endif; ?>
        </div>
    </div>

    <a href="orders.php" class="back">← Back to My Orders</a>

</div>

</body>
</html>
