
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Order statistics
|--------------------------------------------------------------------------
*/

$orderStats = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        SUM(order_status = 'pending') AS pending_orders,
        SUM(order_status = 'delivered') AS delivered_orders,
        SUM(order_status = 'cancelled') AS cancelled_orders
    FROM orders_final
")->fetch(PDO::FETCH_ASSOC) ?: [];

$totalOrders = (int)($orderStats['total_orders'] ?? 0);
$pendingOrders = (int)($orderStats['pending_orders'] ?? 0);
$deliveredOrders = (int)($orderStats['delivered_orders'] ?? 0);
$cancelledOrders = (int)($orderStats['cancelled_orders'] ?? 0);

/*
|--------------------------------------------------------------------------
| Revenue from successful payments
|--------------------------------------------------------------------------
*/

$revenue = (float)$pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM payments_final
    WHERE payment_status = 'successful'
")->fetchColumn();

/*
|--------------------------------------------------------------------------
| Monthly revenue
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Recent payment transactions
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Prepare chart data
|--------------------------------------------------------------------------
*/

$chartLabels = [];
$chartValues = [];

foreach ($monthlySales as $sale) {
    $timestamp = strtotime($sale['sales_month'] . '-01');

    $chartLabels[] = date('M Y', $timestamp);
    $chartValues[] = (float)$sale['monthly_revenue'];
}

// Safely encode chart values for use inside JavaScript.
$jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;

$chartLabelsJson = json_encode($chartLabels, $jsonFlags);
$chartValuesJson = json_encode($chartValues, $jsonFlags);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Reports | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/admin.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>

<div class="admin-container reports-page">

    <!-- Page heading -->
    <header class="reports-header">
        <h1>Sales Reports</h1>
        <p>Monitor store performance, orders, payments and revenue.</p>
    </header>

    <!-- Admin navigation -->
    <nav class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="products.php">Manage Products</a>
        <a href="orders.php">Manage Orders</a>
        <a href="customers.php">Manage Customers</a>
        <a href="categories.php">Manage Categories</a>
        <a href="reports.php" class="active">Sales Reports</a>
        <a href="../index.php" class="gold-link">Visit Website</a>
        <a href="../logout.php" class="gold-link">Logout</a>
    </nav>

    <!-- Store statistics -->
    <section class="reports-section">

        <h2 class="section-heading">Store Performance</h2>

        <div class="stats">

            <article class="stat-card">
                <h3>Total Orders</h3>
                <p><?= $totalOrders ?></p>
            </article>

            <article class="stat-card">
                <h3>Pending Orders</h3>
                <p><?= $pendingOrders ?></p>
            </article>

            <article class="stat-card">
                <h3>Delivered Orders</h3>
                <p><?= $deliveredOrders ?></p>
            </article>

            <article class="stat-card">
                <h3>Cancelled Orders</h3>
                <p><?= $cancelledOrders ?></p>
            </article>

            <article class="stat-card">
                <h3>Confirmed Revenue</h3>
                <p>GH₵<?= number_format($revenue, 2) ?></p>
            </article>

        </div>

    </section>

    <!-- Revenue chart -->
    <section class="reports-section">

        <h2 class="section-heading">Revenue Analysis</h2>

        <div class="report-card">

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

        </div>

    </section>

    <!-- Recent payment transactions -->
    <section class="reports-section">

        <div class="report-card">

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

                                <?php
                                $paymentStatus = strtolower(
                                    (string)($payment['payment_status'] ?? '')
                                );
                                ?>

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
                                        <span class="payment-status <?= e($paymentStatus) ?>">
                                            <?= e($paymentStatus) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= !empty($payment['created_at'])
                                            ? e(date('d M Y', strtotime($payment['created_at'])))
                                            : 'Not available' ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </section>

</div>

<!-- Monthly revenue chart -->
<?php if (!empty($monthlySales)): ?>

<script>
const labels = <?= $chartLabelsJson ?>;
const values = <?= $chartValuesJson ?>;

const chartCanvas = document.getElementById('salesChart');

new Chart(chartCanvas, {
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
