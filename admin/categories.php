
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Session and CSRF setup
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';
$editCategory = null;

/*
|--------------------------------------------------------------------------
| Handle category form submissions
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';

        /*
         * Add or update a category
         */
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

                        if (!$categoryId || $categoryId < 1) {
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

        /*
         * Delete a category
         */
        } elseif ($action === 'delete') {
            $categoryId = filter_var(
                $_POST['category_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$categoryId || $categoryId < 1) {
                $error = 'Invalid category.';
            } else {
                try {
                    // Check whether products still use this category.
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

                        $message = $stmt->rowCount() > 0
                            ? 'Category deleted successfully.'
                            : 'Category not found.';
                    }
                } catch (PDOException $exception) {
                    $error = 'Could not delete category.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load the selected category for editing
|--------------------------------------------------------------------------
*/

if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editId && $editId > 0) {
        $stmt = $pdo->prepare("
            SELECT id, name, description
            FROM categories_final
            WHERE id = ?
        ");

        $stmt->execute([$editId]);
        $editCategory = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}

/*
|--------------------------------------------------------------------------
| Fetch all categories and their product counts
|--------------------------------------------------------------------------
*/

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
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>

<div class="admin-container categories-page">

    <header class="admin-header">
        <h1>Category Management</h1>
        <a href="index.php" class="btn">Back to Dashboard</a>
    </header>

    <nav class="admin-nav">
        <a href="index.php">Dashboard</a>
        <a href="products.php">Products</a>
        <a href="orders.php">Orders</a>
        <a href="customers.php">Customers</a>
        <a href="categories.php" class="active">Categories</a>
        <a href="reports.php">Reports</a>
        <a href="../index.php">Visit Website</a>
        <a href="../logout.php">Logout</a>
    </nav>

    <?php if ($message !== ''): ?>
        <div class="notice success" role="status">
            <?= e($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="notice error" role="alert">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="category-form-card">

        <h2>
            <?= $editCategory ? 'Edit Category' : 'Add New Category' ?>
        </h2>

        <form method="POST" action="categories.php<?= $editCategory ? '?edit=' . (int)$editCategory['id'] : '' ?>">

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
                    value="<?= (int)$editCategory['id'] ?>"
                >
            <?php endif; ?>

            <div class="category-form-group">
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
            </div>

            <div class="category-form-group">
                <label for="description">Description</label>

                <textarea
                    id="description"
                    name="description"
                    placeholder="Describe this category..."
                ><?= e($editCategory['description'] ?? '') ?></textarea>
            </div>

            <div class="category-form-actions">

                <button type="submit" class="category-submit-button">
                    <?= $editCategory ? 'Update Category' : 'Add Category' ?>
                </button>

                <?php if ($editCategory): ?>
                    <a href="categories.php" class="category-cancel-link">
                        Cancel
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <section class="category-table-card">

        <h2>All Categories (<?= count($categories) ?>)</h2>

        <?php if (empty($categories)): ?>

            <div class="category-empty">
                No categories found.
            </div>

        <?php else: ?>

            <div class="table-wrapper">

                <table class="category-table">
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
                                <td><?= (int)$category['id'] ?></td>

                                <td><?= e($category['name']) ?></td>

                                <td>
                                    <?= e($category['description'] ?: 'No description') ?>
                                </td>

                                <td><?= (int)$category['product_count'] ?></td>

                                <td>
                                    <a
                                        class="category-edit-link"
                                        href="categories.php?edit=<?= (int)$category['id'] ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        action="categories.php"
                                        class="category-delete-form"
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
                                            value="<?= (int)$category['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="category-delete-button"
                                        >
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

            </div>

        <?php endif; ?>

    </section>

</div>

</body>
</html>
