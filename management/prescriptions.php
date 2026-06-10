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

// create prescription
if (
    $requestMethod === "POST" &&
    $parts[0] === "management" &&
    $parts[1] === "prescriptions"
) {

    if (
        $role !== "admin" &&
        $role !== "doctor"
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $loggedInUserId = $_SESSION['users']['id'];

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON"
        ]);

        exit;
    }

    $appointment_id = (int)($data['appointment_id'] ?? 0);

    $symptoms = trim($data['symptoms'] ?? '');
    $diagnosis = trim($data['diagnosis'] ?? '');
    $medications = trim($data['medications'] ?? '');
    $advice = trim($data['advice'] ?? '');

    if (!$appointment_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Appointment ID required"
        ]);

        exit;
    }

    // ceck appointment exists
    $appointmentStmt = $conn->prepare("
        SELECT *
        FROM appointments
        WHERE id = ?
    ");

    $appointmentStmt->bind_param("i", $appointment_id);
    $appointmentStmt->execute();

    $appointmentResult = $appointmentStmt->get_result();

    if ($appointmentResult->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Appointment not found"
        ]);

        exit;
    }

    $appointment = $appointmentResult->fetch_assoc();


    // appointment status must be completed to create prescription
    if ($appointment['status'] !== 'completed') {

        echo json_encode([
            "status" => "error",
            "message" => "Prescription can only be created for completed appointments"
        ]);

        exit;
    }

    // doctor can create only own prescription
    if (
        $role === "doctor" &&
        $appointment['doctor_id'] != $loggedInUserId
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    // prevent duplicate prescription for same appointment
    $checkPrescription = $conn->prepare("
        SELECT id
        FROM prescriptions
        WHERE appointment_id = ?
    ");

    $checkPrescription->bind_param("i", $appointment_id);
    $checkPrescription->execute();

    if ($checkPrescription->get_result()->num_rows > 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Prescription already exists for this appointment"
        ]);

        exit;
    }

    // auto get doctor_id and patient_id from appointment
    $doctor_id = $appointment['doctor_id'];
    $patient_id = $appointment['patient_id'];

    // create prescription
    $stmt = $conn->prepare("
        INSERT INTO prescriptions
        (
            appointment_id,
            doctor_id,
            patient_id,
            symptoms,
            diagnosis,
            medications,
            advice
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "iiissss",
        $appointment_id,
        $doctor_id,
        $patient_id,
        $symptoms,
        $diagnosis,
        $medications,
        $advice
    );

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Prescription created successfully",
            "prescription_id" => $conn->insert_id
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to create prescription"
        ]);
    }

    exit;
}

// get all prescriptions
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "prescriptions" &&
    !isset($parts[2])
) {

    $user_id = $_SESSION['users']['id'];

    if ($role === "admin" || $role === "receptionist") {

        $stmt = $conn->prepare("
            SELECT 
                pr.*,
                u1.name AS doctor_name,
                u2.name AS patient_name
            FROM prescriptions pr
            JOIN users u1 ON pr.doctor_id = u1.id
            JOIN users u2 ON pr.patient_id = u2.id
            ORDER BY pr.id DESC
        ");

    } else {

        $stmt = $conn->prepare("
            SELECT 
                pr.*,
                u1.name AS doctor_name,
                u2.name AS patient_name
            FROM prescriptions pr
            JOIN users u1 ON pr.doctor_id = u1.id
            JOIN users u2 ON pr.patient_id = u2.id
            WHERE pr.doctor_id = ? OR pr.patient_id = ?
            ORDER BY pr.id DESC
        ");

        $stmt->bind_param("ii", $user_id, $user_id);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $data = [];

    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $data
    ]);

    exit;
}

// get single prescription
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "prescription" &&
    isset($parts[2])
) {

    $prescription_id = (int)$parts[2];
    $user_id = $_SESSION['users']['id'];

    $stmt = $conn->prepare("
        SELECT 
            pr.*,
            u1.name AS doctor_name,
            u2.name AS patient_name
        FROM prescriptions pr
        JOIN users u1 ON pr.doctor_id = u1.id
        JOIN users u2 ON pr.patient_id = u2.id
        WHERE pr.id = ?
    ");

    $stmt->bind_param("i", $prescription_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Prescription not found"
        ]);

        exit;
    }

    $prescription = $result->fetch_assoc();

    if ($role === "admin" || $role === "receptionist") {

        echo json_encode([
            "status" => "success",
            "data" => $prescription
        ]);
        exit;
    }

    // doctor only own
    if ($role === "doctor" && $prescription['doctor_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    // patient only own
    if ($role === "patient" && $prescription['patient_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    echo json_encode([
        "status" => "success",
        "data" => $prescription
    ]);

    exit;
}

// update prescription
if (
    $requestMethod === "PUT" &&
    $parts[0] === "management" &&
    $parts[1] === "prescription" &&
    isset($parts[2])
) {

    $prescription_id = (int)$parts[2];
    $loggedInUserId = $_SESSION['users']['id'];

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON"
        ]);

        exit;
    }

    // get existing prescription
    $stmt = $conn->prepare("
        SELECT *
        FROM prescriptions
        WHERE id = ?
    ");

    $stmt->bind_param("i", $prescription_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Prescription not found"
        ]);

        exit;
    }

    $prescription = $result->fetch_assoc();


    // ADMIN full access
    if ($role === "admin") {
        // allowed
    }

    // DOCTOR only own prescription
    elseif ($role === "doctor") {

        if ($prescription['doctor_id'] != $loggedInUserId) {

            echo json_encode([
                "status" => "error",
                "message" => "Forbidden"
            ]);

            exit;
        }

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $symptoms = $data['symptoms'] ?? $prescription['symptoms'];
    $diagnosis = $data['diagnosis'] ?? $prescription['diagnosis'];
    $medications = $data['medications'] ?? $prescription['medications'];
    $advice = $data['advice'] ?? $prescription['advice'];

    $updateStmt = $conn->prepare("
        UPDATE prescriptions
        SET 
            symptoms = ?,
            diagnosis = ?,
            medications = ?,
            advice = ?
        WHERE id = ?
    ");

    $updateStmt->bind_param(
        "ssssi",
        $symptoms,
        $diagnosis,
        $medications,
        $advice,
        $prescription_id
    );

    if ($updateStmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Prescription updated successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to update prescription"
        ]);
    }

    exit;
}

// delete prescription
if (
    $requestMethod === "DELETE" &&
    $parts[0] === "management" &&
    $parts[1] === "prescription" &&
    isset($parts[2])
) {

    if ($role !== "admin") {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $prescription_id = (int)$parts[2];

    // check prescription exists
    $checkStmt = $conn->prepare("
        SELECT id
        FROM prescriptions
        WHERE id = ?
    ");

    $checkStmt->bind_param("i", $prescription_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Prescription not found"
        ]);

        exit;
    }

    // delete prescription
    $deleteStmt = $conn->prepare("
        DELETE FROM prescriptions
        WHERE id = ?
    ");

    $deleteStmt->bind_param("i", $prescription_id);

    if ($deleteStmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Prescription deleted successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete prescription"
        ]);
    }

    exit;
}

// fallback
echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
