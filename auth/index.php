<?php

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$base = "/hosp/api/v1/auth";
$route = str_replace($base, "", $path);

switch ($route) {
    
    case "/login":
        require __DIR__ . "/login.php";
        break;

    case "/register":
        require __DIR__ . "/register.php";
        break;

    case "/logout":
        require __DIR__ . "/logout.php";
        break;

    case "/me":
        require __DIR__ . "/me.php";
        break;

    default:
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Route not found"
        ]);
}

?>