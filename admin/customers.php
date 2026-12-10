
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
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>

<div class="admin-container customers-page">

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
