<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

// Count products
$productCount = $pdo->query("
    SELECT COUNT(*) FROM products_final
")->fetchColumn();

// Count customers
$customerCount = $pdo->query("
    SELECT COUNT(*) FROM users_final WHERE role = 'customer'
")->fetchColumn();

// Count orders
$orderCount = $pdo->query("
    SELECT COUNT(*) FROM orders_final
")->fetchColumn();

// Count pending orders
$pendingCount = $pdo->query("
    SELECT COUNT(*) FROM orders_final WHERE order_status = 'pending'
")->fetchColumn();

// Calculate confirmed payments
$totalSales = $pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments_final
    WHERE payment_status = 'successful'
")->fetchColumn();

// Get latest orders
$orderQuery = $pdo->query("
    SELECT id, customer_name, customer_email,
           total_amount, order_status, created_at
    FROM orders_final
    ORDER BY created_at DESC
    LIMIT 10
");

$orders = $orderQuery->fetchAll();

function statusClass($status) {
    $status = strtolower($status);

    if ($status === 'completed' || $status === 'successful') {
        return 'status-success';
    }

    if ($status === 'pending') {
        return 'status-pending';
    }

    if ($status === 'cancelled' || $status === 'failed') {
        return 'status-danger';
    }

    return 'status-default';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>

<div class="admin-container">

    <header class="admin-header">
        <div>
            <h1>Admin Dashboard</h1>
            <p>
                Welcome back,
                <?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?>!
                Manage your Global Mamas store here.
            </p>
        </div>

        <a href="../logout.php" class="admin-link secondary">
            Logout
        </a>
    </header>

    <nav class="admin-nav">
        <a href="index.php" class="admin-link">Dashboard</a>
        <a href="products.php" class="admin-link">Manage Products</a>
        <a href="orders.php" class="admin-link">Manage Orders</a>
        <a href="customers.php" class="admin-link">Manage Customers</a>
        <a href="categories.php" class="admin-link">Manage Categories</a>
        <a href="reports.php" class="admin-link">Sales Reports</a>
        <a href="../index.php" class="admin-link secondary">Visit Website</a>
    </nav>

    <h2 class="dashboard-heading">Store Overview</h2>

    <div class="admin-stats">

        <div class="stat-card">
            <h3>Total Products</h3>
            <p><?= (int)$productCount ?></p>
        </div>

        <div class="stat-card">
            <h3>Total Customers</h3>
            <p><?= (int)$customerCount ?></p>
        </div>

        <div class="stat-card">
            <h3>Total Orders</h3>
            <p><?= (int)$orderCount ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Orders</h3>
            <p><?= (int)$pendingCount ?></p>
        </div>

        <div class="stat-card">
            <h3>Confirmed Sales</h3>
            <p>GH₵ <?= number_format((float)$totalSales, 2) ?></p>
        </div>

    </div>

    <h2 class="dashboard-heading">Latest Orders</h2>

    <section class="orders-section">
        <div class="table-wrapper">

            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Email</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($orders)): ?>

                    <tr>
                        <td colspan="6" class="empty-orders">
                            No orders found yet.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($orders as $order): ?>

                        <tr>
                            <td>#<?= (int)$order['id'] ?></td>

                            <td>
                                <?= htmlspecialchars($order['customer_name'] ?? '') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($order['customer_email'] ?? '') ?>
                            </td>

                            <td>
                                GH₵ <?= number_format((float)$order['total_amount'], 2) ?>
                            </td>

                            <td>
                                <span class="status <?= statusClass($order['order_status']) ?>">
                                    <?= htmlspecialchars($order['order_status']) ?>
                                </span>
                            </td>

                            <td>
                                <?= htmlspecialchars($order['created_at']) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </section>

</div>

</body>
</html>
