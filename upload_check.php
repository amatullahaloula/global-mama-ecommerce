
<?php
$folder = __DIR__ . '/assets/images/products/';

echo "PHP user: ";
echo function_exists('posix_geteuid') ? posix_geteuid() : 'POSIX unavailable';

echo "<br>Folder exists: ";
var_dump(is_dir($folder));

echo "<br>Folder writable by PHP: ";
var_dump(is_writable($folder));

echo "<br>Temporary directory: ";
echo sys_get_temp_dir();

echo "<br>Temporary directory writable: ";
var_dump(is_writable(sys_get_temp_dir()));
?>
