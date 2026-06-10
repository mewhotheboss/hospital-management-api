<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] !== "POST") {
    echo json_encode([
        "status" => "error",
        "message" => "Only POST request allowed"
    ]);
    exit;
}

header("Content-Type: application/json");

session_unset();
session_destroy();

echo json_encode([
    "status" => "success",
    "message" => "Logout successful"
]);

?>