
<?php
session_start();
require_once __DIR__ . '/config/database.php';

$error = "";

// Create CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $firstName = trim($_POST['first_name'] ?? '');
    $surname = trim($_POST['surname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {

        $error = "Invalid request. Please try again.";

    } elseif (
        $firstName === '' ||
        $surname === '' ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        !preg_match('/^[0-9+\-\s]{7,20}$/', $phone) ||
        strlen($password) < 8 ||
        $password !== $confirmPassword
    ) {

        $error = "Please check your details. Both names are required, and passwords must match and contain at least 8 characters.";

    } else {

        try {

            $checkEmail = $pdo->prepare(
                "SELECT id FROM users_final WHERE email = ? LIMIT 1"
            );

            $checkEmail->execute([$email]);

            if ($checkEmail->fetch()) {

                $error = "This email is already registered.";

            } else {

                // Combine the two names for the existing database column
                $fullName = $firstName . ' ' . $surname;

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare("
                    INSERT INTO users_final
                    (full_name, email, phone, password, role)
                    VALUES (?, ?, ?, ?, 'customer')
                ");

                $stmt->execute([
                    $fullName,
                    $email,
                    $phone,
                    $hashedPassword
                ]);

                // Store a success message for the login page
                $_SESSION['registration_success'] =
                    "Account created successfully! Please log in.";

                // Refresh CSRF token
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                // Automatically redirect to login
                header("Location: login.php");
                exit;
            }

        } catch (PDOException $exception) {

            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Account | Global Mamas</title>

    <style>
        :root {
            --primary: #790f2d;
            --primary-dark: #57091f;
            --secondary: #e0a52f;
            --dark: #29231f;
            --white: #ffffff;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            font-family: Arial, sans-serif;

            background:
                linear-gradient(
                    rgba(87, 9, 31, 0.65),
                    rgba(41, 35, 31, 0.65)
                ),
                url("assets/images/global_mamas_hero.jpg");

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed;

            display: flex;
            justify-content: center;
            align-items: center;

            padding: 30px 15px;
            color: var(--dark);
        }

        .register-container {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .register-card {
            width: 100%;
            max-width: 500px;
            background: var(--white);
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.25);
            margin-left: 35px;
        }

        .register-card h1 {
            color: var(--primary);
            font-family: Georgia, serif;
            font-size: 32px;
            text-align: center;
            margin-bottom: 8px;
        }

        .register-intro {
            color: #666;
            text-align: center;
            margin-bottom: 22px;
            line-height: 1.5;
        }

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: var(--dark);
        }

        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd0c4;
            border-radius: 7px;
            font-size: 15px;
            outline: none;
        }

        .form-group input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 5px rgba(121, 15, 45, 0.2);
        }

        .name-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .register-button {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: var(--white);
            border: none;
            border-radius: 7px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
            margin-top: 5px;
        }

        .register-button:hover {
            background: var(--primary-dark);
        }

        .error-message {
            padding: 11px 14px;
            border-radius: 7px;
            margin-bottom: 18px;
            text-align: center;
            background: #fff0f0;
            color: #c62828;
        }

        .register-links {
            text-align: center;
            margin-top: 20px;
            line-height: 2;
        }

        .register-links a {
            color: var(--primary);
            font-weight: bold;
            text-decoration: none;
        }

        .register-links a:hover {
            text-decoration: underline;
        }

        @media (max-width: 600px) {
            .register-card {
                margin-left: 0;
                padding: 25px 20px;
            }

            .register-card h1 {
                font-size: 28px;
            }

            .name-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
    </style>
</head>

<body>

<div class="register-container">

    <div class="register-card">

        <h1>Create Your Account</h1>

        <p class="register-intro">
            Join Global Mamas and discover beautiful handmade Ghanaian products.
        </p>

        <?php if ($error): ?>
            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <div class="name-row">

                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input
                        type="text"
                        id="first_name"
                        name="first_name"
                        required
                        maxlength="100"
                        value="<?= htmlspecialchars($_POST['first_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="First name"
                    >
                </div>

                <div class="form-group">
                    <label for="surname">Surname</label>
                    <input
                        type="text"
                        id="surname"
                        name="surname"
                        required
                        maxlength="100"
                        value="<?= htmlspecialchars($_POST['surname'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Surname"
                    >
                </div>

            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    required
                    value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Enter your email"
                >
            </div>

            <div class="form-group">
                <label for="phone">Phone Number</label>
                <input
                    type="text"
                    id="phone"
                    name="phone"
                    required
                    value="<?= htmlspecialchars($_POST['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="Enter your phone number"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    required
                    placeholder="At least 8 characters"
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    required
                    placeholder="Confirm your password"
                >
            </div>

            <button type="submit" class="register-button">
                Create Account
            </button>

        </form>

        <div class="register-links">

            <p>
                Already have an account?
                <a href="login.php">Login Here</a>
            </p>

            <p>
                <a href="index.php">Back to Homepage</a>
            </p>

        </div>

    </div>

</div>

</body>
</html>
