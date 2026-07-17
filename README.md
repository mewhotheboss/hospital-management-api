# 🏥 Hospital Management System API

A lightweight, secure, and robust RESTful API built from scratch using raw PHP and MySQL (without any external frameworks). It features session-based authentication, role-based access control (RBAC), patient and doctor profile management, appointment scheduling with auto-serial generation, prescription management, and automated billing.

---

## 🚀 Key Features

* **Custom Routing System:** Clean URLs handled via `.htaccess` and mapped directly to sub-modules (`auth`, `people`, `management`).
* **Session-Based Authentication:** Standard secure login, signup, and logout endpoints.
* **Role-Based Access Control (RBAC):** Restricts endpoints dynamically based on user roles (`admin`, `receptionist`, `doctor`, `patient`).
* **Profile Extension Mapping:** Sub-profiles (`doctors` and `patients` tables) map to primary user credentials.
* **Appointment Scheduling:**
  * Auto-generation of serial numbers per doctor per day.
  * Real-time slot management and status updates (`pending`, `confirmed`, `completed`, `cancelled`).
* **Prescription Engine:** Doctors can add/edit clinical prescriptions linked to appointments (including symptoms, diagnosis, medications, and advice).
* **Automated Billing:** Automatically calculates totals from consultation fees, medicine fees, and test fees, tracking payments and payment methods.
* **Input Validation & Safety:** Filters emails (restricted to `@gmail.com`), hashes passwords with `bcrypt`, and utilizes SQL prepared statements to prevent injection.

---

## 📁 Project Structure

```text
hosp/
├── auth/
│   ├── index.php        # Router for auth paths
│   ├── login.php        # Handle user login and session initialization
│   ├── logout.php       # Logs user out and destroys session
│   └── register.php     # Registers new users (auto-creates roles if needed)
├── config/
│   └── database.php     # MySQL database connection settings
├── extras/
│   └── tables sql       # SQL schema file for database setup
├── management/
│   ├── index.php        # Router for clinical management paths
│   ├── appointments.php # Booking and managing appointments
│   ├── bills.php        # Billing and invoicing management
│   └── prescriptions.php# Prescriptions logic (doctors only)
├── people/
│   ├── index.php        # Router for users, doctors, and patients
│   ├── doctors.php      # Doctor accounts and profiles management
│   ├── patients.php     # Patient accounts and profiles management
│   └── users.php        # General user admin features
├── .htaccess            # Apache URL rewrite rules
├── index.php            # Main entry point / API Gateway router
└── README.md            # Project documentation
```

---

## 🗄️ Database Schema & Entities

The system uses a MySQL relational database. The schema structure is defined as follows:

```mermaid
erDiagram
    users ||--o| roles : "has role"
    users ||--o| doctors : "extends to"
    users ||--o| patients : "extends to"
    patients ||--o{ appointments : "books"
    doctors ||--o{ appointments : "takes"
    appointments ||--o| prescriptions : "has"
    appointments ||--o| bills : "bills for"
```

### Table Details:
1. **`roles`**: Stores user roles (e.g., `admin`, `receptionist`, `doctor`, `patient`).
2. **`users`**: Primary authentication credentials table.
3. **`doctors`**: Stores details like department, specialization, experience, and consultation fees.
4. **`patients`**: Stores DOB, gender, blood group, phone number, and address.
5. **`appointments`**: Stores dates, times, patient/doctor links, serial numbers, and status.
6. **`prescriptions`**: Diagnosis, medications, and advice linked to an appointment.
7. **`bills`**: Tracks consultation fee, medicine fee, test fee, payment method, and status.

---

## ⚙️ Installation & Setup

### Prerequisites
* **XAMPP / WAMP** or any Apache + MySQL server stack.
* **PHP 8.0+** with `mysqli` extension enabled.
* Apache `mod_rewrite` enabled.

### Steps to Run Locally

1. **Clone the repository** to your local server directory (e.g., `C:/xampp/htdocs/hosp`):
   ```bash
   git clone <your-repository-url> hosp
   ```

2. **Configure Database**:
   * Open XAMPP Control Panel and start **Apache** and **MySQL**.
   * Go to `http://localhost/phpmyadmin/` and create a database named `hospital`.
   * Import the SQL schema file located at `extras/tables sql` into the newly created database.

3. **Verify Settings**:
   * Open `config/database.php` and verify connection parameters:
     ```php
     $conn = new mysqli("localhost", "root", "", "hospital");
     ```

4. **Verify `.htaccess` Rewrites**:
   Make sure Apache is configured to read `.htaccess` files (`AllowOverride All` directive in `httpd.conf`). The routes are mapped relative to `/hosp/api/v1`.

---

## 🔌 API Endpoint Documentation

All requests must have the `Content-Type: application/json` header and send raw JSON payloads for POST/PUT.

### 🔑 Authentication API (`/auth`)

| Method | Endpoint | Allowed Roles | Description | Payload Example |
| :--- | :--- | :--- | :--- | :--- |
| **POST** | `/hosp/api/v1/auth/register` | Public | Register a new user account (Only `@gmail.com` addresses) | `{"name":"John Doe","email":"john@gmail.com","password":"123","role":"patient"}` |
| **POST** | `/hosp/api/v1/auth/login` | Public | Authenticate user & initialize session | `{"email":"john@gmail.com","password":"123"}` |
| **POST** | `/hosp/api/v1/auth/logout` | Logged In Users | End session & logout user | *(None)* |

---

### 👥 People Management (`/people`)

| Method | Endpoint | Allowed Roles | Description |
| :--- | :--- | :--- | :--- |
| **GET** | `/hosp/api/v1/people/users` | `admin` | Retrieve all system users |
| **GET** | `/hosp/api/v1/people/user/{id}` | `admin` | Retrieve details of a single user |
| **PUT** | `/hosp/api/v1/people/user/{id}` | `admin` | Update user roles or information |
| **DELETE** | `/hosp/api/v1/people/user/{id}` | `admin` | Delete a user account |
| **GET** | `/hosp/api/v1/people/doctors` | `admin`, `doctor` | Retrieve list of all doctors |
| **GET** | `/hosp/api/v1/people/doctor/{id}` | `admin`, `doctor` (Own profile only) | Retrieve single doctor's detailed profile |
| **POST** | `/hosp/api/v1/people/doctors` | `admin`, `doctor` | Create a new doctor user profile |
| **PUT** | `/hosp/api/v1/people/doctor/{id}` | `admin`, `doctor` (Own profile only) | Update doctor details |
| **DELETE** | `/hosp/api/v1/people/doctor/{id}` | `admin` | Delete doctor profile |
| **GET** | `/hosp/api/v1/people/patients` | `admin`, `receptionist`, `patient` | Retrieve list of all patients |
| **GET** | `/hosp/api/v1/people/patient/{id}` | `admin`, `receptionist`, `patient` (Own profile) | Retrieve single patient's detailed profile |
| **POST** | `/hosp/api/v1/people/patients` | `admin`, `receptionist`, `patient` | Create a new patient user profile |
| **PUT** | `/hosp/api/v1/people/patient/{id}` | `admin`, `receptionist`, `patient` (Own profile) | Update patient details |
| **DELETE** | `/hosp/api/v1/people/patient/{id}` | `admin`, `receptionist` | Delete patient profile |

---

### 🗓️ Operations & Management (`/management`)

| Method | Endpoint | Allowed Roles | Description |
| :--- | :--- | :--- | :--- |
| **GET** | `/hosp/api/v1/management/appointments` | `admin`, `receptionist`, `patient`, `doctor` | View all or authorized appointments |
| **GET** | `/hosp/api/v1/management/appointment/{id}` | `admin`, `receptionist`, `patient`, `doctor` | Get specific appointment details |
| **POST** | `/hosp/api/v1/management/appointments` | `admin`, `receptionist`, `patient` | Book a new appointment (auto-generates serial number) |
| **PUT** | `/hosp/api/v1/management/appointment/{id}` | `admin`, `receptionist`, `doctor` | Update appointment details or status |
| **DELETE** | `/hosp/api/v1/management/appointment/{id}` | `admin`, `receptionist`, `patient` | Cancel/delete appointment |
| **GET** | `/hosp/api/v1/management/prescriptions` | `admin`, `receptionist`, `patient`, `doctor` | View all prescriptions |
| **GET** | `/hosp/api/v1/management/prescription/{id}` | `admin`, `receptionist`, `patient`, `doctor` | Get a specific prescription |
| **POST** | `/hosp/api/v1/management/prescriptions` | `doctor` | Create a clinical prescription for a completed appointment |
| **PUT** | `/hosp/api/v1/management/prescription/{id}` | `doctor` | Update prescription details |
| **DELETE** | `/hosp/api/v1/management/prescription/{id}` | `admin`, `doctor` | Delete a prescription record |
| **GET** | `/hosp/api/v1/management/bills` | `admin`, `receptionist`, `patient`, `doctor` | View generated bills |
| **GET** | `/hosp/api/v1/management/bill/{id}` | `admin`, `receptionist`, `patient`, `doctor` | Get details of a single bill |
| **POST** | `/hosp/api/v1/management/bills` | `admin`, `receptionist` | Generate invoice for an appointment |
| **PUT** | `/hosp/api/v1/management/bill/{id}` | `admin`, `receptionist` | Update invoice payment details or status |
| **DELETE** | `/hosp/api/v1/management/bill/{id}` | `admin` | Delete a billing invoice |

---

## 🧪 Quick Sandbox Testing Examples

### 1. Booking an Appointment (`POST /management/appointments`)
```json
{
  "doctor_id": 3,
  "appointment_date": "2026-08-20",
  "appointment_time": "10:30:00",
  "problem": "Frequent headaches and blurry vision."
}
```
*Note: The API automatically handles patient mapping from the session and registers the serial number dynamically based on existing reservations for that doctor on that day.*

### 2. Creating a Prescription (`POST /management/prescriptions`)
```json
{
  "appointment_id": 5,
  "symptoms": "Migraine aura, dry eyes",
  "diagnosis": "Ophthalmic migraine",
  "medications": "Sumatriptan 50mg, artificial tears",
  "advice": "Rest in a dark room. Reduce screen usage."
}
```

### 3. Generating a Bill (`POST /management/bills`)
```json
{
  "appointment_id": 5,
  "medicine_fee": 350.00,
  "test_fee": 1500.00,
  "payment_status": "paid",
  "payment_method": "Bkash"
}
```
*Note: The consultation fee is automatically pulled from the doctor's profile and aggregated into the final balance.*

---

## 🔒 Security Highlights

* Prepared statements (`$conn->prepare`) are used across all SQL queries to fully mitigate **SQL Injection (SQLi)** risks.
* Password data is safely hashed using standard one-way algorithms (`password_hash` with `PASSWORD_DEFAULT`).
* Requests checking endpoints are subject to verification via standard session variables (`$_SESSION['users']`), blocking anonymous access.
