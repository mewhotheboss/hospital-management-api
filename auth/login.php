<?php

session_start();

// set response headers
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type");

require __DIR__ . "/../config/database.php";

// request method check
if ($_SERVER['REQUEST_METHOD'] !== "POST") {
    echo json_encode([
        "status" => "error",
        "message" => "Only POST request allowed"
    ]);
    exit;
}

// get JSON input
$data = json_decode(file_get_contents("php://input"), true);

$email = $data['email'] ?? '';
$password = $data['password'] ?? '';

// sanitize email input
$email = filter_var($email, FILTER_SANITIZE_EMAIL);

// check required fields
if (!$email || !$password) {
    echo json_encode([
        "status" => "error",
        "message" => "Email and password are required"
    ]);
    exit;
}

// validate email format
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid email format"
    ]);
    exit;
}

// find user by email
$stmt = $conn->prepare("
    SELECT 
        users.id, 
        users.name, 
        users.email, 
        users.password, 
        users.role_id,
        roles.role_name
    FROM users
    JOIN roles ON users.role_id = roles.id
    WHERE users.email = ?
");

$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid email or password"
    ]);
    exit;
}

$user = $result->fetch_assoc();

// verify password
if (!password_verify($password, $user['password'])) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid email or password"
    ]);
    exit;
}

$_SESSION['users'] = [
    "id" => $user['id'],
    "name" => $user['name'],
    "email" => $user['email'],
    "role_name" => $user['role_name']
];

// success response
echo json_encode([
    "status" => "success",
    "message" => "Login successful",
    "user" => $_SESSION['users']
]);

$stmt->close();
$conn->close();

?>