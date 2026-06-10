<?php

header("Content-Type: application/json");

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$baseUri = "/hosp/api/v1";
$route = str_replace($baseUri, "", $uri);

switch ($route) {

    case str_starts_with($route, "/auth"):
        require __DIR__ . "/auth/index.php";
        break;

    case str_starts_with($route, "/people"):
        require __DIR__ . "/people/index.php";
        break;

        case str_starts_with($route, "/management"):
        require __DIR__ . "/management/index.php";
        break;

    default:
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Route not found"
        ]);
}

?>