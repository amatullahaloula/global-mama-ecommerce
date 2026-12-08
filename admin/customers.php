
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$stmt = $pdo->query("
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.phone,
        u.created_at,
        (
            SELECT COUNT(*)
            FROM orders_final o
            WHERE o.user_id = u.id
        ) AS total_orders,
        (
            SELECT COALESCE(SUM(o.total_amount), 0)
            FROM orders_final o
            WHERE o.user_id = u.id
              AND o.order_status != 'cancelled'
        ) AS order_value
    FROM users_final u
    WHERE u.role = 'customer'
    ORDER BY u.created_at DESC
");

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers - Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background: #fffaf3;
            color: #29231f;
        }

        .admin-container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .admin-header h1 {
            color: #790f2d;
            margin: 0;
        }

        .admin-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 25px;
        }

        .admin-nav a {
            display: inline-block;
            padding: 10px 14px;
            background: #fff;
            color: #790f2d;
            border: 1px solid #eadbd5;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
        }

        .admin-nav a:hover,
        .admin-nav a.active {
            background: #790f2d;
            color: #fff;
        }

        .summary-card,
        .table-card {
            background: #fff;
            border: 1px solid #eadbd5;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 22px;
            box-shadow: 0 8px 25px rgba(41, 35, 31, 0.07);
        }

        .summary-card {
            border-left: 5px solid #e0a52f;
        }

        .summary-card h2 {
            color: #790f2d;
            font-size: 30px;
            margin: 0 0 5px;
        }

        .summary-card p {
            margin: 0;
            color: #6b625d;
        }

        .table-card h2 {
            color: #790f2d;
            margin-top: 0;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 850px;
            border-collapse: collapse;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eadbd5;
        }

        th {
            background: #790f2d;
            color: #fff;
            white-space: nowrap;
        }

        tbody tr:hover {
            background: #fffaf3;
        }

        .customer-name {
            font-weight: 600;
            color: #29231f;
        }

        .order-value {
            font-weight: 600;
            color: #790f2d;
            white-space: nowrap;
        }

        .empty {
            text-align: center;
            padding: 35px 15px;
            color: #6b625d;
        }

        @media (max-width: 600px) {
            .admin-container {
                margin-top: 20px;
                padding: 0 12px;
            }

            .summary-card,
            .table-card {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <div class="admin-header">
        <h1>Customer Management</h1>
        <a href="index.php" class="btn">Back to Dashboard</a>
    </div>

    <nav class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="products.php">Products</a>
        <a href="orders.php">Orders</a>
        <a href="customers.php" class="active">Customers</a>
        <a href="categories.php">Categories</a>
        <a href="reports.php">Reports</a>
        <a href="../index.php">Visit Website</a>
        <a href="../logout.php">Logout</a>
    </nav>

    <div class="summary-card">
        <h2><?= count($customers) ?></h2>
        <p>Registered Customers</p>
    </div>

    <div class="table-card">
        <h2>Customer List</h2>

        <?php if (empty($customers)): ?>

            <div class="empty">
                No registered customers found.
            </div>

        <?php else: ?>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Orders</th>
                            <th>Order Value</th>
                            <th>Registration Date</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($customers as $customer): ?>
                            <tr>
                                <td><?= e($customer['id']) ?></td>

                                <td class="customer-name">
                                    <?= e($customer['full_name']) ?>
                                </td>

                                <td><?= e($customer['email']) ?></td>

                                <td>
                                    <?= e($customer['phone'] ?: 'Not provided') ?>
                                </td>

                                <td><?= e($customer['total_orders']) ?></td>

                                <td class="order-value">
                                    GH₵<?= number_format(
                                        (float)$customer['order_value'],
                                        2
                                    ) ?>
                                </td>

                                <td>
                                    <?= !empty($customer['created_at'])
                                        ? e(date('d M Y', strtotime($customer['created_at'])))
                                        : 'Not available' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>

</div>

</body>
</html>
