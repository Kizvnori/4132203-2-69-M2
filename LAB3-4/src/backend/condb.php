<?php
// Make mysqli throw exceptions so try/catch works (default since PHP 8.1)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // "db" is the docker-compose service name; use port 3306 inside the network
    $conn = new mysqli("db", "root", "password", "app");
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die("Database connection failed: " . $e->getMessage());
}
