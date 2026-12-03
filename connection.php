<?php

$servername = "5a0656ef6d48";
$dbname = "utrechts_archief";
$username = "root";
$password = "root";
$port = 3306;

try {

    $conn = new PDO(
        "mysql:host=$servername;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $conn->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

} catch (PDOException $e) {

    error_log("Database connection failed: " . $e->getMessage());
    $conn = null;

}