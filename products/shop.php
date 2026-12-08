
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

// Get all active products and their categories
$stmt = $pdo->query("
    SELECT products_final.*, categories_final.name AS category_name
    FROM products_final
    LEFT JOIN categories_final ON products_final.category_id = categories_final.id
    WHERE products_final.status = 'active'
    ORDER BY products_final.created_at DESC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

function getProductImage($image)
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop | Global Mamas</title>
    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .shop-section {
            padding: 60px 0;
            background: #fffaf3;
            min-height: 70vh;
        }

        .shop-heading {
            text-align: center;
            margin-bottom: 40px;
        }

        .shop-heading h1 {
            color: #790f2d;
            font-size: 34px;
            margin-bottom: 12px;
        }

        .shop-heading p {
            color: #29231f;
        }

        .shop-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 28px;
        }

        .shop-card {
            background: #ffffff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,0.08);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .shop-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 7px 18px rgba(0,0,0,0.12);
        }

        .shop-card img {
            width: 100%;
            height: 230px;
            object-fit: cover;
            display: block;
            background: #f0e8dc;
        }

        .shop-info {
            padding: 20px;
        }

        .shop-info h3 {
            color: #790f2d;
            margin-bottom: 10px;
            font-size: 19px;
        }

        .shop-category {
            color: #666;
            margin-bottom: 12px;
            font-size: 14px;
        }

        .shop-price {
            color: #790f2d;
            font-size: 19px;
            font-weight: bold;
            margin-bottom: 16px;
        }

        .shop-button {
            display: inline-block;
            background: #790f2d;
            color: #ffffff;
            padding: 11px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            transition: 0.2s ease;
        }

        .shop-button:hover {
            background: #e0a52f;
            color: #29231f;
        }

        .shop-empty {
            background: #ffffff;
            padding: 35px;
            border-radius: 10px;
            text-align: center;
            color: #29231f;
        }

        .shop-empty h3 {
            color: #790f2d;
            margin-bottom: 10px;
        }

        @media (max-width: 600px) {
            .shop-section {
                padding: 35px 0;
            }

            .shop-heading h1 {
                font-size: 27px;
            }

            .shop-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 14px;
            }

            .shop-card img {
                height: 160px;
            }

            .shop-info {
                padding: 13px;
            }

            .shop-info h3 {
                font-size: 16px;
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

<!-- SHOP -->
<section class="shop-section">
    <div class="container">

        <div class="shop-heading">
            <h1>Our Handmade Products</h1>
            <p>
                Explore our collection of beautiful handmade
                Ghanaian products.
            </p>
        </div>

        <?php if (empty($products)): ?>

            <div class="shop-empty">
                <h3>No products are currently available.</h3>
                <p>Please check back later.</p>
            </div>

        <?php else: ?>

            <div class="shop-grid">

                <?php foreach ($products as $product): ?>
                    <?php $image = getProductImage($product['image'] ?? ''); ?>

                    <div class="shop-card">

                        <img
                            src="<?= htmlspecialchars($image, ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>"
                            loading="lazy"
                        >

                        <div class="shop-info">

                            <h3>
                                <?= htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8') ?>
                            </h3>

                            <p class="shop-category">
                                <?= htmlspecialchars(
                                    $product['category_name'] ?? 'Uncategorized',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <p class="shop-price">
                                GH₵ <?= number_format((float)$product['price'], 2) ?>
                            </p>

                            <a
                                class="shop-button"
                                href="details.php?id=<?= (int)$product['id'] ?>"
                            >
                                View Product
                            </a>

                        </div>
                    </div>

                <?php endforeach; ?>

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
