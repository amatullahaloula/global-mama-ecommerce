
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    exit("Invalid product.");
}

$stmt = $pdo->prepare("
    SELECT products_final.*, categories_final.name AS category_name
    FROM products_final
    LEFT JOIN categories_final ON products_final.category_id = categories_final.id
    WHERE products_final.id = ? AND products_final.status = 'active'
");

$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    exit("Product not found.");
}

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $message = "Invalid request. Please refresh the page.";

    } else {

        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

        if ($quantity === false || $quantity === null || $quantity < 1) {
            $message = "Please enter a valid quantity.";

        } else {

            $stockStmt = $pdo->prepare("
                SELECT stock_quantity
                FROM products_final
                WHERE id = ? AND status = 'active'
            ");

            $stockStmt->execute([$id]);
            $stock = $stockStmt->fetchColumn();

            if ($stock === false) {
                $message = "Sorry, this product is no longer available.";

            } else {

                $currentQuantity = (int)($_SESSION['cart'][$id] ?? 0);
                $newQuantity = $currentQuantity + $quantity;

                if ($newQuantity > (int)$stock) {
                    $message = "Sorry, not enough stock available.";

                } else {
                    $_SESSION['cart'][$id] = $newQuantity;

                    header("Location: ../cart/index.php");
                    exit;
                }
            }
        }
    }
}

// Handle product image path
$image = trim($product['image'] ?? '');

if ($image === '') {
    $image = '../assets/images/products/default.jpg';

} elseif (!filter_var($image, FILTER_VALIDATE_URL)) {

    $image = ltrim(str_replace('\\', '/', $image), '/');

    if (strpos($image, 'global_mamas/') === 0) {
        $image = '/' . $image;

    } elseif (
        strpos($image, 'assets/') === 0 ||
        strpos($image, 'uploads/') === 0
    ) {
        $image = '../' . $image;

    } elseif (strpos($image, '/') === false) {
        $image = '../assets/images/products/' . rawurlencode($image);

    } else {
        $image = '../' . $image;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>
        | Global Mamas
    </title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .details-section {
            background: #fffaf3;
            padding: 60px 0;
            min-height: 70vh;
        }

        .details-container {
            max-width: 1050px;
            margin: auto;
            padding: 0 20px;
        }

        .details-breadcrumb {
            margin-bottom: 25px;
        }

        .details-breadcrumb a {
            color: #790f2d;
            text-decoration: none;
            font-weight: bold;
        }

        .details-card {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 40px;
            background: #ffffff;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .details-image {
            width: 100%;
            height: 420px;
            object-fit: cover;
            border-radius: 10px;
            background: #f0e8dc;
        }

        .details-info h1 {
            color: #790f2d;
            margin-bottom: 15px;
            font-size: 30px;
        }

        .details-category {
            color: #777;
            margin-bottom: 18px;
        }

        .details-description {
            color: #29231f;
            line-height: 1.8;
            margin-bottom: 20px;
        }

        .details-price {
            color: #790f2d;
            font-size: 26px;
            font-weight: bold;
            margin-bottom: 15px;
        }

        .details-stock {
            margin-bottom: 22px;
            color: #29231f;
        }

        .details-form label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #29231f;
        }

        .details-form input {
            width: 100%;
            max-width: 130px;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 5px;
            margin-bottom: 18px;
            font-size: 16px;
        }

        .details-button {
            display: inline-block;
            background: #790f2d;
            color: #ffffff;
            padding: 12px 24px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s ease;
        }

        .details-button:hover {
            background: #e0a52f;
            color: #29231f;
        }

        .details-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            margin-top: 25px;
        }

        .details-links a {
            color: #790f2d;
            text-decoration: none;
            font-weight: bold;
        }

        .details-links a:hover {
            color: #e0a52f;
        }

        .details-message {
            background: #fff0f0;
            color: #790f2d;
            padding: 13px;
            border-radius: 5px;
            margin-bottom: 18px;
        }

        .out-of-stock {
            color: #790f2d;
            font-weight: bold;
            margin-bottom: 15px;
        }

        @media (max-width: 700px) {
            .details-section {
                padding: 35px 0;
            }

            .details-card {
                grid-template-columns: 1fr;
                padding: 18px;
                gap: 25px;
            }

            .details-image {
                height: 280px;
            }

            .details-info h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>

<!-- NAVIGATION -->
<header class="navbar">
    <div class="container nav-content">

        <a href="../index.php" class="logo">Global Mamas</a>

        <ul class="nav-links">
            <li><a href="../index.php">Home</a></li>
            <li><a href="shop.php">Shop</a></li>
            <li><a href="../index.php#about">About</a></li>
            <li><a href="../index.php#contact">Contact</a></li>

            <?php if (isset($_SESSION['user_id'])): ?>
                <li>
                    <span>
                        Welcome,
                        <?= htmlspecialchars($_SESSION['user_name'] ?? 'Customer') ?>
                    </span>
                </li>
                <li><a href="../logout.php">Logout</a></li>
            <?php else: ?>
                <li><a href="../login.php">Login</a></li>
                <li><a href="../register.php">Register</a></li>
            <?php endif; ?>
        </ul>

        <a href="../cart/index.php" class="cart-link">My Cart</a>

    </div>
</header>

<!-- PRODUCT DETAILS -->
<section class="details-section">
    <div class="details-container">

        <div class="details-breadcrumb">
            <a href="shop.php">Shop</a>
            / Product Details
        </div>

        <div class="details-card">

            <div>
                <img
                    class="details-image"
                    src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>"
                >
            </div>

            <div class="details-info">

                <h1>
                    <?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>
                </h1>

                <p class="details-category">
                    Category:
                    <?= htmlspecialchars(
                        $product['category_name'] ?? 'General',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

                <p class="details-description">
                    <?= nl2br(htmlspecialchars(
                        $product['description'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    )) ?>
                </p>

                <p class="details-price">
                    GH₵ <?= number_format((float)$product['price'], 2) ?>
                </p>

                <p class="details-stock">
                    Available stock: <?= (int)$product['stock_quantity'] ?>
                </p>

                <?php if ($message !== ''): ?>
                    <div class="details-message">
                        <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <?php if ((int)$product['stock_quantity'] > 0): ?>

                    <form method="POST" class="details-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(
                                $_SESSION['csrf_token'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                        <label for="quantity">Quantity</label>

                        <input
                            type="number"
                            id="quantity"
                            name="quantity"
                            value="1"
                            min="1"
                            max="<?= (int)$product['stock_quantity'] ?>"
                            required
                        >

                        <br>

                        <button type="submit" class="details-button">
                            Add to Cart
                        </button>

                    </form>

                <?php else: ?>

                    <p class="out-of-stock">
                        Sorry, this product is currently out of stock.
                    </p>

                <?php endif; ?>

                <div class="details-links">
                    <a href="shop.php">Continue Shopping</a>
                    <a href="../cart/index.php">View Cart</a>
                </div>

            </div>
        </div>

    </div>
</section>

<!-- FOOTER -->
<footer class="footer" id="contact">
    <div class="container">
        <h2>Global Mamas</h2>
        <p>Celebrating African creativity through handmade products.</p>
        <p>&copy; <?= date('Y') ?> Global Mamas. All rights reserved.</p>
    </div>
</footer>

</body>
</html>
