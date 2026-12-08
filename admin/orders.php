
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$statuses = [
    'pending',
    'confirmed',
    'processing',
    'shipped',
    'delivered',
    'cancelled'
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Helper function for safe output
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Update order status
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $error = 'Invalid request. Please try again.';

    } else {

        $orderId = filter_var(
            $_POST['order_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $newStatus = strtolower(trim($_POST['order_status'] ?? ''));

        if (!$orderId || !in_array($newStatus, $statuses, true)) {

            $error = 'Invalid order information.';

        } else {

            try {

                // Check whether the order exists
                $checkStmt = $pdo->prepare(
                    "SELECT id FROM orders_final WHERE id = ?"
                );

                $checkStmt->execute([$orderId]);

                if (!$checkStmt->fetch()) {

                    $error = 'The selected order does not exist.';

                } else {

                    // Update the order status
                    $stmt = $pdo->prepare(
                        "UPDATE orders_final SET order_status = ?
                         WHERE id = ?"
                    );

                    $stmt->execute([$newStatus, $orderId]);

                    $message = 'Order status updated successfully.';

                    // Generate a new CSRF token
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }

            } catch (PDOException $e) {

                $error = 'Could not update the order. Please try again.';
            }
        }
    }
}

// Get all orders
$stmt = $pdo->query("
    SELECT
        o.id,
        o.customer_name,
        o.customer_email,
        o.customer_phone,
        o.total_amount,
        o.order_status,
        o.created_at,
        a.address_line,
        a.city,
        a.region,
        a.country,
        p.payment_method,
        p.payment_status
    FROM orders_final o
    LEFT JOIN addresses_final a ON o.address_id = a.id
    LEFT JOIN payments_final p ON o.id = p.order_id
    ORDER BY o.created_at DESC
");

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Orders | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background: var(--light);
        }

        .admin-container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 20px;
        }

        .page-header {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border-left: 5px solid var(--primary);
        }

        .page-header h1 {
            color: var(--primary);
            margin-bottom: 8px;
        }

        .page-header p {
            color: #777;
        }

        .admin-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 20px 0 30px;
        }

        .admin-nav a {
            display: inline-block;
            padding: 11px 17px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-weight: 600;
            transition: 0.3s;
        }

        .admin-nav a:hover {
            background: var(--primary-dark);
        }

        .admin-nav .gold-link {
            background: var(--secondary);
            color: var(--dark);
        }

        .admin-nav .gold-link:hover {
            background: #c58d20;
        }

        .notice {
            padding: 14px 18px;
            border-radius: 7px;
            margin: 18px 0;
        }

        .success {
            background: #e1f4e7;
            color: #277a45;
        }

        .error {
            background: #fde5e5;
            color: #b33a3a;
        }

        .orders-heading {
            color: var(--dark);
            margin: 25px 0 18px;
        }

        .order-card {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            margin-bottom: 22px;
            box-shadow: var(--shadow);
        }

        .order-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 17px;
            margin-bottom: 20px;
        }

        .order-top h3 {
            margin: 0 0 7px;
            color: var(--primary);
        }

        .order-top p {
            margin: 0;
            color: #777;
            font-size: 14px;
        }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 22px;
            margin-bottom: 22px;
        }

        .details-grid h4 {
            color: var(--primary);
            margin-bottom: 10px;
        }

        .details-grid p {
            margin: 7px 0;
            color: #555;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status.pending {
            background: #fff2d6;
            color: #9a6500;
        }

        .status.confirmed {
            background: #e0e9ff;
            color: #315a9a;
        }

        .status.processing {
            background: #eee5ff;
            color: #6840a0;
        }

        .status.shipped {
            background: #dff2f3;
            color: #17666a;
        }

        .status.delivered {
            background: #e1f4e7;
            color: #277a45;
        }

        .status.cancelled {
            background: #fde5e5;
            color: #b33a3a;
        }

        .order-items-heading {
            color: var(--primary);
            margin: 20px 0 12px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .order-items {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
        }

        .order-items th,
        .order-items td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        .order-items th {
            background: var(--primary);
            color: white;
        }

        .order-items tbody tr:hover {
            background: var(--light);
        }

        .update-form {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            margin-top: 22px;
            padding-top: 18px;
            border-top: 1px solid var(--border);
        }

        .update-form label {
            font-weight: 600;
            color: var(--dark);
        }

        .update-form select {
            padding: 11px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: white;
        }

        .update-form button {
            background: var(--primary);
            color: white;
            border: none;
            padding: 11px 18px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
        }

        .update-form button:hover {
            background: var(--primary-dark);
        }

        .empty-message {
            background: var(--white);
            padding: 40px 20px;
            text-align: center;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .empty-message h3 {
            color: var(--primary);
        }

        .empty-message p {
            color: #777;
        }

        @media (max-width: 600px) {
            .admin-container {
                padding: 12px;
                margin: 15px auto;
            }

            .page-header,
            .order-card {
                padding: 18px;
            }

            .admin-nav {
                flex-direction: column;
            }

            .admin-nav a {
                text-align: center;
            }

            .update-form {
                align-items: stretch;
                flex-direction: column;
            }

            .update-form select,
            .update-form button {
                width: 100%;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <header class="page-header">
        <h1>Manage Orders</h1>
        <p>View customer orders, check payments and update delivery progress.</p>
    </header>

    <nav class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="products.php">Manage Products</a>
        <a href="orders.php">Manage Orders</a>
        <a href="customers.php">Manage Customers</a>
        <a href="categories.php">Manage Categories</a>
        <a href="reports.php">Sales Reports</a>
        <a href="../index.php" class="gold-link">Visit Website</a>
        <a href="../logout.php" class="gold-link">Logout</a>
    </nav>

    <?php if ($message): ?>
        <div class="notice success">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <h2 class="orders-heading">
        Customer Orders (<?= count($orders) ?>)
    </h2>

    <?php if (empty($orders)): ?>

        <div class="empty-message">
            <h3>No orders yet</h3>
            <p>Customer orders will appear here.</p>
        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <section class="order-card">

                <div class="order-top">
                    <div>
                        <h3>Order #<?= e($order['id']) ?></h3>
                        <p>
                            Date:
                            <?= e(date('d M Y, h:i A', strtotime($order['created_at']))) ?>
                        </p>
                    </div>

                    <div>
                        <span class="status <?= e($order['order_status']) ?>">
                            <?= e($order['order_status']) ?>
                        </span>
                    </div>
                </div>

                <div class="details-grid">

                    <div>
                        <h4>Customer Information</h4>

                        <p><strong>Name:</strong>
                            <?= e($order['customer_name']) ?>
                        </p>

                        <p><strong>Email:</strong>
                            <?= e($order['customer_email']) ?>
                        </p>

                        <p><strong>Phone:</strong>
                            <?= e($order['customer_phone']) ?>
                        </p>
                    </div>

                    <div>
                        <h4>Delivery Address</h4>

                        <p>
                            <?= e($order['address_line']) ?><br>
                            <?= e($order['city']) ?>,
                            <?= e($order['region']) ?><br>
                            <?= e($order['country']) ?>
                        </p>
                    </div>

                    <div>
                        <h4>Payment Information</h4>

                        <p>
                            <strong>Method:</strong>
                            <?= e($order['payment_method'] ?? 'Not recorded') ?>
                        </p>

                        <p>
                            <strong>Payment Status:</strong>
                            <?= e($order['payment_status'] ?? 'Not recorded') ?>
                        </p>

                        <p>
                            <strong>Order Total:</strong>
                            GH₵<?= number_format((float)$order['total_amount'], 2) ?>
                        </p>
                    </div>

                </div>

                <?php
                $itemStmt = $pdo->prepare("
                    SELECT product_name, quantity, unit_price
                    FROM order_items_final
                    WHERE order_id = ?
                ");

                $itemStmt->execute([$order['id']]);
                $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                ?>

                <h4 class="order-items-heading">Ordered Products</h4>

                <div class="table-wrapper">
                    <table class="order-items">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Unit Price</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="4">No order items found.</td>
                                </tr>
                            <?php else: ?>

                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td><?= e($item['product_name']) ?></td>
                                        <td><?= e($item['quantity']) ?></td>
                                        <td>
                                            GH₵<?= number_format((float)$item['unit_price'], 2) ?>
                                        </td>
                                        <td>
                                            GH₵<?= number_format(
                                                (float)$item['quantity'] * (float)$item['unit_price'],
                                                2
                                            ) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>

                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST" class="update-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <input
                        type="hidden"
                        name="order_id"
                        value="<?= e($order['id']) ?>"
                    >

                    <label for="status-<?= e($order['id']) ?>">
                        Update Order Status:
                    </label>

                    <select
                        name="order_status"
                        id="status-<?= e($order['id']) ?>"
                        required
                    >
                        <?php foreach ($statuses as $status): ?>
                            <option
                                value="<?= e($status) ?>"
                                <?= $order['order_status'] === $status ? 'selected' : '' ?>
                            >
                                <?= ucfirst($status) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit">Update Status</button>

                </form>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
