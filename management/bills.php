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
if ($role !== "admin" && $role !== "receptionist" && $role !== "patient" && $role !== "doctor") {
    echo json_encode([
        "status" => "error",
        "message" => "Forbidden"
    ]);
    exit;
}

// create bill
if (
    $requestMethod === "POST" &&
    $parts[0] === "management" &&
    $parts[1] === "bills"
) {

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
            "message" => "Invalid JSON"
        ]);
        exit;
    }

    $appointment_id = (int)($data['appointment_id'] ?? 0);

    $medicine_fee = (float)($data['medicine_fee'] ?? 0);
    $test_fee = (float)($data['test_fee'] ?? 0);

    $payment_status = $data['payment_status'] ?? 'unpaid';
    $payment_method = $data['payment_method'] ?? null;

    $created_by = $_SESSION['users']['id'];

    if (!$appointment_id) {
        echo json_encode([
            "status" => "error",
            "message" => "Appointment ID required"
        ]);
        exit;
    }

    $stmt = $conn->prepare("
        SELECT *
        FROM appointments
        WHERE id = ?
    ");
    $stmt->bind_param("i", $appointment_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Appointment not found"
        ]);
        exit;
    }

    $appointment = $result->fetch_assoc();

    $patient_id = $appointment['patient_id'];
    $doctor_id = $appointment['doctor_id'];

    // check doctor exists and get consultation fee
    $docStmt = $conn->prepare("
        SELECT consultation_fee
        FROM doctors
        WHERE user_id = ?
    ");
    $docStmt->bind_param("i", $doctor_id);
    $docStmt->execute();
    $docResult = $docStmt->get_result();

    if ($docResult->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Doctor not found"
        ]);
        exit;
    }

    $doctor = $docResult->fetch_assoc();
    $consultation_fee = (float)$doctor['consultation_fee'];

    $check = $conn->prepare("
        SELECT id
        FROM bills
        WHERE appointment_id = ?
    ");
    $check->bind_param("i", $appointment_id);
    $check->execute();

    if ($check->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Bill already exists for this appointment"
        ]);
        exit;
    }

    $stmt = $conn->prepare("
        INSERT INTO bills
        (
            appointment_id,
            patient_id,
            doctor_id,
            consultation_fee,
            medicine_fee,
            test_fee,
            payment_status,
            payment_method,
            created_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "iiidddssi",
        $appointment_id,
        $patient_id,
        $doctor_id,
        $consultation_fee,
        $medicine_fee,
        $test_fee,
        $payment_status,
        $payment_method,
        $created_by
    );

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Bill created successfully",
            "bill_id" => $conn->insert_id,
            "consultation_fee" => $consultation_fee
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to create bill"
        ]);
    }

    exit;
}

// get all bills
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "bills" &&
    !isset($parts[2])
) {

    $user_id = $_SESSION['users']['id'];

    if ($role === "admin" || $role === "receptionist") {

        $stmt = $conn->prepare("
            SELECT b.*, 
                   u1.name AS patient_name,
                   u2.name AS doctor_name
            FROM bills b
            JOIN users u1 ON b.patient_id = u1.id
            JOIN users u2 ON b.doctor_id = u2.id
            ORDER BY b.id DESC
        ");

    }

    elseif ($role === "doctor") {

        $stmt = $conn->prepare("
            SELECT b.*, 
                   u1.name AS patient_name,
                   u2.name AS doctor_name
            FROM bills b
            JOIN users u1 ON b.patient_id = u1.id
            JOIN users u2 ON b.doctor_id = u2.id
            WHERE b.doctor_id = ?
            ORDER BY b.id DESC
        ");

        $stmt->bind_param("i", $user_id);
    }

    elseif ($role === "patient") {

        $stmt = $conn->prepare("
            SELECT b.*, 
                   u1.name AS patient_name,
                   u2.name AS doctor_name
            FROM bills b
            JOIN users u1 ON b.patient_id = u1.id
            JOIN users u2 ON b.doctor_id = u2.id
            WHERE b.patient_id = ?
            ORDER BY b.id DESC
        ");

        $stmt->bind_param("i", $user_id);
    }

    else {
        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $bills = [];

    while ($row = $result->fetch_assoc()) {
        $bills[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $bills
    ]);

    exit;
}

// get single bill
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "bill" &&
    isset($parts[2])
) {

    $bill_id = (int)$parts[2];
    $user_id = $_SESSION['users']['id'];

    $stmt = $conn->prepare("
        SELECT b.*, 
               u1.name AS patient_name,
               u2.name AS doctor_name
        FROM bills b
        JOIN users u1 ON b.patient_id = u1.id
        JOIN users u2 ON b.doctor_id = u2.id
        WHERE b.id = ?
    ");

    $stmt->bind_param("i", $bill_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Bill not found"
        ]);
        exit;
    }

    $bill = $result->fetch_assoc();

    if ($role === "admin" || $role === "receptionist") {

        echo json_encode([
            "status" => "success",
            "data" => $bill
        ]);
        exit;
    }

    // DOCTOR ONLY OWN
    if ($role === "doctor" && $bill['doctor_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    // PATIENT ONLY OWN
    if ($role === "patient" && $bill['patient_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    echo json_encode([
        "status" => "success",
        "data" => $bill
    ]);

    exit;
}

// update bill
if (
    $requestMethod === "PUT" &&
    $parts[0] === "management" &&
    $parts[1] === "bill" &&
    isset($parts[2])
) {

    $bill_id = (int)$parts[2];

    if (
        $role !== "admin" &&
        $role !== "receptionist"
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
            "message" => "Invalid JSON"
        ]);
        exit;
    }

    $checkStmt = $conn->prepare("
        SELECT *
        FROM bills
        WHERE id = ?
    ");

    $checkStmt->bind_param("i", $bill_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Bill not found"
        ]);
        exit;
    }

    $bill = $result->fetch_assoc();

    $medicine_fee = isset($data['medicine_fee'])
        ? (float)$data['medicine_fee']
        : $bill['medicine_fee'];

    $test_fee = isset($data['test_fee'])
        ? (float)$data['test_fee']
        : $bill['test_fee'];

    $payment_status = $data['payment_status']
        ?? $bill['payment_status'];

    $payment_method = $data['payment_method']
        ?? $bill['payment_method'];

    // update bill
    $stmt = $conn->prepare("
        UPDATE bills
        SET
            medicine_fee = ?,
            test_fee = ?,
            payment_status = ?,
            payment_method = ?
        WHERE id = ?
    ");

    $stmt->bind_param(
        "ddssi",
        $medicine_fee,
        $test_fee,
        $payment_status,
        $payment_method,
        $bill_id
    );

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Bill updated successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to update bill"
        ]);
    }

    exit;
}

// delete bill
if (
    $requestMethod === "DELETE" &&
    $parts[0] === "management" &&
    $parts[1] === "bill" &&
    isset($parts[2])
) {

    if ($role !== "admin") {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    $bill_id = (int)$parts[2];

    $checkStmt = $conn->prepare("
        SELECT id
        FROM bills
        WHERE id = ?
    ");

    $checkStmt->bind_param("i", $bill_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Bill not found"
        ]);
        exit;
    }

    // delete bill
    $stmt = $conn->prepare("
        DELETE FROM bills
        WHERE id = ?
    ");

    $stmt->bind_param("i", $bill_id);

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Bill deleted successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete bill"
        ]);
    }

    exit;
}

// fallback
echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
