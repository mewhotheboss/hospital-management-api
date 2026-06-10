<?php

session_start();

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type");

require __DIR__ . "/../config/database.php";

if (!isset($_SESSION['users'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Unauthorized"
    ]);
    exit;
}

$requestMethod = $_SERVER['REQUEST_METHOD'];

$request = $_SERVER['REQUEST_URI'];

$baseUri = "/hosp/api/v1";
$path = str_replace($baseUri, "", $request);

$parts = explode("/", trim($path, "/"));

$role = $_SESSION['users']['role_name'];

if ($role !== "admin") {
    echo json_encode([
        "status" => "error",
        "message" => "Forbidden"
    ]);
    exit;
}

if($requestMethod === "POST") {
    echo json_encode([
        "status" => "error",
        "message" => "Method not allowed"
    ]);
    exit;
}

// get all users
if ($requestMethod === "GET" && $parts[0] === "people" && $parts[1] === "users") {

    $stmt = $conn->prepare("
        SELECT 
            users.id,
            users.name,
            users.email,
            roles.role_name
        FROM users
        JOIN roles ON users.role_id = roles.id
    ");

    $stmt->execute();

    $result = $stmt->get_result();

    $users = [];

    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $users
    ]);

    exit;
}

// get single user by id
if ($requestMethod === "GET" && $parts[0] === "people" && $parts[1] === "user" && isset($parts[2])) {

    $id = (int) $parts[2];

    $stmt = $conn->prepare("
        SELECT 
            users.id,
            users.name,
            users.email,
            roles.role_name
        FROM users
        JOIN roles ON users.role_id = roles.id
        WHERE users.id = ?
    ");

    $stmt->bind_param("i", $id);

    $stmt->execute();

    $result = $stmt->get_result();

    $user = $result->fetch_assoc();

    if ($user) {

        echo json_encode([
            "status" => "success",
            "data" => $user
        ]);
    } else {

        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
    }

    exit;
}

// update user by id
if ($requestMethod === "PUT" && $parts[0] === "people" && $parts[1] === "user" && isset($parts[2])) {

    $id = (int) $parts[2];

    $data = json_decode(file_get_contents("php://input"), true);
    
    $check = $conn->prepare("SELECT name, email, role_id FROM users WHERE id = ?");
    $check->bind_param("i", $id);
    $check->execute();

    $result = $check->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);

        exit;
    }

    $current = $result->fetch_assoc();    

    $name = isset($data['name'])
        ? trim($data['name'])
        : $current['name'];

    $email = isset($data['email'])
        ? trim($data['email'])
        : $current['email'];

    $role_id = isset($data['role_id'])
        ? (int)$data['role_id']
        : (int)$current['role_id'];    

    if (
        $current['name'] === $name &&
        $current['email'] === $email &&
        (int)$current['role_id'] === $role_id
    ) {

        echo json_encode([
            "status" => "success",
            "message" => "No changes made"
        ]);

        exit;
    }    

    $roleCheck = $conn->prepare("SELECT id FROM roles WHERE id = ?");
    $roleCheck->bind_param("i", $role_id);
    $roleCheck->execute();

    $roleResult = $roleCheck->get_result();

    if ($roleResult->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid role_id"
        ]);

        exit;
    }    

    $stmt = $conn->prepare("
        UPDATE users
        SET name = ?, email = ?, role_id = ?
        WHERE id = ?
    ");

    $stmt->bind_param("ssii", $name, $email, $role_id, $id);

    $stmt->execute();

    echo json_encode([
        "status" => "success",
        "message" => "User updated successfully"
    ]);

    exit;
}

// delete user by id
if ($requestMethod === "DELETE" && $parts[0] === "people" && $parts[1] === "user" && isset($parts[2])) {

    $id = (int) $parts[2];

    $check = $conn->prepare("SELECT name, email, role_id FROM users WHERE id = ?");
    $check->bind_param("i", $id);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "User not found"
        ]);
        exit;
    }

    $stmt = $conn->prepare("
        DELETE FROM users
        WHERE id = ?
    ");

    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "User deleted successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete user"
        ]);
    }

    exit;
}

echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
