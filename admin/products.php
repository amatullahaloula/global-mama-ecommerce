
<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../config/database.php';

$error = "";
$success = "";

$uploadFolder = __DIR__ . '/../assets/images/products/';

if (!is_dir($uploadFolder)) {
    mkdir($uploadFolder, 0755, true);
}

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Upload and validate product pictures
function uploadProductImage($file, $uploadFolder)
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("There was a problem uploading the picture.");
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new Exception("Invalid uploaded file.");
    }

    if ($file['size'] <= 0 || $file['size'] > 3 * 1024 * 1024) {
        throw new Exception("Picture must not exceed 3 MB.");
    }

    $imageInfo = getimagesize($file['tmp_name']);

    if (!$imageInfo) {
        throw new Exception("Please upload a valid image.");
    }

    $width = $imageInfo[0];
    $height = $imageInfo[1];

    if ($width > 5000 || $height > 5000) {
        throw new Exception("Image dimensions must not exceed 5000 x 5000 pixels.");
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $mime = $imageInfo['mime'];

    if (!isset($allowedTypes[$mime])) {
        throw new Exception("Only JPG, PNG and WEBP pictures are allowed.");
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];

    if (!move_uploaded_file($file['tmp_name'], $uploadFolder . $filename)) {
        throw new Exception("Could not save the uploaded picture.");
    }

    return 'assets/images/products/' . $filename;
}

// Safely delete local product pictures
function deleteProductImage($image)
{
    if (!$image || !str_starts_with($image, 'assets/images/products/')) {
        return;
    }

    $filename = basename($image);
    $path = __DIR__ . '/../assets/images/products/' . $filename;

    if (is_file($path)) {
        unlink($path);
    }
}

// Check whether another product still uses the image
function imageIsUsedByAnotherProduct($pdo, $image, $excludeId = 0)
{
    if (!$image) {
        return false;
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM products_final
        WHERE image = ? AND id != ?
    ");

    $stmt->execute([$image, $excludeId]);

    return (int)$stmt->fetchColumn() > 0;
}

// Get product for editing
$editingProduct = null;

if (isset($_GET['edit'])) {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);

    if ($editId) {
        $stmt = $pdo->prepare("SELECT * FROM products_final WHERE id = ?");
        $stmt->execute([$editId]);
        $editingProduct = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}

// Process form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $newImage = null;

    try {
        if (!hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token'] ?? ''
        )) {
            throw new Exception("Invalid request. Please refresh the page.");
        }

        $action = $_POST['action'] ?? '';

        // ADD OR UPDATE PRODUCT
        if ($action === 'add' || $action === 'update') {

            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $price = filter_var($_POST['price'] ?? '', FILTER_VALIDATE_FLOAT);
            $stock = filter_var($_POST['stock_quantity'] ?? '', FILTER_VALIDATE_INT);

            if (
                $name === '' ||
                strlen($name) > 150 ||
                $price === false || $price < 0 ||
                $stock === false || $stock < 0
            ) {
                throw new Exception("Please enter valid product information.");
            }

            $categoryId = $_POST['category_id'] ?? '';

            if ($categoryId !== '') {
                $categoryId = filter_var($categoryId, FILTER_VALIDATE_INT);

                if (!$categoryId) {
                    throw new Exception("Please select a valid category.");
                }

                $check = $pdo->prepare("SELECT id FROM categories_final WHERE id = ?");
                $check->execute([$categoryId]);

                if (!$check->fetch()) {
                    throw new Exception("Selected category does not exist.");
                }
            } else {
                $categoryId = null;
            }

            $status = $_POST['status'] ?? 'active';

            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new Exception("Invalid product status.");
            }

            $newImage = uploadProductImage(
                $_FILES['image'] ?? null,
                $uploadFolder
            );

            if ($action === 'add') {

                if (!$newImage) {
                    throw new Exception("Please upload a product picture.");
                }

                $stmt = $pdo->prepare("
                    INSERT INTO products_final
                    (category_id, name, description, price,
                     stock_quantity, image, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $categoryId,
                    $name,
                    $description,
                    $price,
                    $stock,
                    $newImage,
                    $status
                ]);

                $success = "Product added successfully!";

            } else {

                $productId = filter_var(
                    $_POST['product_id'] ?? '',
                    FILTER_VALIDATE_INT
                );

                if (!$productId) {
                    throw new Exception("Invalid product.");
                }

                $stmt = $pdo->prepare("SELECT * FROM products_final WHERE id = ?");
                $stmt->execute([$productId]);
                $oldProduct = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$oldProduct) {
                    throw new Exception("Product not found.");
                }

                $imageToSave = $newImage ?? $oldProduct['image'];

                $stmt = $pdo->prepare("
                    UPDATE products_final
                    SET category_id = ?, name = ?, description = ?,
                        price = ?, stock_quantity = ?, image = ?, status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $categoryId,
                    $name,
                    $description,
                    $price,
                    $stock,
                    $imageToSave,
                    $status,
                    $productId
                ]);

                if (
                    $newImage &&
                    $oldProduct['image'] !== $newImage &&
                    !imageIsUsedByAnotherProduct($pdo, $oldProduct['image'])
                ) {
                    deleteProductImage($oldProduct['image']);
                }

                $success = "Product updated successfully!";
            }

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        // DELETE PRODUCT
        elseif ($action === 'delete') {

            $productId = filter_var(
                $_POST['product_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$productId) {
                throw new Exception("Invalid product.");
            }

            $stmt = $pdo->prepare("SELECT * FROM products_final WHERE id = ?");
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new Exception("Product not found.");
            }

            // Delete product.
            // The foreign key changes old order_items.product_id to NULL.
            $stmt = $pdo->prepare("DELETE FROM products_final WHERE id = ?");
            $stmt->execute([$productId]);

            // Delete image only if no other product uses it.
            if (!imageIsUsedByAnotherProduct($pdo, $product['image'])) {
                deleteProductImage($product['image']);
            }

            $success = "Product deleted successfully!";

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $editingProduct = null;

        } else {
            throw new Exception("Invalid action.");
        }

    } catch (Exception $e) {

        // Remove a newly uploaded image if the database operation failed.
        if ($newImage) {
            deleteProductImage($newImage);
        }

        $error = $e->getMessage();
    }
}

// Get categories
$categories = $pdo->query("
    SELECT * FROM categories_final ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Get all products
$products = $pdo->query("
    SELECT products_final.*, categories_final.name AS category_name
    FROM products_final
    LEFT JOIN categories_final ON products_final.category_id = categories_final.id
    ORDER BY products_final.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['edit']) && !$editingProduct && !$error) {
    $error = "The selected product was not found.";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Products | Global Mamas</title>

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

        .admin-header {
            background: var(--white);
            padding: 25px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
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
            margin: 20px 0 30px;
        }

        .admin-nav a,
        .action-button {
            display: inline-block;
            padding: 11px 17px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-weight: 600;
            transition: 0.3s;
        }

        .admin-nav a:hover,
        .action-button:hover {
            background: var(--primary-dark);
        }

        .admin-nav .gold-link {
            background: var(--secondary);
            color: var(--dark);
        }

        .admin-nav .gold-link:hover {
            background: #c58d20;
        }

        .product-form,
        .products-section {
            background: var(--white);
            padding: 28px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }

        .product-form h2,
        .products-section h2 {
            color: var(--primary);
            margin-bottom: 22px;
        }

        .product-form label {
            display: block;
            color: var(--dark);
            font-weight: 600;
            margin-top: 12px;
        }

        .product-form input,
        .product-form textarea,
        .product-form select {
            width: 100%;
            padding: 12px;
            margin: 8px 0 12px;
            border: 1px solid var(--border);
            border-radius: 7px;
            font-family: inherit;
            font-size: 14px;
            box-sizing: border-box;
        }

        .product-form input:focus,
        .product-form textarea:focus,
        .product-form select:focus {
            outline: none;
            border-color: var(--primary);
        }

        .product-form button {
            background: var(--primary);
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
            margin-top: 15px;
        }

        .product-form button:hover {
            background: var(--primary-dark);
        }

        .current-image {
            margin: 12px 0;
        }

        .current-image img {
            width: 120px;
            height: 120px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--border);
        }

        .message {
            padding: 14px 18px;
            margin: 18px 0;
            border-radius: 7px;
            background: #e1f4e7;
            color: #277a45;
        }

        .error {
            background: #fde5e5;
            color: #b33a3a;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .product-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 850px;
        }

        .product-table th,
        .product-table td {
            padding: 14px;
            border-bottom: 1px solid var(--border);
            text-align: left;
        }

        .product-table th {
            background: var(--primary);
            color: white;
        }

        .product-table tbody tr:hover {
            background: var(--light);
        }

        .product-table img {
            width: 65px;
            height: 65px;
            object-fit: cover;
            border-radius: 7px;
        }

        .action-button {
            padding: 8px 12px;
            font-size: 13px;
            border: none;
            cursor: pointer;
        }

        .delete-button {
            background: #b33a3a;
            color: white;
            border: none;
            padding: 9px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
        }

        .delete-button:hover {
            background: #8f2525;
        }

        .status-active {
            color: #277a45;
            background: #e1f4e7;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status-inactive {
            color: #9a6500;
            background: #fff2d6;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .empty-products {
            text-align: center;
            padding: 25px;
            color: #777;
        }

        @media (max-width: 600px) {
            .admin-container {
                padding: 12px;
                margin: 15px auto;
            }

            .admin-header,
            .product-form,
            .products-section {
                padding: 18px;
            }

            .admin-nav {
                flex-direction: column;
            }

            .admin-nav a {
                text-align: center;
            }
        }
    </style>
</head>

<body>

<div class="admin-container">

    <header class="admin-header">
        <h1>Product Management</h1>
        <p>Manage your Global Mamas products, prices, pictures and stock.</p>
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

    <?php if ($success): ?>
        <div class="message">
            <?= htmlspecialchars($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <section class="product-form">

        <h2>
            <?= $editingProduct ? 'Edit Product' : 'Add New Product' ?>
        </h2>

        <form method="POST" enctype="multipart/form-data">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

            <input type="hidden" name="action"
                   value="<?= $editingProduct ? 'update' : 'add' ?>">

            <?php if ($editingProduct): ?>
                <input type="hidden" name="product_id"
                       value="<?= (int)$editingProduct['id'] ?>">
            <?php endif; ?>

            <label>Product Name</label>
            <input type="text" name="name"
                   maxlength="150"
                   value="<?= htmlspecialchars($editingProduct['name'] ?? '') ?>"
                   required>

            <label>Category</label>
            <select name="category_id">
                <option value="">Select Category</option>

                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['id'] ?>"
                        <?= isset($editingProduct['category_id'])
                            && $editingProduct['category_id'] == $category['id']
                            ? 'selected' : '' ?>>
                        <?= htmlspecialchars($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Description</label>
            <textarea name="description" rows="4"><?= htmlspecialchars($editingProduct['description'] ?? '') ?></textarea>

            <label>Price (GH₵)</label>
            <input type="number" name="price" min="0"
                   step="0.01"
                   value="<?= htmlspecialchars((string)($editingProduct['price'] ?? '')) ?>"
                   required>

            <label>Stock Quantity</label>
            <input type="number" name="stock_quantity" min="0"
                   value="<?= htmlspecialchars((string)($editingProduct['stock_quantity'] ?? '')) ?>"
                   required>

            <label>Product Picture (JPG, PNG or WEBP; max 3 MB)</label>
            <input type="file" name="image"
                   accept=".jpg,.jpeg,.png,.webp">

            <?php if ($editingProduct && $editingProduct['image']): ?>
                <div class="current-image">
                    <p><strong>Current picture:</strong></p>
                    <img
                        src="../<?= htmlspecialchars($editingProduct['image']) ?>"
                        alt="Current product picture"
                    >
                    <p><small>Leave the picture field empty to keep this image.</small></p>
                </div>
            <?php endif; ?>

            <label>Product Status</label>
            <select name="status">
                <option value="active"
                    <?= ($editingProduct['status'] ?? 'active') === 'active'
                        ? 'selected' : '' ?>>
                    Active
                </option>

                <option value="inactive"
                    <?= ($editingProduct['status'] ?? '') === 'inactive'
                        ? 'selected' : '' ?>>
                    Inactive
                </option>
            </select>

            <button type="submit">
                <?= $editingProduct ? 'Update Product' : 'Add Product' ?>
            </button>

            <?php if ($editingProduct): ?>
                <a href="products.php" class="action-button">Cancel Editing</a>
            <?php endif; ?>

        </form>

    </section>

    <section class="products-section">

        <h2>All Products</h2>

        <div class="table-wrapper">

            <table class="product-table">

                <thead>
                    <tr>
                        <th>Picture</th>
                        <th>Name</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($products as $product): ?>

                        <tr>
                            <td>
                                <?php if ($product['image']): ?>
                                    <img
                                        src="../<?= htmlspecialchars($product['image']) ?>"
                                        alt="<?= htmlspecialchars($product['name']) ?>"
                                    >
                                <?php else: ?>
                                    No picture
                                <?php endif; ?>
                            </td>

                            <td><?= htmlspecialchars($product['name']) ?></td>

                            <td><?= htmlspecialchars($product['category_name'] ?? 'Other') ?></td>

                            <td>
                                GH₵ <?= number_format((float)$product['price'], 2) ?>
                            </td>

                            <td><?= (int)$product['stock_quantity'] ?></td>

                            <td>
                                <span class="<?= $product['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                    <?= htmlspecialchars($product['status']) ?>
                                </span>
                            </td>

                            <td>
                                <a class="action-button"
                                   href="products.php?edit=<?= (int)$product['id'] ?>">
                                    Edit
                                </a>

                                <form method="POST"
                                      onsubmit="return confirm('Are you sure you want to delete this product?');"
                                      style="display:inline;">

                                    <input type="hidden" name="csrf_token"
                                           value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                                    <input type="hidden" name="action" value="delete">

                                    <input type="hidden" name="product_id"
                                           value="<?= (int)$product['id'] ?>">

                                    <button type="submit" class="delete-button">
                                        Delete
                                    </button>

                                </form>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="7" class="empty-products">
                                No products available yet.
                            </td>
                        </tr>
                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>

</body>
</html>
