
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';
$editCategory = null;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Invalid request. Please try again.';
    } else {

        $action = $_POST['action'] ?? '';

        if ($action === 'add' || $action === 'update') {

            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');

            if ($name === '') {
                $error = 'Category name is required.';
            } else {

                try {

                    if ($action === 'add') {

                        $stmt = $pdo->prepare("
                            INSERT INTO categories_final (name, description)
                            VALUES (?, ?)
                        ");

                        $stmt->execute([$name, $description]);

                        $message = 'Category added successfully.';

                    } else {

                        $categoryId = filter_var(
                            $_POST['category_id'] ?? '',
                            FILTER_VALIDATE_INT
                        );

                        if (!$categoryId) {
                            $error = 'Invalid category.';
                        } else {

                            $stmt = $pdo->prepare("
                                UPDATE categories_final
                                SET name = ?, description = ?
                                WHERE id = ?
                            ");

                            $stmt->execute([
                                $name,
                                $description,
                                $categoryId
                            ]);

                            $message = 'Category updated successfully.';
                        }
                    }

                } catch (PDOException $exception) {
                    $error = 'Could not save category. The category name may already exist.';
                }
            }

        } elseif ($action === 'delete') {

            $categoryId = filter_var(
                $_POST['category_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$categoryId) {
                $error = 'Invalid category.';
            } else {

                try {

                    // Prevent deleting categories that contain products
                    $check = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM products_final
                        WHERE category_id = ?
                    ");

                    $check->execute([$categoryId]);

                    if ((int)$check->fetchColumn() > 0) {

                        $error = 'This category contains products. Move or remove those products before deleting it.';

                    } else {

                        $stmt = $pdo->prepare("
                            DELETE FROM categories_final
                            WHERE id = ?
                        ");

                        $stmt->execute([$categoryId]);

                        $message = 'Category deleted successfully.';
                    }

                } catch (PDOException $exception) {
                    $error = 'Could not delete category.';
                }
            }
        }
    }
}

// Load category for editing
if (isset($_GET['edit'])) {

    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editId) {
        $stmt = $pdo->prepare("
            SELECT *
            FROM categories_final
            WHERE id = ?
        ");

        $stmt->execute([$editId]);
        $editCategory = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Fetch all categories
$stmt = $pdo->query("
    SELECT
        c.id,
        c.name,
        c.description,
        c.created_at,
        COUNT(p.id) AS product_count
    FROM categories_final c
    LEFT JOIN products_final p ON c.id = p.category_id
    GROUP BY c.id, c.name, c.description, c.created_at
    ORDER BY c.id DESC
");

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Categories - Global Mamas</title>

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

        .form-card,
        .table-card {
            background: #fff;
            border: 1px solid #eadbd5;
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 25px;
            box-shadow: 0 8px 25px rgba(41, 35, 31, 0.07);
        }

        .form-card h2,
        .table-card h2 {
            color: #790f2d;
            margin-top: 0;
        }

        label {
            display: block;
            margin: 15px 0 7px;
            font-weight: 600;
            color: #29231f;
        }

        input[type="text"],
        textarea {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border: 1px solid #eadbd5;
            border-radius: 8px;
            font: inherit;
            color: #29231f;
            background: #fff;
        }

        input[type="text"]:focus,
        textarea:focus {
            outline: none;
            border-color: #790f2d;
            box-shadow: 0 0 0 3px rgba(121, 15, 45, 0.1);
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .submit-button {
            background: #790f2d;
            color: #fff;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
        }

        .submit-button:hover {
            background: #57091f;
        }

        .notice {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #e4f3e7;
            color: #205c2d;
            border: 1px solid #c4e4cc;
        }

        .error {
            background: #fbe7e7;
            color: #8b2222;
            border: 1px solid #f0caca;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }

        th,
        td {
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

        .edit-link {
            display: inline-block;
            color: #790f2d;
            font-weight: 600;
            text-decoration: none;
            margin-right: 12px;
        }

        .edit-link:hover {
            text-decoration: underline;
        }

        .delete-button {
            background: #b33a3a;
            color: #fff;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
        }

        .delete-button:hover {
            background: #8f2525;
        }

        .cancel-link {
            color: #6b625d;
            text-decoration: none;
        }

        .cancel-link:hover {
            text-decoration: underline;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #6b625d;
        }

        @media (max-width: 600px) {
            .admin-container {
                margin-top: 20px;
                padding: 0 12px;
            }

            .form-card,
            .table-card {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <div class="admin-header">
        <h1>Category Management</h1>
        <a href="index.php" class="btn">Back to Dashboard</a>
    </div>

    <nav class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="products.php">Products</a>
        <a href="orders.php">Orders</a>
        <a href="customers.php">Customers</a>
        <a href="categories.php" class="active">Categories</a>
        <a href="reports.php">Reports</a>
        <a href="../index.php">Visit Website</a>
        <a href="logout.php">Logout</a>
    </nav>

    <?php if ($message): ?>
        <div class="notice success"><?= e($message) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="notice error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="form-card">

        <h2>
            <?= $editCategory ? 'Edit Category' : 'Add New Category' ?>
        </h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $editCategory ? 'update' : 'add' ?>"
            >

            <?php if ($editCategory): ?>
                <input
                    type="hidden"
                    name="category_id"
                    value="<?= e($editCategory['id']) ?>"
                >
            <?php endif; ?>

            <label for="name">Category Name</label>

            <input
                type="text"
                id="name"
                name="name"
                required
                maxlength="100"
                value="<?= e($editCategory['name'] ?? '') ?>"
                placeholder="Example: Jewellery"
            >

            <label for="description">Description</label>

            <textarea
                id="description"
                name="description"
                placeholder="Describe this category..."
            ><?= e($editCategory['description'] ?? '') ?></textarea>

            <div class="form-actions">

                <button type="submit" class="submit-button">
                    <?= $editCategory ? 'Update Category' : 'Add Category' ?>
                </button>

                <?php if ($editCategory): ?>
                    <a href="categories.php" class="cancel-link">
                        Cancel
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </div>

    <div class="table-card">

        <h2>All Categories (<?= count($categories) ?>)</h2>

        <div class="table-wrapper">

            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Category Name</th>
                        <th>Description</th>
                        <th>Products</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($categories as $category): ?>
                        <tr>

                            <td><?= e($category['id']) ?></td>

                            <td><?= e($category['name']) ?></td>

                            <td>
                                <?= e($category['description'] ?: 'No description') ?>
                            </td>

                            <td><?= e($category['product_count']) ?></td>

                            <td>

                                <a
                                    class="edit-link"
                                    href="categories.php?edit=<?= e($category['id']) ?>"
                                >
                                    Edit
                                </a>

                                <form
                                    method="POST"
                                    style="display:inline;"
                                    onsubmit="return confirm('Are you sure you want to delete this category?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($_SESSION['csrf_token']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="delete"
                                    >

                                    <input
                                        type="hidden"
                                        name="category_id"
                                        value="<?= e($category['id']) ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="delete-button"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (empty($categories)): ?>
                        <tr>
                            <td colspan="5" class="empty">
                                No categories found.
                            </td>
                        </tr>
                    <?php endif; ?>

                </tbody>
            </table>

        </div>

    </div>

</div>

</body>
</html>
