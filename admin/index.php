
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

    <style>
        body {
            background: var(--light);
        }

        .admin-container {
            max-width: 1250px;
            margin: 40px auto;
            padding: 20px;
        }

        .admin-header {
            background: var(--white);
            padding: 28px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            border-left: 5px solid var(--primary);
        }

        .admin-header h1 {
            color: var(--primary);
            margin-bottom: 8px;
        }

        .admin-header p {
            color: #777;
        }

        .admin-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin: 25px 0 35px;
        }

        .admin-link {
            display: inline-block;
            padding: 11px 18px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-weight: 600;
            transition: 0.3s;
        }

        .admin-link:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }

        .admin-link.secondary {
            background: var(--secondary);
            color: var(--dark);
        }

        .admin-link.secondary:hover {
            background: #c58d20;
        }

        .dashboard-heading {
            color: var(--dark);
            margin: 30px 0 18px;
            font-size: 24px;
        }

        .admin-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border-bottom: 4px solid var(--secondary);
            transition: 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-4px);
        }

        .stat-card h3 {
            color: #777;
            font-size: 15px;
            margin-bottom: 14px;
        }

        .stat-card p {
            color: var(--primary);
            font-size: 28px;
            font-weight: bold;
        }

        .orders-section {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-top: 20px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .admin-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            min-width: 750px;
        }

        .admin-table th,
        .admin-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        .admin-table th {
            background: var(--primary);
            color: white;
        }

        .admin-table tbody tr:hover {
            background: var(--light);
        }

        .status {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-success {
            background: #e1f4e7;
            color: #277a45;
        }

        .status-pending {
            background: #fff2d6;
            color: #9a6500;
        }

        .status-danger {
            background: #fde5e5;
            color: #b33a3a;
        }

        .status-default {
            background: #eee;
            color: #555;
        }

        .empty-orders {
            text-align: center;
            padding: 30px;
            color: #777;
        }

        @media (max-width: 600px) {
            .admin-container {
                margin: 15px auto;
                padding: 12px;
            }

            .admin-header {
                padding: 20px;
            }

            .admin-header h1 {
                font-size: 24px;
            }

            .admin-nav {
                flex-direction: column;
            }

            .admin-link {
                text-align: center;
            }

            .orders-section {
                padding: 15px;
            }
        }
    </style>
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
