
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

function getCartProductImage($image)
{
    $image = trim($image ?? '');

    if ($image === '') {
        return '../assets/images/products/default.jpg';
    }

    if (filter_var($image, FILTER_VALIDATE_URL)) {
        return $image;
    }

    $image = ltrim(str_replace('\\', '/', $image), '/');

    if (strpos($image, 'global_mamas/') === 0) {
        return '/' . $image;
    }

    if (strpos($image, 'assets/') === 0 ||
        strpos($image, 'uploads/') === 0) {
        return '../' . $image;
    }

    if (strpos($image, '/') === false) {
        return '../assets/images/products/' . rawurlencode($image);
    }

    return '../' . $image;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $error = "Invalid request. Please refresh the page and try again.";

    } else {

        $action = $_POST['action'] ?? '';
        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

        if (
            $productId &&
            isset($_SESSION['cart'][$productId]) &&
            in_array($action, ['update', 'remove'], true)
        ) {

            if ($action === 'remove') {
                unset($_SESSION['cart'][$productId]);

            } elseif ($action === 'update') {

                $quantity = filter_input(
                    INPUT_POST,
                    'quantity',
                    FILTER_VALIDATE_INT
                );

                $stmt = $pdo->prepare("
                    SELECT stock_quantity
                    FROM products_final
                    WHERE id = ? AND status = 'active'
                ");

                $stmt->execute([$productId]);
                $stock = $stmt->fetchColumn();

                if ($stock === false) {
                    unset($_SESSION['cart'][$productId]);
                    $error = "This product is no longer available.";

                } elseif (
                    $quantity === false ||
                    $quantity === null ||
                    $quantity < 1
                ) {
                    $error = "Please enter a valid quantity.";

                } elseif ($quantity > $stock) {
                    $error = "Requested quantity is greater than available stock.";

                } else {
                    $_SESSION['cart'][$productId] = $quantity;
                }
            }

        } else {
            $error = "Invalid cart request.";
        }
    }

    if ($error === "") {
        header("Location: index.php");
        exit;
    }
}

// Get products in cart
$cartItems = [];
$total = 0;

if (!empty($_SESSION['cart'])) {

    $ids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare("
        SELECT *
        FROM products_final
        WHERE id IN ($placeholders)
        AND status = 'active'
    ");

    $stmt->execute($ids);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $product) {

        $productId = $product['id'];
        $quantity = (int)$_SESSION['cart'][$productId];

        if ($quantity < 1) {
            unset($_SESSION['cart'][$productId]);
            continue;
        }

        $subtotal = (float)$product['price'] * $quantity;

        $cartItems[] = [
            'product' => $product,
            'quantity' => $quantity,
            'subtotal' => $subtotal
        ];

        $total += $subtotal;
    }

    $availableIds = array_column($products, 'id');

    foreach ($ids as $id) {
        if (!in_array($id, $availableIds)) {
            unset($_SESSION['cart'][$id]);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Shopping Cart | Global Mamas</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .cart-section {
            background: #fffaf3;
            padding: 55px 0;
            min-height: 70vh;
        }

        .cart-container {
            max-width: 1150px;
            margin: auto;
            padding: 0 20px;
        }

        .cart-header {
            margin-bottom: 28px;
        }

        .cart-header h1 {
            color: #790f2d;
            font-size: 32px;
            margin-bottom: 8px;
        }

        .cart-header p {
            color: #665b55;
        }

        .cart-back {
            display: inline-block;
            margin-top: 12px;
            color: #790f2d;
            text-decoration: none;
            font-weight: bold;
        }

        .cart-back:hover {
            color: #e0a52f;
        }

        .cart-message {
            padding: 13px 16px;
            border-radius: 7px;
            margin-bottom: 20px;
            background: #fce8e8;
            color: #9b1c1c;
            border: 1px solid #e8baba;
        }

        .cart-card,
        .empty-cart {
            background: #ffffff;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 4px 15px rgba(41,35,31,0.08);
        }

        .cart-table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .cart-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        .cart-table th {
            background: #790f2d;
            color: #ffffff;
            padding: 15px 12px;
            text-align: left;
        }

        .cart-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #eee3d8;
            vertical-align: middle;
        }

        .product-info {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 190px;
        }

        .product-info img {
            width: 75px;
            height: 75px;
            object-fit: cover;
            border-radius: 8px;
            background: #f0e8dc;
        }

        .product-name {
            font-weight: bold;
            color: #29231f;
        }

        .price {
            font-weight: bold;
            color: #790f2d;
            white-space: nowrap;
        }

        .quantity-form {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .quantity-form input {
            width: 65px;
            padding: 9px;
            border: 1px solid #d8c8b8;
            border-radius: 5px;
        }

        .cart-section button {
            border: none;
            cursor: pointer;
            font-size: 13px;
            font-weight: bold;
            border-radius: 5px;
            padding: 9px 13px;
            transition: 0.2s ease;
        }

        .update-btn {
            background: #e0a52f;
            color: #29231f;
        }

        .update-btn:hover {
            background: #c88e20;
        }

        .remove-btn {
            background: #f5e5e8;
            color: #790f2d;
        }

        .remove-btn:hover {
            background: #790f2d;
            color: #ffffff;
        }

        .cart-summary {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
            margin-top: 25px;
            padding: 22px;
            background: #fff6e7;
            border-radius: 9px;
            border: 1px solid #f0dfc3;
        }

        .cart-summary h2 {
            color: #790f2d;
            margin: 0;
        }

        .cart-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 22px;
        }

        .cart-button {
            display: inline-block;
            text-decoration: none;
            padding: 12px 20px;
            border-radius: 6px;
            font-weight: bold;
            transition: 0.2s ease;
            text-align: center;
        }

        .continue-btn {
            background: #e0a52f;
            color: #29231f;
        }

        .continue-btn:hover {
            background: #c88e20;
        }

        .checkout-btn {
            background: #790f2d;
            color: #ffffff;
        }

        .checkout-btn:hover {
            background: #57091f;
        }

        .empty-cart {
            text-align: center;
            padding: 45px 20px;
        }

        .empty-cart h2 {
            color: #790f2d;
            margin-bottom: 10px;
        }

        .empty-cart p {
            margin-bottom: 20px;
        }

        @media (max-width: 600px) {
            .cart-section {
                padding: 35px 0;
            }

            .cart-header h1 {
                font-size: 26px;
            }

            .cart-card {
                padding: 12px;
            }

            .cart-summary {
                align-items: flex-start;
                flex-direction: column;
            }

            .cart-actions {
                flex-direction: column;
            }

            .cart-button {
                width: 100%;
                box-sizing: border-box;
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
            <li><a href="../products/shop.php">Shop</a></li>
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

        <a href="index.php" class="cart-link">My Cart</a>

    </div>
</header>

<!-- SHOPPING CART -->
<section class="cart-section">
    <div class="cart-container">

        <div class="cart-header">
            <h1>My Shopping Cart</h1>
            <p>Review your selected handmade products before checkout.</p>

            <a class="cart-back" href="../products/shop.php">
                ← Continue Shopping
            </a>
        </div>

        <?php if ($error !== ''): ?>
            <div class="cart-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>

            <div class="empty-cart">
                <h2>Your Cart Is Empty</h2>

                <p>
                    You haven't added any products to your cart yet.
                    Explore our beautiful handmade Ghanaian products.
                </p>

                <a class="cart-button checkout-btn"
                   href="../products/shop.php">
                    Start Shopping
                </a>
            </div>

        <?php else: ?>

            <div class="cart-card">

                <div class="cart-table-wrapper">
                    <table class="cart-table">

                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Price</th>
                                <th>Quantity</th>
                                <th>Subtotal</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($cartItems as $item): ?>

                                <tr>
                                    <td>
                                        <div class="product-info">

                                            <img
                                                src="<?= htmlspecialchars(
                                                    getCartProductImage($item['product']['image'] ?? ''),
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                                alt="<?= htmlspecialchars(
                                                    $item['product']['name'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                            >

                                            <span class="product-name">
                                                <?= htmlspecialchars(
                                                    $item['product']['name'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </span>

                                        </div>
                                    </td>

                                    <td class="price">
                                        GH₵ <?= number_format(
                                            (float)$item['product']['price'],
                                            2
                                        ) ?>
                                    </td>

                                    <td>
                                        <form method="POST" class="quantity-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars(
                                                    $_SESSION['csrf_token'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                            >

                                            <input type="hidden" name="action" value="update">

                                            <input
                                                type="hidden"
                                                name="product_id"
                                                value="<?= (int)$item['product']['id'] ?>"
                                            >

                                            <input
                                                type="number"
                                                name="quantity"
                                                value="<?= (int)$item['quantity'] ?>"
                                                min="1"
                                                max="<?= (int)$item['product']['stock_quantity'] ?>"
                                                required
                                            >

                                            <button type="submit" class="update-btn">
                                                Update
                                            </button>

                                        </form>
                                    </td>

                                    <td class="price">
                                        GH₵ <?= number_format($item['subtotal'], 2) ?>
                                    </td>

                                    <td>
                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars(
                                                    $_SESSION['csrf_token'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                            >

                                            <input type="hidden" name="action" value="remove">

                                            <input
                                                type="hidden"
                                                name="product_id"
                                                value="<?= (int)$item['product']['id'] ?>"
                                            >

                                            <button type="submit" class="remove-btn">
                                                Remove
                                            </button>

                                        </form>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

                <div class="cart-summary">
                    <div>
                        <p>Order Total</p>
                        <h2>GH₵ <?= number_format($total, 2) ?></h2>
                    </div>

                    <p>Please review your items before proceeding to checkout.</p>
                </div>

                <div class="cart-actions">
                    <a href="../products/shop.php"
                       class="cart-button continue-btn">
                        Continue Shopping
                    </a>

                    <a href="../checkout/index.php"
                       class="cart-button checkout-btn">
                        Proceed to Checkout →
                    </a>
                </div>

            </div>

        <?php endif; ?>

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
