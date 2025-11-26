<?php
session_start();
require_once 'db_connect.php';

// Check admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die("Access denied.");
}

// Get date range from URL
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-t');

// Set headers to force download
$filename = "donations_export_" . $start_date . "_to_" . $end_date . ".csv";
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// Get all transactions within the date range
$sql = "
    SELECT 
        t.transaction_id,
        t.transaction_date,
        donor.full_name as donor_name,
        donor.email as donor_email,
        r.request_title,
        t.amount,
        (CASE WHEN t.admin_verified = 1 THEN 'Verified' ELSE 'Pending' END) as status
    FROM 
        tb_transactions_v2 t
    JOIN 
        tb_users_v2 donor ON t.source_user_id = donor.user_id
    JOIN 
        tb_requests_v2 r ON t.request_id = r.request_id
    WHERE 
        t.transaction_type = 'Donation'
        AND DATE(t.transaction_date) BETWEEN ? AND ?
    ORDER BY 
        t.transaction_date DESC
";

$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start_date, $end_date);
$stmt->execute();
$result = $stmt->get_result();

// Open PHP's output stream as a file
$output = fopen('php://output', 'w');

// Write the CSV header row
fputcsv($output, [
    'Transaction ID',
    'Date',
    'Donor Name',
    'Donor Email',
    'Campaign',
    'Amount',
    'Status'
]);

// Write data rows
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, $row);
    }
}

fclose($output);
exit();
?>