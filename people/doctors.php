<?php

session_start();

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type");

require __DIR__ . "/../config/database.php";

// auth check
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

// only admin allowed
if ($role !== "admin" && $role !== "doctor") {
    echo json_encode([
        "status" => "error",
        "message" => "Forbidden"
    ]);
    exit;
}

// create doctor, also create user in users table with role = doctor
if ($requestMethod === "POST" && $parts[0] === "people" && $parts[1] === "doctors") {

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON input"
        ]);
        exit;
    }

    // input
    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';
    $role = strtolower(trim($data['role'] ?? 'doctor')); // 🔥 NEW

    $department = trim($data['department'] ?? '');
    $specialization = trim($data['specialization'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $gender = trim($data['gender'] ?? '');
    $experience_years = (int)($data['experience_years'] ?? 0);
    $consultation_fee = (float)($data['consultation_fee'] ?? 0);

    $created_by = $_SESSION['users']['id'];

    if (!$name || !$email || !$password || !$role) {
        echo json_encode([
            "status" => "error",
            "message" => "Required fields missing"
        ]);
        exit;
    }

    // auto fetch role or create if not exists
    $roleStmt = $conn->prepare("SELECT id FROM roles WHERE role_name = ?");
    $roleStmt->bind_param("s", $role);
    $roleStmt->execute();
    $roleResult = $roleStmt->get_result();

    if ($roleResult->num_rows > 0) {
        $role_id = $roleResult->fetch_assoc()['id'];
    } else {

        $insertRole = $conn->prepare("INSERT INTO roles (role_name) VALUES (?)");
        $insertRole->bind_param("s", $role);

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

    $roleStmt->close();

    // check email
    $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $checkEmail->bind_param("s", $email);
    $checkEmail->execute();
    $emailResult = $checkEmail->get_result();

    if ($emailResult->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Email already exists"
        ]);
        exit;
    }

    $conn->begin_transaction();

    try {

        // create user
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        $userStmt = $conn->prepare("
            INSERT INTO users (name, email, password, role_id)
            VALUES (?, ?, ?, ?)
        ");

        $userStmt->bind_param("sssi", $name, $email, $hashedPassword, $role_id);
        $userStmt->execute();

        $user_id = $conn->insert_id;

        // create doctor ONLY if role = doctor
        if ($role === "doctor") {

            $docStmt = $conn->prepare("
                INSERT INTO doctors 
                (user_id, department, specialization, phone, gender, experience_years, consultation_fee, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $docStmt->bind_param(
                "issssidi",
                $user_id,
                $department,
                $specialization,
                $phone,
                $gender,
                $experience_years,
                $consultation_fee,
                $created_by
            );

            $docStmt->execute();
        }

        $conn->commit();

        echo json_encode([
            "status" => "success",
            "message" => "User created successfully",
            "user_id" => $user_id,
            "role_id" => $role_id
        ]);
    } catch (Exception $e) {

        $conn->rollback();

        echo json_encode([
            "status" => "error",
            "message" => "Failed to create user",
            "error" => $e->getMessage()
        ]);
    }

    exit;
}

// get all doctors
if (
    $requestMethod === "GET" &&
    $parts[0] === "people" &&
    $parts[1] === "doctors"
) {

    $stmt = $conn->prepare("
        SELECT
            u.id AS user_id,
            u.name,
            u.email,

            r.role_name,

            d.department,
            d.specialization,
            d.phone,
            d.gender,
            d.experience_years,
            d.consultation_fee,
            d.created_at

        FROM doctors d

        JOIN users u
            ON d.user_id = u.id

        JOIN roles r
            ON u.role_id = r.id

        ORDER BY u.id DESC
    ");

    $stmt->execute();

    $result = $stmt->get_result();

    $doctors = [];

    while ($row = $result->fetch_assoc()) {
        $doctors[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $doctors
    ]);

    exit;
}

// get single doctor by user_id
if (
    $requestMethod === "GET" &&
    $parts[0] === "people" &&
    $parts[1] === "doctor" &&
    isset($parts[2])
) {

    // users.id
    $user_id = (int)$parts[2];
    $loggedInUserId = $_SESSION['users']['id'];

    if (
        $role === "doctor" &&
        $loggedInUserId !== $user_id
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $stmt = $conn->prepare("
        SELECT
            u.id AS user_id,
            u.name,
            u.email,

            r.role_name,

            d.department,
            d.specialization,
            d.phone,
            d.gender,
            d.experience_years,
            d.consultation_fee,
            d.created_at

        FROM doctors d

        JOIN users u
            ON d.user_id = u.id

        JOIN roles r
            ON u.role_id = r.id

        WHERE d.user_id = ?
    ");

    $stmt->bind_param("i", $user_id);

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Doctor not found"
        ]);

        exit;
    }

    $doctor = $result->fetch_assoc();

    echo json_encode([
        "status" => "success",
        "data" => $doctor
    ]);

    exit;
}

// update doctor, also update user in users table
if (
    $requestMethod === "PUT" &&
    $parts[0] === "people" &&
    $parts[1] === "doctor" &&
    isset($parts[2])
) {

    // this is users.id
    $user_id = (int)$parts[2];

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON input"
        ]);
        exit;
    }

    // get current doctor + user data
    $stmt = $conn->prepare("
        SELECT 
            d.user_id,
            d.department,
            d.specialization,
            d.phone,
            d.gender,
            d.experience_years,
            d.consultation_fee,

            u.name,
            u.email

        FROM doctors d
        JOIN users u 
            ON d.user_id = u.id

        WHERE d.user_id = ?
    ");

    $stmt->bind_param("i", $user_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Doctor not found"
        ]);
        exit;
    }

    $current = $result->fetch_assoc();

    // users table
    $name = $data['name'] ?? $current['name'];
    $email = $data['email'] ?? $current['email'];

    // doctors table
    $department = $data['department'] ?? $current['department'];
    $specialization = $data['specialization'] ?? $current['specialization'];
    $phone = $data['phone'] ?? $current['phone'];
    $gender = $data['gender'] ?? $current['gender'];
    $experience_years = $data['experience_years'] ?? $current['experience_years'];
    $consultation_fee = $data['consultation_fee'] ?? $current['consultation_fee'];

    $conn->begin_transaction();

    try {

        // update users table
        $userStmt = $conn->prepare("
            UPDATE users
            SET
                name = ?,
                email = ?
            WHERE id = ?
        ");

        $userStmt->bind_param(
            "ssi",
            $name,
            $email,
            $user_id
        );

        $userStmt->execute();

        // update doctors table
        $doctorStmt = $conn->prepare("
            UPDATE doctors
            SET
                department = ?,
                specialization = ?,
                phone = ?,
                gender = ?,
                experience_years = ?,
                consultation_fee = ?
            WHERE user_id = ?
        ");

        $doctorStmt->bind_param(
            "ssssidi",
            $department,
            $specialization,
            $phone,
            $gender,
            $experience_years,
            $consultation_fee,
            $user_id
        );

        $doctorStmt->execute();

        $conn->commit();

        echo json_encode([
            "status" => "success",
            "message" => "Doctor updated successfully"
        ]);
    } catch (Exception $e) {

        // undo everything if error
        $conn->rollback();

        echo json_encode([
            "status" => "error",
            "message" => "Update failed",
            "error" => $e->getMessage()
        ]);
    }

    exit;
}

// delete doctor, also delete user in users table, ON DELETE CASCADE will auto delete doctor record
if (
    $requestMethod === "DELETE" &&
    $parts[0] === "people" &&
    $parts[1] === "doctor" &&
    isset($parts[2])
) {

    // users.id
    $user_id = (int)$parts[2];

    // check doctor exists
    $checkStmt = $conn->prepare("
        SELECT d.user_id
        FROM doctors d
        WHERE d.user_id = ?
    ");

    $checkStmt->bind_param("i", $user_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Doctor not found"
        ]);

        exit;
    }

    // delete from users table
    // doctors table will auto delete because of ON DELETE CASCADE
    $deleteStmt = $conn->prepare("
        DELETE FROM users
        WHERE id = ?
    ");

    $deleteStmt->bind_param("i", $user_id);

    if ($deleteStmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Doctor deleted successfully"
        ]);
    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete doctor"
        ]);
    }

    exit;
}

// fallback
echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
