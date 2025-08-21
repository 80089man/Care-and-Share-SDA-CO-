<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Always return plain text so the frontend can show exact messages
header('Content-Type: text/plain; charset=UTF-8');

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "charity_db";

// Create connection (and create DB if missing)
$conn = @new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    if (strpos($conn->connect_error, 'Unknown database') !== false) {
        $tmp = new mysqli($servername, $username, $password);
        if ($tmp->connect_error) {
            http_response_code(500);
            die('Error: DB bootstrap connection failed - ' . $tmp->connect_error);
        }
        if (!$tmp->query("CREATE DATABASE IF NOT EXISTS `" . $dbname . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            http_response_code(500);
            die('Error: Failed creating database - ' . $tmp->error);
        }
        $tmp->close();
        // Reconnect to the newly created DB
        $conn = new mysqli($servername, $username, $password, $dbname);
        if ($conn->connect_error) {
            http_response_code(500);
            die('Error: Database connection failed after creation - ' . $conn->connect_error);
        }
    } else {
        http_response_code(500);
        die("Error: Database connection failed - " . $conn->connect_error);
    }
}

// Ensure donations table exists (idempotent)
$createTableSql = <<<SQL
CREATE TABLE IF NOT EXISTS donations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    donation_type ENUM('specific','various') NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    charity_id INT NULL,
    charity_name VARCHAR(255) NULL,
    distribution_method ENUM('equal','random') NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL;

if (!$conn->query($createTableSql)) {
    http_response_code(500);
    die('Error: Failed creating table - ' . $conn->error);
}

// Process form data
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $donation_type = isset($_POST['donation_type']) ? trim($_POST['donation_type']) : '';
    $amount = isset($_POST['amount']) ? floatval($_POST['amount']) : null;
    $charity_id = isset($_POST['charity_id']) && $_POST['charity_id'] !== '' ? intval($_POST['charity_id']) : null;
    $charity_name = isset($_POST['charity_name']) && $_POST['charity_name'] !== '' ? trim($_POST['charity_name']) : null;
    $distribution_method = isset($_POST['distribution_method']) && $_POST['distribution_method'] !== '' ? trim($_POST['distribution_method']) : null;

    // Basic validation
    $validDonationTypes = ['specific', 'various'];
    if (!in_array($donation_type, $validDonationTypes, true)) {
        http_response_code(400);
        echo 'Error: Invalid donation type';
        $conn->close();
        exit;
    }

    if ($amount === null || $amount <= 0) {
        http_response_code(400);
        echo 'Error: Amount must be greater than 0';
        $conn->close();
        exit;
    }

    if ($donation_type === 'specific') {
        if ($charity_id === null || $charity_name === null || $charity_name === '') {
            http_response_code(400);
            echo 'Error: charity_id and charity_name are required for specific donations';
            $conn->close();
            exit;
        }
    }

    if ($donation_type === 'various') {
        $validDistribution = ['equal', 'random'];
        if ($distribution_method === null || !in_array($distribution_method, $validDistribution, true)) {
            http_response_code(400);
            echo 'Error: distribution_method must be equal or random for various donations';
            $conn->close();
            exit;
        }
        // For various donations, ensure charity fields are null
        $charity_id = null;
        $charity_name = null;
    }

    // Prepare and bind
    $stmt = $conn->prepare("INSERT INTO donations (donation_type, amount, charity_id, charity_name, distribution_method) VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) {
        http_response_code(500);
        echo 'Error: Failed to prepare statement - ' . $conn->error;
        $conn->close();
        exit;
    }

    $stmt->bind_param("sdiss", $donation_type, $amount, $charity_id, $charity_name, $distribution_method);

    // Execute the statement
    if ($stmt->execute()) {
        echo "Donation recorded successfully!";
    } else {
        http_response_code(500);
        echo "Error: " . $stmt->error;
    }

    // Close statement
    $stmt->close();
}

// Close connection
$conn->close();
?>