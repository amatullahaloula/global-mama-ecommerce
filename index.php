
<?php
session_start();
require_once __DIR__ . '/config/database.php';

// Get all product categories
$categoryQuery = $pdo->query(
    "SELECT * FROM categories_final ORDER BY name ASC"
);
$categories = $categoryQuery->fetchAll();

// Get available products
$productQuery = $pdo->query(
    "SELECT products_final.*, categories_final.name AS category_name
     FROM products_final
     LEFT JOIN categories_final
     ON products_final.category_id = categories_final.id
     WHERE products_final.status = 'active'
     AND products_final.stock_quantity > 0
     ORDER BY products_final.created_at DESC
     LIMIT 6"
);
$products = $productQuery->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Global Mamas | Handmade Ghanaian Products</title>

    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<!-- NAVIGATION -->
<header class="navbar">
    <div class="container nav-content">

        <a href="index.php" class="logo">
            Global Mamas
        </a>

        <ul class="nav-links">
            <li><a href="index.php">Home</a></li>
            <li><a href="products/shop.php">Shop</a></li>
            <li><a href="#about">About</a></li>
            <li><a href="#contact">Contact</a></li>

            <?php if (isset($_SESSION['user_id'])): ?>

                <li>
                    <span>
                        Welcome,
                        <?= htmlspecialchars($_SESSION['user_name']) ?>
                    </span>
                </li>

                <li><a href="logout.php">Logout</a></li>

            <?php else: ?>

                <li><a href="login.php">Login</a></li>
                <li><a href="register.php">Register</a></li>

            <?php endif; ?>

        </ul>

        <a href="cart/index.php" class="cart-link">
            My Cart
        </a>

    </div>
</header>

<!-- HERO -->
<section class="hero">
    <div class="container">
        <div class="hero-content">

            <h1>Discover the Beauty of Handmade Ghanaian Products</h1>

            <p>
                Explore unique handmade crafts, jewellery,
                clothing and beautiful products created with
                African creativity and culture.
            </p>

            <a href="products/shop.php" class="btn">
                Shop Now
            </a>

        </div>
    </div>
</section>

<!-- CATEGORIES -->
<section class="section">
    <div class="container">

        <div class="section-heading">
            <h2>Shop by Category</h2>
            <p>Discover products from our different collections.</p>
        </div>

        <div class="category-grid">

            <?php foreach ($categories as $category): ?>

                <div class="category-card">

                    <h3>
                        <?= htmlspecialchars($category['name']) ?>
                    </h3>

                    <p style="padding: 0 18px 18px;">
                        <?= htmlspecialchars($category['description'] ?? '') ?>
                    </p>

                </div>

            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- FEATURED PRODUCTS -->
<section class="section">
    <div class="container">

        <div class="section-heading">
            <h2>Featured Products</h2>
            <p>Explore some of our handmade collections.</p>
        </div>

        <div class="product-grid">

            <?php foreach ($products as $product): ?>

                <div class="product-card">

                    <img
                        src="<?= htmlspecialchars($product['image'] ?? '') ?>"
                        alt="<?= htmlspecialchars($product['name']) ?>"
                    >

                    <div class="product-info">

                        <h3>
                            <?= htmlspecialchars($product['name']) ?>
                        </h3>

                        <p>
                            <?= htmlspecialchars($product['category_name'] ?? 'Other') ?>
                        </p>

                        <p class="price">
                            GH₵ <?= number_format((float)$product['price'], 2) ?>
                        </p>

                        <a
                            href="products/details.php?id=<?= (int)$product['id'] ?>"
                            class="btn"
                        >
                            View Product
                        </a>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- ABOUT -->
<section class="section about" id="about">
    <div class="container">

        <div class="section-heading">
            <h2>About Global Mamas</h2>
        </div>

        <p>
            Global Mamas celebrates handmade products and
            African creativity. Our platform provides customers
            with a convenient way to discover and shop for
            unique handmade products.
        </p>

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
