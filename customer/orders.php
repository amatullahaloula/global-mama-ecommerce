
<?php
require_once __DIR__ . '/../includes/customer_auth.php';
require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$userId = $_SESSION['user_id'];

// Get the logged-in customer's orders
$stmt = $pdo->prepare("
    SELECT
        o.id,
        o.total_amount,
        o.order_status,
        o.created_at,
        p.payment_method,
        p.payment_status
    FROM orders_final o
    LEFT JOIN payments_final p ON o.id = p.order_id
    WHERE o.user_id = ?
    ORDER BY o.created_at DESC
");

$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$statuses = [
    'pending' => 'Order received',
    'confirmed' => 'Order confirmed',
    'processing' => 'Preparing your order',
    'shipped' => 'Order shipped',
    'delivered' => 'Order delivered',
    'cancelled' => 'Order cancelled'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Orders - Global Mamas</title>

    <style>
        body {
            margin: 0;
            padding: 20px;
            background: #f7f7f4;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1000px;
            margin: 30px auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        h1, h2 {
            color: #283d32;
        }

        .back-link {
            background: #283d32;
            color: white;
            padding: 11px 16px;
            text-decoration: none;
            border-radius: 5px;
        }

        .order-card {
            background: white;
            padding: 22px;
            border-radius: 8px;
            margin: 25px 0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px solid #eee;
            padding-bottom: 12px;
        }

        .status {
            background: #e5eee7;
            color: #283d32;
            padding: 7px 12px;
            border-radius: 20px;
            text-transform: capitalize;
            font-weight: bold;
        }

        .order-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .order-info p {
            color: #555;
            line-height: 1.5;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        th {
            background: #f1f4f0;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 8px;
            margin-top: 25px;
        }

        .shop-link {
            display: inline-block;
            background: #283d32;
            color: white;
            text-decoration: none;
            padding: 12px 18px;
            border-radius: 5px;
            margin-top: 12px;
        }
    </style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>My Orders</h1>

        <a href="../index.php" class="back-link">
            Continue Shopping
        </a>

    </div>

    <?php if (empty($orders)): ?>

        <div class="empty">

            <h2>You have no orders yet.</h2>

            <p>Your purchases will appear here after you place an order.</p>

            <a href="../index.php" class="shop-link">
                Start Shopping
            </a>

        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <div class="order-card">

                <div class="order-header">

                    <div>
                        <h2>Order #<?= e($order['id']) ?></h2>

                        <p>
                            Placed on:
                            <?= e(date('d M Y', strtotime($order['created_at']))) ?>
                        </p>
                    </div>

                    <div>
                        <span class="status">
                            <?= e($statuses[$order['order_status']] ?? ucfirst($order['order_status'])) ?>
                        </span>
                    </div>

                </div>

                <div class="order-info">

                    <div>
                        <strong>Order Total</strong>

                        <p>
                            GH₵<?= number_format(
                                (float)$order['total_amount'],
                                2
                            ) ?>
                        </p>
                    </div>

                    <div>
                        <strong>Payment Method</strong>

                        <p>
                            <?= e($order['payment_method'] ?? 'Not recorded') ?>
                        </p>
                    </div>

                    <div>
                        <strong>Payment Status</strong>

                        <p>
                            <?= e($order['payment_status'] ?? 'Not recorded') ?>
                        </p>
                    </div>

                </div>

                <h3>Products Ordered</h3>

                <?php
                $itemStmt = $pdo->prepare("
                    SELECT product_name, quantity, unit_price
                    FROM order_items_final
                    WHERE order_id = ?
                ");

                $itemStmt->execute([$order['id']]);
                $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>

                <div class="table-wrapper">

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

                                    <td>
                                        GH₵<?= number_format(
                                            (float)$item['unit_price'],
                                            2
                                        ) ?>
                                    </td>

                                    <td>
                                        GH₵<?= number_format(
                                            (float)$item['quantity'] *
                                            (float)$item['unit_price'],
                                            2
                                        ) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
