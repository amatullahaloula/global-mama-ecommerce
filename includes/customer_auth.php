
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check whether the customer is logged in
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['user_role'])
) {
    header("Location: ../login.php");
    exit;
}

// Allow only customers
if ($_SESSION['user_role'] !== 'customer') {
    header("Location: ../admin/index.php");
    exit;
}
