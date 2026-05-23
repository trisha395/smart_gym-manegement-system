<?php
require 'includes/db.php';
echo "MEMBERS:\n";
print_r(fetchAll('DESCRIBE members'));
echo "\nPAYMENTS:\n";
print_r(fetchAll('DESCRIBE payments'));
?>
