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

// create appointment
if (
    $requestMethod === "POST" &&
    $parts[0] === "management" &&
    $parts[1] === "appointments"
) {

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
            "message" => "Invalid JSON"
        ]);
        exit;
    }

    // inputs
    $patient_id = (int)($data['patient_id'] ?? 0);
    $doctor_id = (int)($data['doctor_id'] ?? 0);

    $appointment_date = $data['appointment_date'] ?? '';
    $appointment_time = $data['appointment_time'] ?? '';

    $problem = trim($data['problem'] ?? '');

    $status = $data['status'] ?? 'pending';

    $created_by = $_SESSION['users']['id'];

    // validation
    if (!$patient_id || !$doctor_id || !$appointment_date || !$appointment_time) {

        echo json_encode([
            "status" => "error",
            "message" => "Required fields missing"
        ]);
        exit;
    }

    // check patient exists
    $patientCheck = $conn->prepare("
        SELECT user_id FROM patients WHERE user_id = ?
    ");
    $patientCheck->bind_param("i", $patient_id);
    $patientCheck->execute();

    if ($patientCheck->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid patient"
        ]);
        exit;
    }

    // check doctor exists
    $doctorCheck = $conn->prepare("
        SELECT user_id FROM doctors WHERE user_id = ?
    ");
    $doctorCheck->bind_param("i", $doctor_id);
    $doctorCheck->execute();

    if ($doctorCheck->get_result()->num_rows === 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid doctor"
        ]);
        exit;
    }

    // check doctor slot
    $slotCheck = $conn->prepare("
        SELECT id FROM appointments
        WHERE doctor_id = ?
        AND appointment_date = ?
        AND appointment_time = ?
        AND status != 'cancelled'
    ");
    $slotCheck->bind_param("iss", $doctor_id, $appointment_date, $appointment_time);
    $slotCheck->execute();

    if ($slotCheck->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Doctor already booked at this time"
        ]);
        exit;
    }

    // check patient slot
    $patientSlot = $conn->prepare("
        SELECT id FROM appointments
        WHERE patient_id = ?
        AND appointment_date = ?
        AND appointment_time = ?
        AND status != 'cancelled'
    ");
    $patientSlot->bind_param("iss", $patient_id, $appointment_date, $appointment_time);
    $patientSlot->execute();

    if ($patientSlot->get_result()->num_rows > 0) {
        echo json_encode([
            "status" => "error",
            "message" => "Patient already has appointment at this time"
        ]);
        exit;
    }

    // generate serial number
    $serialStmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM appointments
        WHERE doctor_id = ?
        AND appointment_date = ?
    ");
    $serialStmt->bind_param("is", $doctor_id, $appointment_date);
    $serialStmt->execute();

    $serial = $serialStmt->get_result()->fetch_assoc()['total'] + 1;

    // create appointment
    $stmt = $conn->prepare("
        INSERT INTO appointments
        (
            patient_id,
            doctor_id,
            appointment_date,
            appointment_time,
            status,
            problem,
            serial_number,
            created_by
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "iissssii",
        $patient_id,
        $doctor_id,
        $appointment_date,
        $appointment_time,
        $status,
        $problem,
        $serial,
        $created_by
    );

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Appointment created successfully",
            "appointment_id" => $conn->insert_id,
            "serial_number" => $serial
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to create appointment"
        ]);
    }

    exit;
}

// get all appointments (admin/receptionist) or own appointments (doctor/patient)
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "appointments"
) {

    $user_id = $_SESSION['users']['id'];

    // role check
    if ($role === "admin" || $role === "receptionist") {

        $stmt = $conn->prepare("
            SELECT
                a.*,
                pu.name AS patient_name,
                du.name AS doctor_name
            FROM appointments a
            JOIN users pu ON a.patient_id = pu.id
            JOIN users du ON a.doctor_id = du.id
            ORDER BY a.id DESC
        ");

        $stmt->execute();
        $result = $stmt->get_result();

    }

    // doctor
    else if ($role === "doctor") {

        $stmt = $conn->prepare("
            SELECT
                a.*,
                pu.name AS patient_name
            FROM appointments a
            JOIN users pu ON a.patient_id = pu.id
            WHERE a.doctor_id = ?
            ORDER BY a.id DESC
        ");

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
    }

    // patient
    else if ($role === "patient") {

        $stmt = $conn->prepare("
            SELECT
                a.*,
                du.name AS doctor_name
            FROM appointments a
            JOIN users du ON a.doctor_id = du.id
            WHERE a.patient_id = ?
            ORDER BY a.id DESC
        ");

        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
    }

    else {
        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    $appointments = [];

    while ($row = $result->fetch_assoc()) {
        $appointments[] = $row;
    }

    echo json_encode([
        "status" => "success",
        "data" => $appointments
    ]);

    exit;
}

// get single appointment with access control
if (
    $requestMethod === "GET" &&
    $parts[0] === "management" &&
    $parts[1] === "appointment" &&
    isset($parts[2])
) {

    $appointment_id = (int)$parts[2];
    $user_id = $_SESSION['users']['id'];

    // get appointment
    $stmt = $conn->prepare("
        SELECT
            a.*,
            p.name AS patient_name,
            d.name AS doctor_name
        FROM appointments a
        JOIN users p ON a.patient_id = p.id
        JOIN users d ON a.doctor_id = d.id
        WHERE a.id = ?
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

    if ($role === "admin" || $role === "receptionist") {

        echo json_encode([
            "status" => "success",
            "data" => $appointment
        ]);
        exit;
    }

    // DOCTOR only own appointment
    if ($role === "doctor" && $appointment['doctor_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    // PATIENT only own appointment
    if ($role === "patient" && $appointment['patient_id'] != $user_id) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);
        exit;
    }

    echo json_encode([
        "status" => "success",
        "data" => $appointment
    ]);

    exit;
}

// update appointment
if (
    $requestMethod === "PUT" &&
    $parts[0] === "management" &&
    $parts[1] === "appointment" &&
    isset($parts[2])
) {

    // appointments.id
    $appointment_id = (int)$parts[2];

    $loggedInUserId = $_SESSION['users']['id'];

    $data = json_decode(file_get_contents("php://input"), true);

    if (!$data) {

        echo json_encode([
            "status" => "error",
            "message" => "Invalid JSON"
        ]);

        exit;
    }

    // get current appointment details
    $checkStmt = $conn->prepare("
        SELECT *
        FROM appointments
        WHERE id = ?
    ");

    $checkStmt->bind_param("i", $appointment_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Appointment not found"
        ]);

        exit;
    }

    $current = $result->fetch_assoc();

    // doctor can update only own appointments
    if (
        $role === "doctor" &&
        $current['doctor_id'] != $loggedInUserId
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    // only admin / receptionist / doctor
    if (
        $role !== "admin" &&
        $role !== "receptionist" &&
        $role !== "doctor"
    ) {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    $appointment_date =
        $data['appointment_date']
        ?? $current['appointment_date'];

    $appointment_time =
        $data['appointment_time']
        ?? $current['appointment_time'];

    $problem =
        $data['problem']
        ?? $current['problem'];

    $status =
        $data['status']
        ?? $current['status'];

    // doctor can ONLY change status
    if ($role === "doctor") {

        $appointment_date = $current['appointment_date'];

        $appointment_time = $current['appointment_time'];

        $problem = $current['problem'];
    }

    // only admin/receptionist can reschedule
    if (
        ($role === "admin" || $role === "receptionist") &&

        (
            $appointment_date != $current['appointment_date'] ||
            $appointment_time != $current['appointment_time']
        )
    ) {

        $slotCheck = $conn->prepare("
            SELECT id
            FROM appointments
            WHERE doctor_id = ?
            AND appointment_date = ?
            AND appointment_time = ?
            AND id != ?
            AND status != 'cancelled'
        ");

        $slotCheck->bind_param(
            "issi",
            $current['doctor_id'],
            $appointment_date,
            $appointment_time,
            $appointment_id
        );

        $slotCheck->execute();

        if ($slotCheck->get_result()->num_rows > 0) {

            echo json_encode([
                "status" => "error",
                "message" => "Doctor already booked at this time"
            ]);

            exit;
        }
    }

    // update appointment
    $stmt = $conn->prepare("
        UPDATE appointments
        SET
            appointment_date = ?,
            appointment_time = ?,
            problem = ?,
            status = ?
        WHERE id = ?
    ");

    $stmt->bind_param(
        "ssssi",
        $appointment_date,
        $appointment_time,
        $problem,
        $status,
        $appointment_id
    );

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Appointment updated successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to update appointment"
        ]);
    }

    exit;
}

// delete appointment
if (
    $requestMethod === "DELETE" &&
    $parts[0] === "management" &&
    $parts[1] === "appointment" &&
    isset($parts[2])
) {

    // appointments.id
    $appointment_id = (int)$parts[2];

    if ($role !== "admin") {

        echo json_encode([
            "status" => "error",
            "message" => "Forbidden"
        ]);

        exit;
    }

    // check appointment exists
    $checkStmt = $conn->prepare("
        SELECT id
        FROM appointments
        WHERE id = ?
    ");

    $checkStmt->bind_param("i", $appointment_id);
    $checkStmt->execute();

    $result = $checkStmt->get_result();

    if ($result->num_rows === 0) {

        echo json_encode([
            "status" => "error",
            "message" => "Appointment not found"
        ]);

        exit;
    }

    // delete appointment
    $stmt = $conn->prepare("
        DELETE FROM appointments
        WHERE id = ?
    ");

    $stmt->bind_param("i", $appointment_id);

    if ($stmt->execute()) {

        echo json_encode([
            "status" => "success",
            "message" => "Appointment deleted successfully"
        ]);

    } else {

        echo json_encode([
            "status" => "error",
            "message" => "Failed to delete appointment"
        ]);
    }

    exit;
}

// fallback
echo json_encode([
    "status" => "error",
    "message" => "Invalid route"
]);
