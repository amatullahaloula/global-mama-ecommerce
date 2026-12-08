
<?php
session_start();
require_once __DIR__ . '/config/database.php';

$error = "";

// Get registration success message
$success = $_SESSION['registration_success'] ?? '';
unset($_SESSION['registration_success']);

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {

        $error = "Invalid request. Please try again.";

    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $password === ''
    ) {

        $error = "Please enter a valid email and password.";

    } else {

        $stmt = $pdo->prepare("
            SELECT id, full_name, email, password, role
            FROM users_final
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $user &&
            password_verify($password, $user['password']) &&
            in_array($user['role'], ['customer', 'admin'], true)
        ) {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['full_name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];

            // Regenerate CSRF token
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            if ($user['role'] === 'admin') {
                header("Location: admin/index.php");
                exit;
            }

            header("Location: index.php");
            exit;

        } else {

            $error = "Incorrect email or password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Global Mamas</title>

    <link rel="stylesheet" href="assets/css/login.css">

    <style>
        .success-message {
            background: #eaf7ec;
            color: #24733a;
            border: 1px solid #c4e4cc;
            padding: 12px 15px;
            border-radius: 7px;
            margin: 15px 0;
            text-align: center;
            font-size: 14px;
        }

        .error-message {
            background: #fff0f0;
            color: #c62828;
            border: 1px solid #f0caca;
            padding: 12px 15px;
            border-radius: 7px;
            margin: 15px 0;
            text-align: center;
            font-size: 14px;
        }
    </style>
</head>

<body>

<h1>Welcome Back!</h1>

<p>Login to your Global Mamas account.</p>

<?php if ($success): ?>
    <div class="success-message">
        <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="error-message">
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<form method="POST">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
    >

    <p>
        <label>Email Address</label><br>

        <input
            type="email"
            name="email"
            required
            value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
        >
    </p>

    <p>
        <label>Password</label><br>

        <input
            type="password"
            name="password"
            required
        >
    </p>

    <button type="submit">Login</button>

</form>

<p>
    Don't have an account?
    <a href="register.php">Create Account</a>
</p>

<p>
    <a href="index.php">Back to Homepage</a>
</p>

</body>
</html>
