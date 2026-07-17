# 📝 Project Context Guide

This document provides developer and AI context for the Hospital Management System API codebase.

---

## 🏗️ Architectural Overview

This project is a lightweight, backend-only RESTful API built with **raw PHP** and **MySQL**. It does not use any MVC framework or external routing packages. 

### 1. Request Routing Flow
The application acts as a single-entry gateway using Apache's rewriting module:
1. **Apache Rewrite (`.htaccess`)**: Redirects all requests that are not physical files or directories to the main entry point `index.php`.
2. **Main Gateway (`index.php`)**: Acts as the main router. It parses the request URI and delegates responsibility to module-specific sub-routers:
   * `/hosp/api/v1/auth/*` ➔ `auth/index.php`
   * `/hosp/api/v1/people/*` ➔ `people/index.php`
   * `/hosp/api/v1/management/*` ➔ `management/index.php`
3. **Module Routers**: Map specific endpoints to standalone PHP execution scripts (e.g., `/login` loads `auth/login.php`).

### 2. State & Authentication
* **Mechanism**: The API relies on native PHP **sessions** (`session_start()`) for authentication and state preservation.
* **Session Structure**: Upon successful login, user details are stored under `$_SESSION['users']`:
  ```json
  {
    "id": 1,
    "name": "Jane Doe",
    "email": "jane@gmail.com",
    "role_name": "admin"
  }
  ```
* **Authorization Checks**: Handled dynamically at the top of controller files (e.g., `people/doctors.php`) by examining `$_SESSION['users']['role_name']`.

---

## 🗃️ Database Connection
* Managed via [database.php](file:///c:/xampp/htdocs/hosp/config/database.php).
* Initiates a global `mysqli` connection instance `$conn`.
* Default credentials map to XAMPP local defaults (`localhost`, `root`, no password, database `hospital`).

---

## 🔒 Constraints & Business Rules
* **Email Constraints**: User signup in `auth/register.php` is restricted to Google Mail (`@gmail.com`) using regular expression checks.
* **Auto-Serial Generation**: When creating appointments, the system query checks active bookings for a doctor on a specific day to automatically calculate and assign the next sequential `serial_number`.
* **Aggregated Invoicing**: Bill generation fetches the consultation fee from the doctor's table automatically and adds it to the medicine and test fees provided in the POST request.

---

## 🛠️ Known Gaps & Future Roadmap
1. **Token-Based Auth**: The API uses standard cookie-based PHP sessions, which makes integration with mobile applications or separate frontend origins complex (requiring CORS cookie configurations). Moving to JWT (JSON Web Tokens) or PASETO is planned.
2. **Incomplete Endpoints**: `/auth/me` is referenced in the `auth/index.php` switch-case router, but no `auth/me.php` file exists.
3. **OOP Refactoring**: The project currently uses procedural files loaded via `require` statements. Transitioning to a class-based Controller architecture with namespaces and an autoloader (e.g., Composer PSR-4) would increase maintainability.
