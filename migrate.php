<?php
// Try 127.0.0.1 instead of localhost to force IPv4
$host = "127.0.0.1";
$username = "root";
$password = "";

try {
    // Connect without DB
    $conn = new PDO("mysql:host=$host", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create DB
    $conn->exec("CREATE DATABASE IF NOT EXISTS pwa_task_db");
    echo "Database created successfully.\n";

    // Select DB
    $conn->exec("USE pwa_task_db");

    // Read SQL file
    $sql = file_get_contents(__DIR__ . '/database.sql');
    
    // Execute SQL
    $conn->exec($sql);
    echo "Tables created successfully.\n";

} catch(PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>
