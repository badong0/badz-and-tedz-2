<?php
echo "Current file: " . __FILE__ . "<br>";
echo "Current directory: " . __DIR__ . "<br>";
echo "Parent directory: " . dirname(__DIR__) . "<br>";
echo "Root directory: " . dirname(dirname(dirname(__DIR__))) . "<br>";

echo "<hr>";

// Test paths
$paths_to_test = [
    '../../../config/database.php',
    '../../config/database.php', 
    '../config/database.php',
     '../../../includes/classes/Auth.php',
 '../../../includes/classes/ValidationHelper.php',
    dirname(dirname(dirname(__DIR__))) . '/config/database.php'
];

foreach ($paths_to_test as $path) {
    echo "Testing: $path - ";
    if (file_exists($path)) {
        echo "<span style='color: green;'>EXISTS</span><br>";
    } else {
        echo "<span style='color: red;'>NOT FOUND</span><br>";
    }
}

echo "<hr>";
echo "Files in current directory:<br>";
$files = scandir('.');
foreach ($files as $file) {
    if ($file != '.' && $file != '..') {
        echo "- $file<br>";
    }
}
?>