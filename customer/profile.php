
<?php
require_once __DIR__ . '/../includes/customer_auth.php';
require_once __DIR__ . '/../config/database.php';

$userId = $_SESSION['user_id'];

$success = '';
$error = '';

// Create a CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get the customer's current information
$stmt = $pdo->prepare("
    SELECT full_name, email, phone
    FROM users_final
    WHERE id = ?
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("Customer account not found.");
}

// Process profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page and try again.";
    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($fullName === '' || $email === '' || $phone === '') {
            $error = "Please complete all fields.";
        } elseif (strlen($fullName) > 100) {
            $error = "Your name is too long.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } elseif (strlen($email) > 150 || strlen($phone) > 30) {
            $error = "Email or phone number is too long.";
        } else {

            // Check whether another customer already uses this email
            $stmt = $pdo->prepare("
                SELECT id FROM users_final
                WHERE email = ? AND id != ?
            ");
            $stmt->execute([$email, $userId]);

            if ($stmt->fetch()) {
                $error = "This email address is already used by another account.";
            } else {

                // Update customer information
                $stmt = $pdo->prepare("
                    UPDATE users_final
                    SET full_name = ?, email = ?, phone = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $fullName,
                    $email,
                    $phone,
                    $userId
                ]);

                // Update session information
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_email'] = $email;

                $success = "Your profile has been updated successfully!";

                // Refresh displayed information
                $user['full_name'] = $fullName;
                $user['email'] = $email;
                $user['phone'] = $phone;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Global Mamas</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f7f7f7;
            margin: 0;
            padding: 30px 15px;
            color: #333;
        }

        .container {
            max-width: 600px;
            margin: 30px auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }

        h1 {
            margin-top: 0;
            color: #333;
        }

        p {
            color: #666;
        }

        label {
            display: block;
            margin-top: 20px;
            margin-bottom: 8px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 15px;
        }

        button {
            margin-top: 25px;
            width: 100%;
            padding: 13px;
            background: #8b4513;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #6f360e;
        }

        .success {
            background: #e5f7e9;
            color: #216b35;
            padding: 12px;
            border-radius: 5px;
        }

        .error {
            background: #fdeaea;
            color: #a12626;
            padding: 12px;
            border-radius: 5px;
        }

        .links {
            margin-top: 25px;
            text-align: center;
        }

        .links a {
            color: #8b4513;
            margin: 0 10px;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>My Profile</h1>
    <p>View and update your account information.</p>

    <?php if ($success): ?>
        <p class="success">
            <?= htmlspecialchars($success) ?>
        </p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="error">
            <?= htmlspecialchars($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
        >

        <label for="full_name">Full Name</label>
        <input
            type="text"
            id="full_name"
            name="full_name"
            maxlength="100"
            value="<?= htmlspecialchars($user['full_name']) ?>"
            required
        >

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            maxlength="150"
            value="<?= htmlspecialchars($user['email']) ?>"
            required
        >

        <label for="phone">Phone Number</label>
        <input
            type="text"
            id="phone"
            name="phone"
            maxlength="30"
            value="<?= htmlspecialchars($user['phone'] ?? '') ?>"
            required
        >

        <button type="submit">Update Profile</button>

    </form>

    <div class="links">
        <a href="orders.php">My Orders</a>
        <a href="../index.php">Homepage</a>
    </div>

</div>

</body>
</html>
