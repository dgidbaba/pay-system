<?php

$host = "localhost";
$db   = "payfryxm_pauapp";
$user = "payfryxm_pauapp"; 
$pass = "Jt%reBjmKn%T";
try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$db;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit("Database connection failed.");
}