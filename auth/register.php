<?php

// set response headers
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

require __DIR__ . "/../config/database.php";

if ($_SERVER['REQUEST_METHOD'] !== "POST") {
    echo json_encode([
        "status" => "error",
        "message" => "Only POST request allowed"
    ]);
    exit;
}

// get JSON input
$data = json_decode(file_get_contents("php://input"), true);

// trim inputs
$name = trim($data['name'] ?? '');
$email = trim($data['email'] ?? '');
$password = trim($data['password'] ?? '');
$role = trim($data['role'] ?? '');

// check empty fields
if (!$name || !$email || !$password || !$role) {
    echo json_encode([
        "status" => "error",
        "message" => "All fields are required"
    ]);
    exit;
}

// email format validation
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid email format"
    ]);
    exit;
}

// Gmail only restriction
if (!preg_match("/@gmail\.com$/", $email)) {
    echo json_encode([
        "status" => "error",
        "message" => "Only Gmail addresses are allowed"
    ]);
    exit;
}

// password security check
// if (strlen($password) < 6) {
//     echo json_encode([
//         "status" => "error",
//         "message" => "Password must be at least 6 characters"
//     ]);
//     exit;
// }

// check duplicate email
$checkStmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
$checkStmt->bind_param("s", $email);
$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Email already registered"
    ]);
    $checkStmt->close();
    exit;
}
$checkStmt->close();

// hash password
$hashPassword = password_hash($password, PASSWORD_DEFAULT);

// normalize role
$roleName = strtolower($role);

// check role exists
$roleStmt = $conn->prepare("SELECT id FROM roles WHERE role_name = ?");
$roleStmt->bind_param("s", $roleName);
$roleStmt->execute();
$roleResult = $roleStmt->get_result();

if ($roleResult->num_rows > 0) {
    $roleRow = $roleResult->fetch_assoc();
    $role_id = $roleRow['id'];
    $roleStmt->close();
} else {
    $roleStmt->close();

    // create new role
    $insertRole = $conn->prepare("INSERT INTO roles (role_name) VALUES (?)");
    $insertRole->bind_param("s", $roleName);

    if ($insertRole->execute()) {
        $role_id = $conn->insert_id;
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Role creation failed"
        ]);
        exit;
    }
    $insertRole->close();
}

// insert user
$stmt = $conn->prepare("INSERT INTO users (name, email, password, role_id) VALUES (?, ?, ?, ?)");
$stmt->bind_param("sssi", $name, $email, $hashPassword, $role_id);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "User registered successfully"
    ]);
} else {
    echo json_encode([
        "status" => "error",
        "message" => "User registration failed"
    ]);
}

$stmt->close();
$conn->close();

?>