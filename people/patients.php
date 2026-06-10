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
if ($role !== "admin" && $role !== "receptionist" && $role !== "patient") {
    echo json_encode([
        "status" => "error",
        "message" => "Forbidden"
    ]);
    exit;
}

// create patient
if (
    $requestMethod === "POST" &&
    $parts[0] === "people" &&
    $parts[1] === "patients"
) {

    $role = $_SESSION['users']['role_name'];

    // only admin + receptionist
    if ($role !== "admin" && $role !== "receptionist") {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON input"
        ]);

        exit;
    }

    $name = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    // role auto detect/create
    $patientRole = strtolower(trim($data['role'] ?? 'patient'));

    $phone = trim($data['phone'] ?? '');
    $gender = trim($data['gender'] ?? '');
    $date_of_birth = $data['date_of_birth'] ?? null;
    $blood_group = trim($data['blood_group'] ?? '');
    $address = trim($data['address'] ?? '');

    $created_by = $_SESSION['users']['id'];

    if (!$name || !$email || !$password || !$patientRole) {

        echo json_encode([
            "status" => "error",
            "message" => "Required fields missing"
        ]);

        exit;
    }

    // role auto fetch or create
    $roleStmt = $conn->prepare("
        SELECT id
        FROM roles
        WHERE role_name = ?
    ");

    $roleStmt->bind_param("s", $patientRole);

    $roleStmt->execute();

    $roleResult = $roleStmt->get_result();

    if ($roleResult->num_rows > 0) {

        $role_id = $roleResult->fetch_assoc()['id'];

    } else {

        $insertRole = $conn->prepare("
            INSERT INTO roles (role_name)
            VALUES (?)
        ");

        $insertRole->bind_param("s", $patientRole);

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

    $checkEmail = $conn->prepare("
        SELECT id
        FROM users
        WHERE email = ?
    ");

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
            INSERT INTO users
            (name, email, password, role_id)
            VALUES (?, ?, ?, ?)
        ");

        $userStmt->bind_param(
            "sssi",
            $name,
            $email,
            $hashedPassword,
            $role_id
        );

        $userStmt->execute();

        // users.id
        $user_id = $conn->insert_id;

        // create patient
        if ($patientRole === "patient") {

            $patientStmt = $conn->prepare("
                INSERT INTO patients
                (
                    user_id,
                    phone,
                    gender,
                    date_of_birth,
                    blood_group,
                    address,
                    created_by
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $patientStmt->bind_param(
                "isssssi",
                $user_id,
                $phone,
                $gender,
                $date_of_birth,
                $blood_group,
                $address,
                $created_by
            );

            $patientStmt->execute();
        }

        $conn->commit();

        echo json_encode([
            "status" => "success",
            "message" => "Patient created successfully",
            "user_id" => $user_id,
            "role_id" => $role_id
        ]);

    } catch (Exception $e) {

        $conn->rollback();

        echo json_encode([
            "status" => "error",
            "message" => "Failed to create patient",
            "error" => $e->getMessage()
        ]);
    }

    exit;
}

// get all patients
if (
    $requestMethod === "GET" &&
    $parts[0] === "people" &&
    $parts[1] === "patients"
) {

    // only admin + receptionist
    if ($role !== "admin" && $role !== "receptionist") {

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

            p.phone,
            p.gender,
            p.date_of_birth,
            p.blood_group,
            p.address,
            p.created_at

        FROM patients p

        JOIN users u
            ON p.user_id = u.id

        JOIN roles r
            ON u.role_id = r.id

        ORDER BY u.id DESC
    ");

    $stmt->execute();

    $result = $stmt->get_result();

    $patients = [];

    while ($row = $result->fetch_assoc()) {
        $patients[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $patients
    ]);

    exit;
}

// get single patient, also patient can see own profile
if (
    $requestMethod === "GET" &&
    $parts[0] === "people" &&
    $parts[1] === "patient" &&
    isset($parts[2])
) {

    // users.id
    $user_id = (int)$parts[2];

    $loggedInUserId = $_SESSION['users']['id'];

    // patient can only see own profile
    if (
        $role === "patient" &&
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

            p.phone,
            p.gender,
            p.date_of_birth,
            p.blood_group,
            p.address,
            p.created_at

        FROM patients p

        JOIN users u
            ON p.user_id = u.id

        JOIN roles r
            ON u.role_id = r.id

        WHERE p.user_id = ?
    ");

    $stmt->bind_param("i", $user_id);

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Patient not found"
        ]);

        exit;
    }

    $patient = $result->fetch_assoc();

    echo json_encode([
        "status" => "success",
        "data" => $patient
    ]);

    exit;
}

// update patient, also patient can update own profile
if (
    $requestMethod === "PUT" &&
    $parts[0] === "people" &&
    $parts[1] === "patient" &&
    isset($parts[2])
) {

    // users.id
    $user_id = (int)$parts[2];

    $loggedInUserId = $_SESSION['users']['id'];

    // patient can only update own profile
    if (
        $role === "patient" &&
        $loggedInUserId !== $user_id
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON input"
        ]);

        exit;
    }

    $stmt = $conn->prepare("
        SELECT
            p.user_id,
            p.phone,
            p.gender,
            p.date_of_birth,
            p.blood_group,
            p.address,

            u.name,
            u.email

        FROM patients p

        JOIN users u
            ON p.user_id = u.id

        WHERE p.user_id = ?
    ");

    $stmt->bind_param("i", $user_id);

    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Patient not found"
        ]);

        exit;
    }

    $current = $result->fetch_assoc();

    // users table
    $name = $data['name'] ?? $current['name'];
    $email = $data['email'] ?? $current['email'];

    // patients table
    $phone = $data['phone'] ?? $current['phone'];
    $gender = $data['gender'] ?? $current['gender'];
    $date_of_birth = $data['date_of_birth'] ?? $current['date_of_birth'];
    $blood_group = $data['blood_group'] ?? $current['blood_group'];
    $address = $data['address'] ?? $current['address'];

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

        // update patients table
        $patientStmt = $conn->prepare("
            UPDATE patients
            SET
                phone = ?,
                gender = ?,
                date_of_birth = ?,
                blood_group = ?,
                address = ?
            WHERE user_id = ?
        ");

        $patientStmt->bind_param(
            "sssssi",
            $phone,
            $gender,
            $date_of_birth,
            $blood_group,
            $address,
            $user_id
        );

        $patientStmt->execute();

        $conn->commit();

        echo json_encode([
            "status" => "success",
            "message" => "Patient updated successfully"
        ]);

    } catch (Exception $e) {

        $conn->rollback();

        echo json_encode([
            "status" => "error",
            "message" => "Update failed",
            "error" => $e->getMessage()
        ]);
    }

    exit;
}

// delete patient, also delete user in users table, ON DELETE CASCADE will auto delete patient record
if (
    $requestMethod === "DELETE" &&
    $parts[0] === "people" &&
    $parts[1] === "patient" &&
    isset($parts[2])
) {

    // only admin
    if ($role !== "admin") {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    // users.id
    $user_id = (int)$parts[2];

    $checkStmt = $conn->prepare("
        SELECT user_id
        FROM patients
        WHERE user_id = ?
    ");

    $checkStmt->bind_param("i", $user_id);

    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Patient not found"
        ]);

        exit;
    }

    // delete user, ON DELETE CASCADE will auto delete patient record
    $deleteStmt = $conn->prepare("
        DELETE FROM users
        WHERE id = ?
    ");

    $deleteStmt->bind_param("i", $user_id);

    if ($deleteStmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Patient deleted successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete patient"
        ]);
    }

    exit;
}

// fallback
echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
