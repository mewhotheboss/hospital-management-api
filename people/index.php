<?php

header("Content-Type: application/json");

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$baseUri = "/hosp/api/v1/people";
$route = str_replace($baseUri, "", $uri);

switch ($route) {

    case str_starts_with($route, "/users") || str_starts_with($route, "/user"):
    require __DIR__ . "/users.php";
    break;

    case str_starts_with($route, "/doctors") || str_starts_with($route, "/doctor"):
    require __DIR__ . "/doctors.php";
    break;

    case str_starts_with($route, "/patients") || str_starts_with($route, "/patient"):
    require __DIR__ . "/patients.php";
    break;

    default:
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Route not found"
        ]);
}

?>