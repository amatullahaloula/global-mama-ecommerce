
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

// Safe output helper
function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Order statistics
$orderStats = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        SUM(order_status = 'pending') AS pending_orders,
        SUM(order_status = 'delivered') AS delivered_orders,
        SUM(order_status = 'cancelled') AS cancelled_orders
    FROM orders_final
")->fetch(PDO::FETCH_ASSOC);

// Revenue from successful payments only
$revenue = $pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments_final
    WHERE payment_status = 'successful'
")->fetchColumn();

// Monthly revenue
$monthlySales = $pdo->query("
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') AS sales_month,
        SUM(amount) AS monthly_revenue
    FROM payments_final
    WHERE payment_status = 'successful'
      AND created_at >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY sales_month ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Recent payments
$recentPayments = $pdo->query("
    SELECT
        p.id,
        p.order_id,
        p.amount,
        p.payment_method,
        p.payment_status,
        p.created_at,
        o.customer_name
    FROM payments_final p
    LEFT JOIN orders_final o ON p.order_id = o.id
    ORDER BY p.created_at DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// Prepare chart values
$chartLabels = [];
$chartValues = [];

foreach ($monthlySales as $sale) {
    $chartLabels[] = date(
        'M Y',
        strtotime($sale['sales_month'] . '-01')
    );

    $chartValues[] = (float)$sale['monthly_revenue'];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Reports | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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

        .section-heading {
            color: var(--dark);
            margin: 28px 0 18px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: var(--white);
            padding: 24px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border-bottom: 4px solid var(--secondary);
        }

        .stat-card h3 {
            color: #777;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .stat-card p {
            color: var(--primary);
            font-size: 27px;
            font-weight: bold;
            margin: 0;
        }

        .report-card {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            margin-bottom: 25px;
            box-shadow: var(--shadow);
        }

        .report-card h2 {
            color: var(--primary);
            margin-bottom: 20px;
        }

        .chart-container {
            position: relative;
            height: 340px;
            width: 100%;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .report-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        .report-table th,
        .report-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        .report-table th {
            background: var(--primary);
            color: white;
        }

        .report-table tbody tr:hover {
            background: var(--light);
        }

        .payment-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .payment-status.successful {
            background: #e1f4e7;
            color: #277a45;
        }

        .payment-status.pending {
            background: #fff2d6;
            color: #9a6500;
        }

        .payment-status.failed {
            background: #fde5e5;
            color: #b33a3a;
        }

        .payment-status.refunded {
            background: #e0e9ff;
            color: #315a9a;
        }

        .empty-message {
            text-align: center;
            padding: 25px;
            color: #777;
        }

        @media (max-width: 600px) {
            .admin-container {
                padding: 12px;
                margin: 15px auto;
            }

            .page-header,
            .report-card {
                padding: 18px;
            }

            .admin-nav {
                flex-direction: column;
            }

            .admin-nav a {
                text-align: center;
            }

            .chart-container {
                height: 280px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <header class="page-header">
        <h1>Sales Reports</h1>
        <p>Monitor store performance, orders, payments and revenue.</p>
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

    <h2 class="section-heading">Store Performance</h2>

    <div class="stats">

        <div class="stat-card">
            <h3>Total Orders</h3>
            <p><?= (int)($orderStats['total_orders'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending Orders</h3>
            <p><?= (int)($orderStats['pending_orders'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Delivered Orders</h3>
            <p><?= (int)($orderStats['delivered_orders'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Cancelled Orders</h3>
            <p><?= (int)($orderStats['cancelled_orders'] ?? 0) ?></p>
        </div>

        <div class="stat-card">
            <h3>Confirmed Revenue</h3>
            <p>GH₵<?= number_format((float)$revenue, 2) ?></p>
        </div>

    </div>

    <h2 class="section-heading">Revenue Analysis</h2>

    <section class="report-card">

        <h2>Monthly Revenue</h2>

        <?php if (empty($monthlySales)): ?>

            <div class="empty-message">
                No successful payments recorded yet.
            </div>

        <?php else: ?>

            <div class="chart-container">
                <canvas id="salesChart"></canvas>
            </div>

        <?php endif; ?>

    </section>

    <section class="report-card">

        <h2>Recent Transactions</h2>

        <div class="table-wrapper">

            <table class="report-table">

                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Order Number</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Payment Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($recentPayments)): ?>

                        <tr>
                            <td colspan="7" class="empty-message">
                                No transactions recorded yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($recentPayments as $payment): ?>

                            <tr>
                                <td><?= e($payment['id']) ?></td>

                                <td>#<?= e($payment['order_id']) ?></td>

                                <td>
                                    <?= e($payment['customer_name'] ?? 'Guest') ?>
                                </td>

                                <td>
                                    GH₵<?= number_format((float)$payment['amount'], 2) ?>
                                </td>

                                <td>
                                    <?= e($payment['payment_method'] ?? 'Not recorded') ?>
                                </td>

                                <td>
                                    <span class="payment-status <?= e($payment['payment_status']) ?>">
                                        <?= e($payment['payment_status']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= e(date('d M Y', strtotime($payment['created_at']))) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

<?php if (!empty($monthlySales)): ?>

<script>
const labels = <?= json_encode($chartLabels) ?>;
const values = <?= json_encode($chartValues) ?>;

new Chart(document.getElementById('salesChart'), {
    type: 'bar',

    data: {
        labels: labels,

        datasets: [{
            label: 'Monthly Revenue (GH₵)',
            data: values,
            backgroundColor: '#790f2d',
            borderColor: '#57091f',
            borderWidth: 1,
            borderRadius: 6
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: true
            }
        },

        scales: {
            y: {
                beginAtZero: true,
                title: {
                    display: true,
                    text: 'Revenue (GH₵)'
                }
            },

            x: {
                title: {
                    display: true,
                    text: 'Month'
                }
            }
        }
    }
});
</script>

<?php endif; ?>

</body>
</html>
