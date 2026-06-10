<?php

header("Content-Type: application/json");

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$baseUri = "/hosp/api/v1/management";
$route = str_replace($baseUri, "", $uri);

switch ($route) {

    case str_starts_with($route, "/appointments") || str_starts_with($route, "/appointment"):
    require __DIR__ . "/appointments.php";
    break;

    case str_starts_with($route, "/prescriptions") || str_starts_with($route, "/prescription"):
    require __DIR__ . "/prescriptions.php";
    break;

    case str_starts_with($route, "/bills") || str_starts_with($route, "/bill"):
    require __DIR__ . "/bills.php";
    break;

    default:
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Route not found"
        ]);
}

?>