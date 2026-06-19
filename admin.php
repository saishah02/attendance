<?php
session_start();

// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'attendance_system';

// Create connection
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if user is logged in as admin
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// Initialize success/error messages
$successMessage = '';
$errorMessage = '';

// Handle PDF and CSV downloads
if (isset($_GET['download'])) {
    $type = $_GET['download'];
    $period = $_GET['period'] ?? 'month';
    
    if ($type === 'pdf') {
        downloadPDF($conn, $period);
    } elseif ($type === 'csv') {
        downloadCSV($conn, $period);
    } elseif ($type === 'excel') {
        downloadExcel($conn, $period);
    }
    exit();
}

// PDF Download Function
function downloadPDF($conn, $period) {
    // Try multiple possible paths for TCPDF
    $possiblePaths = [
        __DIR__ . '/TCPDF-main/tcpdf.php',           // Current structure
        __DIR__ . '/TCPDF-main/TCPDF-main/tcpdf.php',        // If TCPDF is one level up
        __DIR__ . '/../../TCPDF-main/tcpdf.php',     // If TCPDF is two levels up
    ];
    
    $tcpdfPath = null;
    foreach ($possiblePaths as $path) {
        if (file_exists($path)) {
            $tcpdfPath = $path;
            break;
        }
    }
    
    if (!$tcpdfPath) {
        // TCPDF not found, provide download link or show error
        $_SESSION['error'] = "PDF library not found. Please make sure the TCPDF folder is in the correct location.";
        header('Location: ?section=reports&error=pdf_library_not_found');
        exit();
    }
    
    // Include TCPDF library
    require_once($tcpdfPath);
    
    try {
        // Create new PDF document
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        
        // Set document information
        $pdf->SetCreator('HR System');
        $pdf->SetAuthor('Admin');
        $pdf->SetTitle('HR System Report - ' . ucfirst($period));
        $pdf->SetSubject('Employee and Attendance Report');
        
        // Remove default header/footer
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        
        // Set default monospaced font
        $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);
        
        // Set margins
        $pdf->SetMargins(15, 15, 15);
        
        // Set auto page breaks
        $pdf->SetAutoPageBreak(TRUE, 15);
        
        // Set image scale factor
        $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
        
        // Add a page
        $pdf->AddPage();
        
        // Set font for title
        $pdf->SetFont('helvetica', 'B', 16);
        
        // Title
        $pdf->Cell(0, 10, 'HR SYSTEM - ' . strtoupper($period) . ' REPORT', 0, 1, 'C');
        $pdf->Ln(5);
        
        // Report details
        $pdf->SetFont('helvetica', '', 12);
        $pdf->Cell(0, 7, 'Generated on: ' . date('Y-m-d H:i:s'), 0, 1);
        $pdf->Cell(0, 7, 'Period: ' . ucfirst($period), 0, 1);
        
        // Set date range based on period
        $dateCondition = "";
        $reportDateRange = "";
        switch($period) {
            case 'today':
                $dateCondition = " AND DATE(date) = CURDATE()";
                $reportDateRange = "Date: " . date('Y-m-d');
                break;
            case 'week':
                $dateCondition = " AND YEARWEEK(date, 1) = YEARWEEK(CURDATE(), 1)";
                $reportDateRange = "Week: " . date('Y-m-d', strtotime('monday this week')) . " to " . date('Y-m-d', strtotime('sunday this week'));
                break;
            case 'month':
                $dateCondition = " AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
                $reportDateRange = "Month: " . date('F Y');
                break;
            case 'quarter':
                $currentQuarter = ceil(date('n') / 3);
                $startMonth = (($currentQuarter - 1) * 3) + 1;
                $endMonth = $startMonth + 2;
                $dateCondition = " AND MONTH(date) BETWEEN $startMonth AND $endMonth AND YEAR(date) = YEAR(CURDATE())";
                $reportDateRange = "Quarter: Q" . $currentQuarter . " " . date('Y');
                break;
            case 'year':
                $dateCondition = " AND YEAR(date) = YEAR(CURDATE())";
                $reportDateRange = "Year: " . date('Y');
                break;
        }
        
        $pdf->Cell(0, 7, $reportDateRange, 0, 1);
        $pdf->Ln(10);

        // Get statistics for the selected period
        $totalEmployees = $conn->query("SELECT COUNT(*) as total FROM employee")->fetch_assoc()['total'];
        $activeEmployees = $conn->query("SELECT COUNT(*) as total FROM employee WHERE status = 'Active'")->fetch_assoc()['total'];
        $totalAttendance = $conn->query("SELECT COUNT(*) as total FROM attendance WHERE 1=1" . $dateCondition)->fetch_assoc()['total'];
        $pendingLeaves = $conn->query("SELECT COUNT(*) as total FROM leave_record WHERE status = 'Pending'")->fetch_assoc()['total'];
        $approvedLeaves = $conn->query("SELECT COUNT(*) as total FROM leave_record WHERE status = 'Approved'")->fetch_assoc()['total'];

        // Statistics Section
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, '1. SYSTEM STATISTICS', 0, 1);
        $pdf->SetFont('helvetica', '', 11);
        
        $pdf->Cell(0, 7, 'Total Employees: ' . $totalEmployees, 0, 1);
        $pdf->Cell(0, 7, 'Active Employees: ' . $activeEmployees, 0, 1);
        $pdf->Cell(0, 7, 'Total Attendance Records (' . $period . '): ' . $totalAttendance, 0, 1);
        $pdf->Cell(0, 7, 'Pending Leave Requests: ' . $pendingLeaves, 0, 1);
        $pdf->Cell(0, 7, 'Approved Leave Requests: ' . $approvedLeaves, 0, 1);
        $pdf->Ln(10);
        
        // Employees Table
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, '2. EMPLOYEES LIST', 0, 1);
        $pdf->SetFont('helvetica', 'B', 10);
        
        // Employee table header
        $pdf->SetFillColor(200, 200, 200);
        $pdf->Cell(15, 7, 'ID', 1, 0, 'C', 1);
        $pdf->Cell(45, 7, 'Name', 1, 0, 'C', 1);
        $pdf->Cell(50, 7, 'Email', 1, 0, 'C', 1);
        $pdf->Cell(35, 7, 'Position', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Status', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Hire Date', 1, 1, 'C', 1);
        
        // Employee data
        $pdf->SetFont('helvetica', '', 8);
        $employees = $conn->query("SELECT * FROM employee ORDER BY emp_id");
        while($employee = $employees->fetch_assoc()) {
            // Check if we need a new page
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                // Add header for new page
                $pdf->SetFont('helvetica', 'B', 10);
                $pdf->SetFillColor(200, 200, 200);
                $pdf->Cell(15, 7, 'ID', 1, 0, 'C', 1);
                $pdf->Cell(45, 7, 'Name', 1, 0, 'C', 1);
                $pdf->Cell(50, 7, 'Email', 1, 0, 'C', 1);
                $pdf->Cell(35, 7, 'Position', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Status', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Hire Date', 1, 1, 'C', 1);
                $pdf->SetFont('helvetica', '', 8);
            }
            
            $pdf->Cell(15, 6, $employee['emp_id'], 1);
            $pdf->Cell(45, 6, $employee['name'], 1);
            $pdf->Cell(50, 6, $employee['email'], 1);
            $pdf->Cell(35, 6, $employee['position'], 1);
            $pdf->Cell(25, 6, $employee['status'], 1);
            $pdf->Cell(25, 6, $employee['hire_date'], 1, 1);
        }
        
        $pdf->Ln(10);
        
        // Attendance Table for selected period
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, '3. ATTENDANCE RECORDS (' . strtoupper($period) . ')', 0, 1);
        $pdf->SetFont('helvetica', 'B', 8);
        
        // Attendance table header
        $pdf->SetFillColor(200, 200, 200);
        $pdf->Cell(12, 7, 'ID', 1, 0, 'C', 1);
        $pdf->Cell(15, 7, 'Emp ID', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Date', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Employee', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Clock In', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Clock Out', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Lunch Out', 1, 0, 'C', 1);
        $pdf->Cell(20, 7, 'Lunch In', 1, 1, 'C', 1);
        
        // Attendance data for selected period
        $pdf->SetFont('helvetica', '', 7);
        $attendance = $conn->query("
            SELECT a.*, e.name as employee_name 
            FROM attendance a 
            JOIN employee e ON a.emp_id = e.emp_id 
            WHERE 1=1" . $dateCondition . "
            ORDER BY a.date DESC
        ");
        while($record = $attendance->fetch_assoc()) {
            // Check if we need a new page
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                // Add header for new page
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(200, 200, 200);
                $pdf->Cell(12, 7, 'ID', 1, 0, 'C', 1);
                $pdf->Cell(15, 7, 'Emp ID', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Date', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Employee', 1, 0, 'C', 1);
                $pdf->Cell(20, 7, 'Clock In', 1, 0, 'C', 1);
                $pdf->Cell(20, 7, 'Clock Out', 1, 0, 'C', 1);
                $pdf->Cell(20, 7, 'Lunch Out', 1, 0, 'C', 1);
                $pdf->Cell(20, 7, 'Lunch In', 1, 1, 'C', 1);
                $pdf->SetFont('helvetica', '', 7);
            }
            
            $pdf->Cell(12, 6, $record['att_id'], 1);
            $pdf->Cell(15, 6, $record['emp_id'], 1);
            $pdf->Cell(25, 6, $record['date'], 1);
            $pdf->Cell(25, 6, substr($record['employee_name'], 0, 12), 1);
            $pdf->Cell(20, 6, $record['clock_in'] ?: '-', 1);
            $pdf->Cell(20, 6, $record['clock_out'] ?: '-', 1);
            $pdf->Cell(20, 6, $record['lunch_out'] ?: '-', 1);
            $pdf->Cell(20, 6, $record['lunch_in'] ?: '-', 1, 1);
        }
        
        $pdf->Ln(10);
        
        // Leave Records Table for selected period
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 14);
        
        // Adjust date condition for leave records
        $leaveDateCondition = "";
        switch($period) {
            case 'today':
                $leaveDateCondition = " AND (DATE(start_date) = CURDATE() OR DATE(end_date) = CURDATE())";
                break;
            case 'week':
                $leaveDateCondition = " AND (YEARWEEK(start_date, 1) = YEARWEEK(CURDATE(), 1) OR YEARWEEK(end_date, 1) = YEARWEEK(CURDATE(), 1))";
                break;
            case 'month':
                $leaveDateCondition = " AND (MONTH(start_date) = MONTH(CURDATE()) AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) = MONTH(CURDATE()) AND YEAR(end_date) = YEAR(CURDATE()))";
                break;
            case 'quarter':
                $currentQuarter = ceil(date('n') / 3);
                $startMonth = (($currentQuarter - 1) * 3) + 1;
                $endMonth = $startMonth + 2;
                $leaveDateCondition = " AND (MONTH(start_date) BETWEEN $startMonth AND $endMonth AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) BETWEEN $startMonth AND $endMonth AND YEAR(end_date) = YEAR(CURDATE()))";
                break;
            case 'year':
                $leaveDateCondition = " AND (YEAR(start_date) = YEAR(CURDATE()) OR YEAR(end_date) = YEAR(CURDATE()))";
                break;
        }
        
        $pdf->Cell(0, 10, '4. LEAVE RECORDS (' . strtoupper($period) . ')', 0, 1);
        $pdf->SetFont('helvetica', 'B', 9);
        
        // Leave table header
        $pdf->SetFillColor(200, 200, 200);
        $pdf->Cell(15, 7, 'ID', 1, 0, 'C', 1);
        $pdf->Cell(15, 7, 'Emp ID', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Employee', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Start Date', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'End Date', 1, 0, 'C', 1);
        $pdf->Cell(30, 7, 'Leave Type', 1, 0, 'C', 1);
        $pdf->Cell(25, 7, 'Status', 1, 1, 'C', 1);
        
        // Leave data for selected period
        $pdf->SetFont('helvetica', '', 8);
        $leaves = $conn->query("
            SELECT lr.*, e.name as employee_name 
            FROM leave_record lr 
            JOIN employee e ON lr.emp_id = e.emp_id 
            WHERE 1=1" . $leaveDateCondition . "
            ORDER BY lr.start_date DESC
        ");
        while($leave = $leaves->fetch_assoc()) {
            // Check if we need a new page
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                // Add header for new page
                $pdf->SetFont('helvetica', 'B', 9);
                $pdf->SetFillColor(200, 200, 200);
                $pdf->Cell(15, 7, 'ID', 1, 0, 'C', 1);
                $pdf->Cell(15, 7, 'Emp ID', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Employee', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Start Date', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'End Date', 1, 0, 'C', 1);
                $pdf->Cell(30, 7, 'Leave Type', 1, 0, 'C', 1);
                $pdf->Cell(25, 7, 'Status', 1, 1, 'C', 1);
                $pdf->SetFont('helvetica', '', 8);
            }
            
            $pdf->Cell(15, 6, $leave['leave_id'], 1);
            $pdf->Cell(15, 6, $leave['emp_id'], 1);
            $pdf->Cell(25, 6, substr($leave['employee_name'], 0, 10), 1);
            $pdf->Cell(25, 6, $leave['start_date'], 1);
            $pdf->Cell(25, 6, $leave['end_date'], 1);
            $pdf->Cell(30, 6, $leave['leave_type'], 1);
            $pdf->Cell(25, 6, $leave['status'], 1, 1);
        }
        
        // Summary page
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, ucfirst($period) . ' REPORT SUMMARY', 0, 1, 'C');
        $pdf->Ln(10);
        
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 10, 'Key Metrics for ' . $period . ':', 0, 1);
        $pdf->SetFont('helvetica', '', 12);
        
        $pdf->Cell(0, 8, '• Total Employees: ' . $totalEmployees, 0, 1);
        $pdf->Cell(0, 8, '• Active Employees: ' . $activeEmployees, 0, 1);
        $pdf->Cell(0, 8, '• Attendance Records: ' . $totalAttendance, 0, 1);
        $pdf->Cell(0, 8, '• Pending Leaves: ' . $pendingLeaves, 0, 1);
        $pdf->Cell(0, 8, '• Approved Leaves: ' . $approvedLeaves, 0, 1);
        
        $pdf->Ln(15);
        $pdf->SetFont('helvetica', 'I', 10);
        $pdf->Cell(0, 7, 'Report generated by HR System on ' . date('Y-m-d H:i:s'), 0, 1, 'C');
        
        // Output PDF as download
        $pdf->Output('hr_system_' . $period . '_report_' . date('Y-m-d_H-i-s') . '.pdf', 'D');
        exit();
        
    } catch (Exception $e) {
        // If TCPDF is not available, show error
        $_SESSION['error'] = "PDF generation failed: " . $e->getMessage();
        header('Location: ?section=reports&error=pdf_generation_failed&message=' . urlencode($e->getMessage()));
        exit();
    }
}

// CSV Download Function
function downloadCSV($conn, $period) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=hr_system_' . $period . '_report_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    
    // Add BOM to fix UTF-8 in Excel
    fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
    
    // Set date condition based on period
    $dateCondition = "";
    switch($period) {
        case 'today':
            $dateCondition = " AND DATE(date) = CURDATE()";
            break;
        case 'week':
            $dateCondition = " AND YEARWEEK(date, 1) = YEARWEEK(CURDATE(), 1)";
            break;
        case 'month':
            $dateCondition = " AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
            break;
        case 'quarter':
            $currentQuarter = ceil(date('n') / 3);
            $startMonth = (($currentQuarter - 1) * 3) + 1;
            $endMonth = $startMonth + 2;
            $dateCondition = " AND MONTH(date) BETWEEN $startMonth AND $endMonth AND YEAR(date) = YEAR(CURDATE())";
            break;
        case 'year':
            $dateCondition = " AND YEAR(date) = YEAR(CURDATE())";
            break;
    }
    
    // Set leave date condition
    $leaveDateCondition = "";
    switch($period) {
        case 'today':
            $leaveDateCondition = " AND (DATE(start_date) = CURDATE() OR DATE(end_date) = CURDATE())";
            break;
        case 'week':
            $leaveDateCondition = " AND (YEARWEEK(start_date, 1) = YEARWEEK(CURDATE(), 1) OR YEARWEEK(end_date, 1) = YEARWEEK(CURDATE(), 1))";
            break;
        case 'month':
            $leaveDateCondition = " AND (MONTH(start_date) = MONTH(CURDATE()) AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) = MONTH(CURDATE()) AND YEAR(end_date) = YEAR(CURDATE()))";
            break;
        case 'quarter':
            $currentQuarter = ceil(date('n') / 3);
            $startMonth = (($currentQuarter - 1) * 3) + 1;
            $endMonth = $startMonth + 2;
            $leaveDateCondition = " AND (MONTH(start_date) BETWEEN $startMonth AND $endMonth AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) BETWEEN $startMonth AND $endMonth AND YEAR(end_date) = YEAR(CURDATE()))";
            break;
        case 'year':
            $leaveDateCondition = " AND (YEAR(start_date) = YEAR(CURDATE()) OR YEAR(end_date) = YEAR(CURDATE()))";
            break;
    }
    
    // Report Header
    fputcsv($output, ['HR SYSTEM - ' . strtoupper($period) . ' REPORT']);
    fputcsv($output, ['Generated on: ' . date('Y-m-d H:i:s')]);
    fputcsv($output, ['Period: ' . ucfirst($period)]);
    fputcsv($output, []); // Empty line
    
    // Employees CSV
    fputcsv($output, ['EMPLOYEES LIST']);
    fputcsv($output, ['ID', 'Name', 'Email', 'Position', 'Status', 'Hire Date']);
    
    $employees = $conn->query("SELECT * FROM employee ORDER BY emp_id");
    while($employee = $employees->fetch_assoc()) {
        fputcsv($output, [
            $employee['emp_id'],
            $employee['name'],
            $employee['email'],
            $employee['position'],
            $employee['status'],
            $employee['hire_date']
        ]);
    }
    
    fputcsv($output, []); // Empty line
    
    // Attendance CSV for selected period
    fputcsv($output, ['ATTENDANCE RECORDS (' . strtoupper($period) . ')']);
    fputcsv($output, ['ID', 'Employee ID', 'Employee Name', 'Date', 'Clock In', 'Clock Out', 'Lunch Out', 'Lunch In']);
    
    $attendance = $conn->query("
        SELECT a.*, e.name as employee_name 
        FROM attendance a 
        JOIN employee e ON a.emp_id = e.emp_id 
        WHERE 1=1" . $dateCondition . "
        ORDER BY a.date DESC
    ");
    while($record = $attendance->fetch_assoc()) {
        fputcsv($output, [
            $record['att_id'],
            $record['emp_id'],
            $record['employee_name'],
            $record['date'],
            $record['clock_in'] ?: '-',
            $record['clock_out'] ?: '-',
            $record['lunch_out'] ?: '-',
            $record['lunch_in'] ?: '-'
        ]);
    }
    
    fputcsv($output, []); // Empty line
    
    // Leave Records CSV for selected period
    fputcsv($output, ['LEAVE RECORDS (' . strtoupper($period) . ')']);
    fputcsv($output, ['ID', 'Employee ID', 'Employee Name', 'Start Date', 'End Date', 'Leave Type', 'Status']);
    
    $leaves = $conn->query("
        SELECT lr.*, e.name as employee_name 
        FROM leave_record lr 
        JOIN employee e ON lr.emp_id = e.emp_id 
        WHERE 1=1" . $leaveDateCondition . "
        ORDER BY lr.start_date DESC
    ");
    while($leave = $leaves->fetch_assoc()) {
        fputcsv($output, [
            $leave['leave_id'],
            $leave['emp_id'],
            $leave['employee_name'],
            $leave['start_date'],
            $leave['end_date'],
            $leave['leave_type'],
            $leave['status']
        ]);
    }
    
    fputcsv($output, []); // Empty line
    
    // Statistics CSV
    fputcsv($output, ['SYSTEM STATISTICS (' . strtoupper($period) . ')']);
    fputcsv($output, ['Metric', 'Value']);
    
    $totalEmployees = $conn->query("SELECT COUNT(*) as total FROM employee")->fetch_assoc()['total'];
    $activeEmployees = $conn->query("SELECT COUNT(*) as total FROM employee WHERE status = 'Active'")->fetch_assoc()['total'];
    $totalAttendance = $conn->query("SELECT COUNT(*) as total FROM attendance WHERE 1=1" . $dateCondition)->fetch_assoc()['total'];
    $pendingLeaves = $conn->query("SELECT COUNT(*) as total FROM leave_record WHERE status = 'Pending'")->fetch_assoc()['total'];
    
    fputcsv($output, ['Total Employees', $totalEmployees]);
    fputcsv($output, ['Active Employees', $activeEmployees]);
    fputcsv($output, ['Total Attendance Records', $totalAttendance]);
    fputcsv($output, ['Pending Leave Requests', $pendingLeaves]);
    
    fclose($output);
    exit();
}

// Excel Download Function
function downloadExcel($conn, $period) {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename=hr_system_' . $period . '_report_' . date('Y-m-d') . '.xls');
    
    // Set date condition based on period
    $dateCondition = "";
    switch($period) {
        case 'today':
            $dateCondition = " AND DATE(date) = CURDATE()";
            break;
        case 'week':
            $dateCondition = " AND YEARWEEK(date, 1) = YEARWEEK(CURDATE(), 1)";
            break;
        case 'month':
            $dateCondition = " AND MONTH(date) = MONTH(CURDATE()) AND YEAR(date) = YEAR(CURDATE())";
            break;
        case 'quarter':
            $currentQuarter = ceil(date('n') / 3);
            $startMonth = (($currentQuarter - 1) * 3) + 1;
            $endMonth = $startMonth + 2;
            $dateCondition = " AND MONTH(date) BETWEEN $startMonth AND $endMonth AND YEAR(date) = YEAR(CURDATE())";
            break;
        case 'year':
            $dateCondition = " AND YEAR(date) = YEAR(CURDATE())";
            break;
    }
    
    // Set leave date condition
    $leaveDateCondition = "";
    switch($period) {
        case 'today':
            $leaveDateCondition = " AND (DATE(start_date) = CURDATE() OR DATE(end_date) = CURDATE())";
            break;
        case 'week':
            $leaveDateCondition = " AND (YEARWEEK(start_date, 1) = YEARWEEK(CURDATE(), 1) OR YEARWEEK(end_date, 1) = YEARWEEK(CURDATE(), 1))";
            break;
        case 'month':
            $leaveDateCondition = " AND (MONTH(start_date) = MONTH(CURDATE()) AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) = MONTH(CURDATE()) AND YEAR(end_date) = YEAR(CURDATE()))";
            break;
        case 'quarter':
            $currentQuarter = ceil(date('n') / 3);
            $startMonth = (($currentQuarter - 1) * 3) + 1;
            $endMonth = $startMonth + 2;
            $leaveDateCondition = " AND (MONTH(start_date) BETWEEN $startMonth AND $endMonth AND YEAR(start_date) = YEAR(CURDATE()) OR MONTH(end_date) BETWEEN $startMonth AND $endMonth AND YEAR(end_date) = YEAR(CURDATE()))";
            break;
        case 'year':
            $leaveDateCondition = " AND (YEAR(start_date) = YEAR(CURDATE()) OR YEAR(end_date) = YEAR(CURDATE()))";
            break;
    }
    
    echo "<html>";
    echo "<head>";
    echo "<style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid black; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .section-title { background-color: #e0e0e0; font-weight: bold; font-size: 16px; }
        .report-header { background-color: #667eea; color: white; padding: 10px; text-align: center; font-size: 18px; }
    </style>";
    echo "</head>";
    echo "<body>";
    
    // Report Header
    echo "<div class='report-header'>HR SYSTEM - " . strtoupper($period) . " REPORT</div>";
    echo "<p>Generated on: " . date('Y-m-d H:i:s') . "</p>";
    echo "<p>Period: " . ucfirst($period) . "</p><br>";
    
    // Employees Table
    echo "<table>";
    echo "<tr><td colspan='6' class='section-title'>EMPLOYEES LIST</td></tr>";
    echo "<tr><th>ID</th><th>Name</th><th>Email</th><th>Position</th><th>Status</th><th>Hire Date</th></tr>";
    
    $employees = $conn->query("SELECT * FROM employee ORDER BY emp_id");
    while($employee = $employees->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $employee['emp_id'] . "</td>";
        echo "<td>" . $employee['name'] . "</td>";
        echo "<td>" . $employee['email'] . "</td>";
        echo "<td>" . $employee['position'] . "</td>";
        echo "<td>" . $employee['status'] . "</td>";
        echo "<td>" . $employee['hire_date'] . "</td>";
        echo "</tr>";
    }
    echo "</table><br>";
    
    // Attendance Table for selected period
    echo "<table>";
    echo "<tr><td colspan='8' class='section-title'>ATTENDANCE RECORDS (" . strtoupper($period) . ")</td></tr>";
    echo "<tr><th>ID</th><th>Employee ID</th><th>Employee Name</th><th>Date</th><th>Clock In</th><th>Clock Out</th><th>Lunch Out</th><th>Lunch In</th></tr>";
    
    $attendance = $conn->query("
        SELECT a.*, e.name as employee_name 
        FROM attendance a 
        JOIN employee e ON a.emp_id = e.emp_id 
        WHERE 1=1" . $dateCondition . "
        ORDER BY a.date DESC
    ");
    while($record = $attendance->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $record['att_id'] . "</td>";
        echo "<td>" . $record['emp_id'] . "</td>";
        echo "<td>" . $record['employee_name'] . "</td>";
        echo "<td>" . $record['date'] . "</td>";
        echo "<td>" . ($record['clock_in'] ?: '-') . "</td>";
        echo "<td>" . ($record['clock_out'] ?: '-') . "</td>";
        echo "<td>" . ($record['lunch_out'] ?: '-') . "</td>";
        echo "<td>" . ($record['lunch_in'] ?: '-') . "</td>";
        echo "</tr>";
    }
    echo "</table><br>";
    
    // Leave Records Table for selected period
    echo "<table>";
    echo "<tr><td colspan='7' class='section-title'>LEAVE RECORDS (" . strtoupper($period) . ")</td></tr>";
    echo "<tr><th>ID</th><th>Employee ID</th><th>Employee Name</th><th>Start Date</th><th>End Date</th><th>Leave Type</th><th>Status</th></tr>";
    
    $leaves = $conn->query("
        SELECT lr.*, e.name as employee_name 
        FROM leave_record lr 
        JOIN employee e ON lr.emp_id = e.emp_id 
        WHERE 1=1" . $leaveDateCondition . "
        ORDER BY lr.start_date DESC
    ");
    while($leave = $leaves->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $leave['leave_id'] . "</td>";
        echo "<td>" . $leave['emp_id'] . "</td>";
        echo "<td>" . $leave['employee_name'] . "</td>";
        echo "<td>" . $leave['start_date'] . "</td>";
        echo "<td>" . $leave['end_date'] . "</td>";
        echo "<td>" . $leave['leave_type'] . "</td>";
        echo "<td>" . $leave['status'] . "</td>";
        echo "</tr>";
    }
    echo "</table><br>";
    
    // Statistics
    echo "<table>";
    echo "<tr><td colspan='2' class='section-title'>SYSTEM STATISTICS (" . strtoupper($period) . ")</td></tr>";
    echo "<tr><th>Metric</th><th>Value</th></tr>";
    
    $totalEmployees = $conn->query("SELECT COUNT(*) as total FROM employee")->fetch_assoc()['total'];
    $activeEmployees = $conn->query("SELECT COUNT(*) as total FROM employee WHERE status = 'Active'")->fetch_assoc()['total'];
    $totalAttendance = $conn->query("SELECT COUNT(*) as total FROM attendance WHERE 1=1" . $dateCondition)->fetch_assoc()['total'];
    $pendingLeaves = $conn->query("SELECT COUNT(*) as total FROM leave_record WHERE status = 'Pending'")->fetch_assoc()['total'];
    
    echo "<tr><td>Total Employees</td><td>" . $totalEmployees . "</td></tr>";
    echo "<tr><td>Active Employees</td><td>" . $activeEmployees . "</td></tr>";
    echo "<tr><td>Total Attendance Records</td><td>" . $totalAttendance . "</td></tr>";
    echo "<tr><td>Pending Leave Requests</td><td>" . $pendingLeaves . "</td></tr>";
    echo "</table>";
    
    echo "</body>";
    echo "</html>";
    exit();
}

// Get admin data from employee table based on logged in user
$adminData = [];
if (isset($_SESSION['email'])) {
    $adminResult = $conn->prepare("SELECT * FROM employee WHERE email = ? AND position = 'Admin' LIMIT 1");
    $adminResult->bind_param("s", $_SESSION['email']);
    $adminResult->execute();
    $result = $adminResult->get_result();
    if ($result->num_rows > 0) {
        $adminData = $result->fetch_assoc();
    } else {
        // If admin not found with session email, try to get any admin
        $adminResult = $conn->query("SELECT * FROM employee WHERE position = 'Admin' LIMIT 1");
        if ($adminResult->num_rows > 0) {
            $adminData = $adminResult->fetch_assoc();
        }
    }
    $adminResult->close();
}

// Check if admin exists in employee table, if not insert it with hashed password
$adminCheck = $conn->query("SELECT * FROM employee WHERE position = 'Admin' ");
if ($adminCheck->num_rows == 0) {
    // Insert admin into employee table with hashed password
    $adminInsert = $conn->prepare("INSERT INTO employee (name, email, position, hire_date, status, password) VALUES (?, ?, ?, ?, ?, ?)");
    $adminName = "Admin User";
    $adminEmail = "admin@company.com";
    $adminPosition = "Admin";
    $adminHireDate = date('Y-m-d');
    $adminStatus = "Active";
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT); // Default admin password
    $adminInsert->bind_param("ssssss", $adminName, $adminEmail, $adminPosition, $adminHireDate, $adminStatus, $adminPassword);
    $adminInsert->execute();
    $adminInsert->close();
    
    // Reload admin data
    $adminResult = $conn->query("SELECT * FROM employee WHERE position = 'Admin' LIMIT 1");
    if ($adminResult->num_rows > 0) {
        $adminData = $adminResult->fetch_assoc();
    }
}

// Fetch employees from database
$employees = [];
$result = $conn->query("SELECT * FROM employee ORDER BY emp_id");
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $employees[] = $row;
    }
}

// Fetch leave requests from database
$leaveRequests = [];
$result = $conn->query("
    SELECT lr.*, e.name as employee_name 
    FROM leave_record lr 
    JOIN employee e ON lr.emp_id = e.emp_id
    ORDER BY lr.start_date DESC
");
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $leaveRequests[] = $row;
    }
}

// Fetch attendance records from database
$attendanceRecords = [];
$result = $conn->query("
    SELECT a.*, e.name as employee_name,
    CASE 
        WHEN a.clock_in IS NULL THEN 'Absent'
        WHEN TIME(a.clock_in) > '09:15:00' THEN 'Late'
        WHEN TIME(a.clock_out) < '17:00:00' THEN 'Half Day'
        ELSE 'Present'
    END as status
    FROM attendance a 
    JOIN employee e ON a.emp_id = e.emp_id
    ORDER BY a.date DESC, a.att_id DESC
");
if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $attendanceRecords[] = $row;
    }
}

// Calculate attendance statistics
$totalEmployees = count($employees);
$presentCount = 0;
foreach($attendanceRecords as $record) {
    if($record['status'] === 'Present') $presentCount++;
}
$attendanceRate = $totalEmployees > 0 ? round(($presentCount / $totalEmployees) * 100) : 0;

// Check if we're editing a specific attendance record
$editingAttendanceId = isset($_GET['edit_attendance']) ? intval($_GET['edit_attendance']) : null;
$attendanceToEdit = null;

// Check if we're editing a specific employee
$editingEmployeeId = isset($_GET['edit_employee']) ? intval($_GET['edit_employee']) : null;
$employeeToEdit = null;

// Fetch attendance record for editing
if ($editingAttendanceId) {
    $stmt = $conn->prepare("
        SELECT a.*, e.name as employee_name 
        FROM attendance a 
        JOIN employee e ON a.emp_id = e.emp_id 
        WHERE a.att_id = ?
    ");
    $stmt->bind_param("i", $editingAttendanceId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $attendanceToEdit = $result->fetch_assoc();
    }
    $stmt->close();
}

// Fetch employee for editing
if ($editingEmployeeId) {
    $stmt = $conn->prepare("SELECT * FROM employee WHERE emp_id = ?");
    $stmt->bind_param("i", $editingEmployeeId);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $employeeToEdit = $result->fetch_assoc();
    }
    $stmt->close();
}

// Handle profile updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $position = $_POST['position'];
    $password = $_POST['password'];
    
    // Get current admin ID
    $adminId = $adminData['emp_id'] ?? 0;
    
    // Update admin in employee table
    if (!empty($password)) {
        // Update with new password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE employee SET name=?, email=?, position=?, password=? WHERE emp_id=?");
        $stmt->bind_param("ssssi", $name, $email, $position, $hashedPassword, $adminId);
    } else {
        // Update without changing password
        $stmt = $conn->prepare("UPDATE employee SET name=?, email=?, position=? WHERE emp_id=?");
        $stmt->bind_param("sssi", $name, $email, $position, $adminId);
    }
    
    if ($stmt->execute()) {
        // Update session email
        $_SESSION['email'] = $email;
        $successMessage = "Profile updated successfully!";
        
        // Refresh admin data
        $adminResult = $conn->prepare("SELECT * FROM employee WHERE emp_id = ?");
        $adminResult->bind_param("i", $adminId);
        $adminResult->execute();
        $result = $adminResult->get_result();
        if ($result->num_rows > 0) {
            $adminData = $result->fetch_assoc();
        }
        $adminResult->close();
    } else {
        $errorMessage = "Error updating profile: " . $conn->error;
    }
    $stmt->close();
}

// Handle employee updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_employee'])) {
    $employeeId = $_POST['employee_id'];
    $name = $_POST['name'];
    $position = $_POST['position'];
    $email = $_POST['email'];
    $status = $_POST['status'];
    $password = $_POST['password'];
    
    if (!empty($password)) {
        // Update with new password
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE employee SET name=?, position=?, email=?, status=?, password=? WHERE emp_id=?");
        $stmt->bind_param("sssssi", $name, $position, $email, $status, $hashedPassword, $employeeId);
    } else {
        // Update without changing password
        $stmt = $conn->prepare("UPDATE employee SET name=?, position=?, email=?, status=? WHERE emp_id=?");
        $stmt->bind_param("ssssi", $name, $position, $email, $status, $employeeId);
    }
    
    if ($stmt->execute()) {
        $successMessage = "Employee updated successfully!";
        header('Location: ?section=employees');
        exit();
    } else {
        $errorMessage = "Error updating employee: " . $conn->error;
    }
    $stmt->close();
}

// Handle new employee creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_employee'])) {
    $name = $_POST['name'];
    $position = $_POST['position'];
    $email = $_POST['email'];
    $status = $_POST['status'];
    $hire_date = date('Y-m-d');
    $password = password_hash('default123', PASSWORD_DEFAULT); // Default password for new employees
    
    // Check if email already exists
    $checkStmt = $conn->prepare("SELECT emp_id FROM employee WHERE email = ?");
    $checkStmt->bind_param("s", $email);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $errorMessage = "Error: Employee with this email already exists!";
    } else {
        $stmt = $conn->prepare("INSERT INTO employee (name, position, email, status, hire_date, password) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $name, $position, $email, $status, $hire_date, $password);
        
        if ($stmt->execute()) {
            $successMessage = "Employee added successfully!";
            header('Location: ?section=employees');
            exit();
        } else {
            $errorMessage = "Error adding employee: " . $conn->error;
        }
        $stmt->close();
    }
    $checkStmt->close();
}

// Handle attendance record creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_attendance'])) {
    $emp_id = $_POST['emp_id'];
    $date = $_POST['date'];
    $clock_in = !empty($_POST['clock_in']) ? $_POST['clock_in'] : NULL;
    $clock_out = !empty($_POST['clock_out']) ? $_POST['clock_out'] : NULL;
    $lunch_out = !empty($_POST['lunch_out']) ? $_POST['lunch_out'] : NULL;
    $lunch_in = !empty($_POST['lunch_in']) ? $_POST['lunch_in'] : NULL;
    
    // Check if record already exists for this employee and date
    $checkStmt = $conn->prepare("SELECT att_id FROM attendance WHERE emp_id = ? AND date = ?");
    $checkStmt->bind_param("is", $emp_id, $date);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows > 0) {
        $errorMessage = "Attendance record already exists for this employee on selected date!";
    } else {
        $stmt = $conn->prepare("INSERT INTO attendance (emp_id, date, clock_in, clock_out, lunch_out, lunch_in) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $emp_id, $date, $clock_in, $clock_out, $lunch_out, $lunch_in);
        
        if ($stmt->execute()) {
            $successMessage = "Attendance record added successfully!";
            header('Location: ?section=attendance');
            exit();
        } else {
            $errorMessage = "Error adding attendance record: " . $conn->error;
        }
        $stmt->close();
    }
    $checkStmt->close();
}

// Handle attendance record update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_attendance'])) {
    $att_id = $_POST['att_id'];
    $emp_id = $_POST['emp_id'];
    $date = $_POST['date'];
    $clock_in = !empty($_POST['clock_in']) ? $_POST['clock_in'] : NULL;
    $clock_out = !empty($_POST['clock_out']) ? $_POST['clock_out'] : NULL;
    $lunch_out = !empty($_POST['lunch_out']) ? $_POST['lunch_out'] : NULL;
    $lunch_in = !empty($_POST['lunch_in']) ? $_POST['lunch_in'] : NULL;
    
    $stmt = $conn->prepare("UPDATE attendance SET emp_id=?, date=?, clock_in=?, clock_out=?, lunch_out=?, lunch_in=? WHERE att_id=?");
    $stmt->bind_param("isssssi", $emp_id, $date, $clock_in, $clock_out, $lunch_out, $lunch_in, $att_id);
    
    if ($stmt->execute()) {
        $successMessage = "Attendance record updated successfully!";
        header('Location: ?section=attendance');
        exit();
    } else {
        $errorMessage = "Error updating attendance record: " . $conn->error;
    }
    $stmt->close();
}

// Handle leave status update
if (isset($_GET['update_leave_status'])) {
    $leave_id = intval($_GET['leave_id']);
    $status = $_GET['status'];
    
    $stmt = $conn->prepare("UPDATE leave_record SET status=? WHERE leave_id=?");
    $stmt->bind_param("si", $status, $leave_id);
    
    if ($stmt->execute()) {
        $successMessage = "Leave status updated successfully!";
        header('Location: ?section=leave');
        exit();
    } else {
        $errorMessage = "Error updating leave status: " . $conn->error;
    }
    $stmt->close();
}

// Handle employee deletion
if (isset($_GET['delete_employee'])) {
    $employeeId = intval($_GET['delete_employee']);
    
    // Prevent deleting admin
    $checkAdmin = $conn->prepare("SELECT position FROM employee WHERE emp_id = ?");
    $checkAdmin->bind_param("i", $employeeId);
    $checkAdmin->execute();
    $checkResult = $checkAdmin->get_result();
    $employee = $checkResult->fetch_assoc();
    
    if ($employee && $employee['position'] === 'Admin') {
        $errorMessage = "Cannot delete admin user!";
    } else {
        $stmt = $conn->prepare("DELETE FROM employee WHERE emp_id=?");
        $stmt->bind_param("i", $employeeId);
        
        if ($stmt->execute()) {
            $successMessage = "Employee deleted successfully!";
            header('Location: ?section=employees');
            exit();
        } else {
            $errorMessage = "Error deleting employee: " . $conn->error;
        }
        $stmt->close();
    }
    $checkAdmin->close();
}

// Handle attendance deletion
if (isset($_GET['delete_attendance'])) {
    $attendanceId = intval($_GET['delete_attendance']);
    
    $stmt = $conn->prepare("DELETE FROM attendance WHERE att_id=?");
    $stmt->bind_param("i", $attendanceId);
    
    if ($stmt->execute()) {
        $successMessage = "Attendance record deleted successfully!";
        header('Location: ?section=attendance');
        exit();
    } else {
        $errorMessage = "Error deleting attendance record: " . $conn->error;
    }
    $stmt->close();
}

// Handle leave deletion
if (isset($_GET['delete_leave'])) {
    $leaveId = intval($_GET['delete_leave']);
    
    $stmt = $conn->prepare("DELETE FROM leave_record WHERE leave_id=?");
    $stmt->bind_param("i", $leaveId);
    
    if ($stmt->execute()) {
        $successMessage = "Leave record deleted successfully!";
        header('Location: ?section=leave');
        exit();
    } else {
        $errorMessage = "Error deleting leave record: " . $conn->error;
    }
    $stmt->close();
}

// Check for PDF download errors
if (isset($_GET['error']) && $_GET['error'] === 'pdf_library_not_found') {
    $errorMessage = "PDF library not found. Please make sure the TCPDF folder is in the correct location.";
} elseif (isset($_GET['error']) && $_GET['error'] === 'pdf_generation_failed') {
    $errorMessage = "PDF generation failed: " . ($_GET['message'] ?? 'Unknown error');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <!-- Font Awesome CSS -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Arial, sans-serif;
            background-color: #f8f9fa;
            display: flex;
            min-height: 100vh;
        }
        
        /* Navigation Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(135deg, #2c3e50, #34495e);
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            overflow-y: auto;
        }
        
        .logo {
            padding: 2rem 1rem;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .logo h2 {
            color: white;
            font-size: 1.5rem;
        }
        
        .nav-links {
            padding: 2rem 0;
        }
        
        .nav-links a {
            display: flex;
            align-items: center;
            padding: 1rem 1.5rem;
            color: #ecf0f1;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 4px solid transparent;
        }
        
        .nav-links a:hover {
            background: rgba(255,255,255,0.1);
            border-left-color: #e74c3c;
            color: white;
        }
        
        .nav-links a.active {
            background: rgba(255,255,255,0.1);
            border-left-color: #e74c3c;
            color: white;
        }
        
        .nav-links i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }
        
        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: 250px;
            padding: 0;
        }
        
        .header {
            background: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .logout-btn {
            background: #e74c3c;
            color: white;
            padding: 0.5rem 1rem;
            text-decoration: none;
            border-radius: 5px;
            border: none;
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .logout-btn:hover {
            background: #c0392b;
        }
        
        .container {
            padding: 2rem;
        }
        
        .welcome-section {
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            text-align: center;
        }
        
        .welcome-section h1 {
            color: #2c3e50;
            margin-bottom: 0.5rem;
        }
        
        .welcome-section p {
            color: #7f8c8d;
            font-size: 1.1rem;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-card h4 {
            color: #2c3e50;
            margin-bottom: 0.5rem;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #e74c3c;
        }
        
        /* Content Area */
        .content-area {
            display: none;
            background: white;
            padding: 2rem;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-top: 2rem;
        }
        
        .content-area.active {
            display: block;
        }
        
        .content-area h2 {
            color: #2c3e50;
            margin-bottom: 1.5rem;
            border-bottom: 2px solid #ecf0f1;
            padding-bottom: 0.5rem;
        }
        
        /* Table Styles */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 1rem;
        }
        
        table th, table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }
        
        table th {
            background-color: #f5f5f5;
            color: #2c3e50;
            font-weight: 600;
        }
        
        table tr:hover {
            background-color: #f9f9f9;
        }
        
        /* Form Styles */
        .form-group {
            margin-bottom: 1rem;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 600;
            color: #2c3e50;
        }
        
        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 1rem;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 1rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
        
        .btn-primary {
            background-color: #3498db;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2980b9;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        
        .btn-success {
            background-color: #2ecc71;
            color: white;
        }
        
        .btn-success:hover {
            background-color: #27ae60;
        }
        
        .btn-danger {
            background-color: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #c0392b;
        }
        
        .btn-warning {
            background-color: #f39c12;
            color: white;
        }
        
        .btn-warning:hover {
            background-color: #d35400;
        }
        
        .btn-info {
            background-color: #17a2b8;
            color: white;
        }
        
        .btn-info:hover {
            background-color: #138496;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
        }
        
        .status-pending {
            color: #f39c12;
            font-weight: 600;
        }
        
        .status-approved {
            color: #2ecc71;
            font-weight: 600;
        }
        
        .status-rejected {
            color: #e74c3c;
            font-weight: 600;
        }
        
        .form-row {
            display: flex;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .form-row .form-group {
            flex: 1;
        }
        
        .section-title {
            margin-top: 2rem;
            margin-bottom: 1rem;
            color: #2c3e50;
            border-bottom: 1px solid #ecf0f1;
            padding-bottom: 0.5rem;
        }
        
        .download-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
        }
        
        .attendance-details {
            background-color: #f8f9fa;
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1rem;
        }
        
        .attendance-details p {
            margin-bottom: 0.5rem;
        }
        
        .edit-form-container {
            background-color: #f8f9fa;
            padding: 1.5rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
            border-left: 4px solid #3498db;
        }
        
        .edit-form-title {
            color: #2c3e50;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-bottom: 1rem;
            text-decoration: none;
            color: #3498db;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .back-btn:hover {
            color: #2980b9;
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .status-present {
            color: #2ecc71;
            font-weight: 600;
        }
        
        .status-absent {
            color: #e74c3c;
            font-weight: 600;
        }
        
        .status-late {
            color: #f39c12;
            font-weight: 600;
        }
        
        .status-half-day {
            color: #3498db;
            font-weight: 600;
        }
        
        .admin-badge {
            background: #e74c3c;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: bold;
            margin-left: 5px;
        }
        
        /* Enhanced PDF Download Button Styles */
        .pdf-download-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            color: white;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .pdf-download-section::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 70%);
            transform: rotate(30deg);
        }
        
        .pdf-download-content {
            position: relative;
            z-index: 1;
        }
        
        .pdf-download-section h3 {
            font-size: 1.5rem;
            margin-bottom: 0.5rem;
            color: white;
        }
        
        .pdf-download-section p {
            margin-bottom: 1.5rem;
            opacity: 0.9;
            font-size: 1rem;
        }
        
        .btn-pdf {
            background: linear-gradient(45deg, #ff6b6b, #ee5a24);
            color: white;
            padding: 1rem 2rem;
            border: none;
            border-radius: 50px;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.4s ease;
            box-shadow: 0 6px 20px rgba(238, 90, 36, 0.4);
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
        }
        
        .btn-pdf:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(238, 90, 36, 0.6);
            background: linear-gradient(45deg, #ff7979, #ff3838);
        }
        
        .btn-pdf:active {
            transform: translateY(-1px);
        }
        
        .btn-pdf i {
            font-size: 1.3rem;
        }
        
        .download-options {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
            margin-top: 1.5rem;
        }
        
        .btn-pdf-outline {
            background: transparent;
            color: white;
            padding: 0.75rem 1.5rem;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 30px;
            font-size: 0.95rem;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-pdf-outline:hover {
            background: rgba(255,255,255,0.1);
            border-color: rgba(255,255,255,0.5);
            transform: translateY(-2px);
        }
        
        .report-period {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
        }
        
        .period-select {
            background: rgba(255,255,255,0.1);
            border: 1px solid rgba(255,255,255,0.3);
            border-radius: 6px;
            padding: 0.5rem 1rem;
            color: white;
            font-size: 0.9rem;
        }
        
        .period-select option {
            background: #667eea;
            color: white;
        }
        
        .profile-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .profile-info-card {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            border-left: 4px solid #3498db;
        }
        
        .profile-info-card h3 {
            color: #2c3e50;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .profile-info-card p {
            margin-bottom: 0.5rem;
            color: #555;
        }
        
        .alert {
            padding: 1rem;
            border-radius: 5px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .form-row {
                flex-direction: column;
            }
            
            .download-options {
                flex-direction: column;
                align-items: center;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Left Side Navigation -->
    <div class="sidebar">
        <div class="logo">
            <h2>Admin Panel</h2>
        </div>
        <div class="nav-links">
            <a href="#" class="active" onclick="showSection('dashboard')">
                <i class="fas fa-chart-bar"></i> Dashboard
            </a>
            <a href="#" onclick="showSection('attendance')">
                <i class="fas fa-clock"></i> Attendance
            </a>
            <a href="#" onclick="showSection('leave')">
                <i class="fas fa-clipboard-list"></i> Leave Record
            </a>
            <a href="#" onclick="showSection('employees')">
                <i class="fas fa-users"></i> Employees
            </a>
            <a href="#" onclick="showSection('reports')">
                <i class="fas fa-chart-line"></i> Reports
            </a>
            <a href="#" onclick="showSection('profile')">
                <i class="fas fa-user-cog"></i> Profile
            </a>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <h1>Admin Dashboard</h1>
            <div class="user-info">
                <span>Welcome, <strong><?php echo !empty($adminData['name']) ? htmlspecialchars($adminData['name']) : 'Admin'; ?></strong></span>
                <a href="logout.php" class="logout-btn">Logout</a>
            </div>
        </div>
        
        <div class="container">
            <!-- Success/Error Messages -->
            <?php if ($successMessage): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?php echo $successMessage; ?>
                </div>
            <?php endif; ?>
            
            <?php if ($errorMessage): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $errorMessage; ?>
                </div>
            <?php endif; ?>

            <!-- Dashboard Section -->
            <div id="dashboard" class="content-area active">
                <div class="welcome-section">
                    <h1>Administrator Panel</h1>
                    <p>You have full system access and administrative privileges</p>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <h4>Total Employees</h4>
                        <div class="stat-number"><?php echo $totalEmployees; ?></div>
                    </div>
                    <div class="stat-card">
                        <h4>Present Today</h4>
                        <div class="stat-number"><?php echo $presentCount; ?></div>
                    </div>
                    <div class="stat-card">
                        <h4>Attendance Rate</h4>
                        <div class="stat-number"><?php echo $attendanceRate; ?>%</div>
                    </div>
                    <div class="stat-card">
                        <h4>Pending Leave Requests</h4>
                        <div class="stat-number"><?php 
                            $pendingCount = 0;
                            foreach($leaveRequests as $request) {
                                if($request['status'] === 'Pending') $pendingCount++;
                            }
                            echo $pendingCount;
                        ?></div>
                    </div>
                </div>
            </div>

            <!-- Attendance Section -->
            <div id="attendance" class="content-area">
                <h2><i class="fas fa-clock"></i> Attendance Management</h2>
                <p>View and manage employee attendance records, check-ins, and time tracking.</p>
                
                <?php if($editingAttendanceId): ?>
                    <!-- Edit Attendance Form -->
                    <button class="back-btn" onclick="window.location.href='?section=attendance'">
                        <i class="fas fa-arrow-left"></i> Back to Attendance Records
                    </button>
                    
                    <div class="edit-form-container">
                        <h3 class="edit-form-title">
                            <i class="fas fa-edit"></i> Edit Attendance Record
                        </h3>
                        
                        <?php if($attendanceToEdit): ?>
                            <div class="attendance-details">
                                <p><strong>Employee:</strong> <?php echo $attendanceToEdit['employee_name']; ?></p>
                                <p><strong>Date:</strong> <?php echo $attendanceToEdit['date']; ?></p>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="update_attendance" value="1">
                                <input type="hidden" name="att_id" value="<?php echo $attendanceToEdit['att_id']; ?>">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="editAttendanceDate">Date</label>
                                        <input type="date" name="date" class="form-control" value="<?php echo $attendanceToEdit['date']; ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="editAttendanceEmployee">Employee</label>
                                        <select name="emp_id" class="form-control" required>
                                            <option value="">Select Employee</option>
                                            <?php foreach($employees as $employee): ?>
                                                <option value="<?php echo $employee['emp_id']; ?>" <?php if($attendanceToEdit['emp_id'] == $employee['emp_id']) echo 'selected'; ?>>
                                                    <?php echo $employee['name']; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="editClockIn">Clock In</label>
                                        <input type="time" name="clock_in" class="form-control" value="<?php echo $attendanceToEdit['clock_in']; ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="editClockOut">Clock Out</label>
                                        <input type="time" name="clock_out" class="form-control" value="<?php echo $attendanceToEdit['clock_out']; ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="editLunchOut">Lunch Out</label>
                                        <input type="time" name="lunch_out" class="form-control" value="<?php echo $attendanceToEdit['lunch_out']; ?>">
                                    </div>
                                    <div class="form-group">
                                        <label for="editLunchIn">Lunch In</label>
                                        <input type="time" name="lunch_in" class="form-control" value="<?php echo $attendanceToEdit['lunch_in']; ?>">
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">Update Attendance Record</button>
                                <button type="button" class="btn btn-warning" onclick="window.location.href='?section=attendance'">Cancel</button>
                            </form>
                        <?php else: ?>
                            <p>Attendance record not found.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <!-- Add New Attendance Form -->
                    <h3 class="section-title">Add New Attendance Record</h3>
                    <form method="POST">
                        <input type="hidden" name="add_attendance" value="1">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="attendanceDate">Date</label>
                                <input type="date" name="date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="attendanceEmployee">Employee</label>
                                <select name="emp_id" class="form-control" required>
                                    <option value="">Select Employee</option>
                                    <?php foreach($employees as $employee): ?>
                                        <option value="<?php echo $employee['emp_id']; ?>"><?php echo $employee['name']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="clockIn">Clock In</label>
                                <input type="time" name="clock_in" class="form-control">
                            </div>
                            <div class="form-group">
                                <label for="clockOut">Clock Out</label>
                                <input type="time" name="clock_out" class="form-control">
                            </div>
                            <div class="form-group">
                                <label for="lunchOut">Lunch Out</label>
                                <input type="time" name="lunch_out" class="form-control">
                            </div>
                            <div class="form-group">
                                <label for="lunchIn">Lunch In</label>
                                <input type="time" name="lunch_in" class="form-control">
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">Save Attendance Record</button>
                    </form>
                    
                    <!-- Attendance Records Table -->
                    <h3 class="section-title">Attendance Records</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Employee</th>
                                <th>Status</th>
                                <th>Clock In</th>
                                <th>Clock Out</th>
                                <th>Lunch Out</th>
                                <th>Lunch In</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($attendanceRecords as $record): ?>
                            <tr>
                                <td><?php echo $record['date']; ?></td>
                                <td><?php echo $record['employee_name']; ?></td>
                                <td>
                                    <span class="<?php 
                                        if($record['status'] === 'Present') echo 'status-present';
                                        if($record['status'] === 'Absent') echo 'status-absent';
                                        if($record['status'] === 'Late') echo 'status-late';
                                        if($record['status'] === 'Half Day') echo 'status-half-day';
                                    ?>"><?php echo $record['status']; ?></span>
                                </td>
                                <td><?php echo $record['clock_in'] ?: '-'; ?></td>
                                <td><?php echo $record['clock_out'] ?: '-'; ?></td>
                                <td><?php echo $record['lunch_out'] ?: '-'; ?></td>
                                <td><?php echo $record['lunch_in'] ?: '-'; ?></td>
                                <td class="action-buttons">
                                    <a href="?section=attendance&edit_attendance=<?php echo $record['att_id']; ?>" class="btn btn-info btn-sm">Edit</a>
                                    <a href="?section=attendance&delete_attendance=<?php echo $record['att_id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this attendance record?')">Delete</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Leave Record Section -->
            <div id="leave" class="content-area">
                <h2><i class="fas fa-clipboard-list"></i> Leave Records</h2>
                <p>Manage employee leave requests, approvals, and leave balances.</p>
                
                <h3 class="section-title">Leave Requests</h3>
                <table>
                    <thead>
                        <tr>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Employee</th>
                            <th>Leave Type</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($leaveRequests as $request): ?>
                        <tr>
                            <td><?php echo $request['start_date']; ?></td>
                            <td><?php echo $request['end_date']; ?></td>
                            <td><?php echo $request['employee_name']; ?></td>
                            <td><?php echo $request['leave_type']; ?></td>
                            <td>
                                <?php 
                                    $statusClass = '';
                                    if($request['status'] === 'Pending') $statusClass = 'status-pending';
                                    if($request['status'] === 'Approved') $statusClass = 'status-approved';
                                    if($request['status'] === 'Rejected') $statusClass = 'status-rejected';
                                ?>
                                <span class="<?php echo $statusClass; ?>"><?php echo $request['status']; ?></span>
                            </td>
                            <td class="action-buttons">
                                <?php if($request['status'] === 'Pending'): ?>
                                    <a href="?section=leave&update_leave_status=1&leave_id=<?php echo $request['leave_id']; ?>&status=Approved" class="btn btn-success btn-sm" onclick="return confirm('Approve this leave request?')">Approve</a>
                                    <a href="?section=leave&update_leave_status=1&leave_id=<?php echo $request['leave_id']; ?>&status=Rejected" class="btn btn-danger btn-sm" onclick="return confirm('Reject this leave request?')">Reject</a>
                                <?php endif; ?>
                                <a href="?section=leave&delete_leave=<?php echo $request['leave_id']; ?>" class="btn btn-warning btn-sm" onclick="return confirm('Delete this leave record?')">Delete</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Employees Section -->
            <div id="employees" class="content-area">
                <h2><i class="fas fa-users"></i> Employee Management</h2>
                <p>Manage employee information, positions, and account details.</p>
                
                <?php if($editingEmployeeId): ?>
                    <!-- Edit Employee Form -->
                    <button class="back-btn" onclick="window.location.href='?section=employees'">
                        <i class="fas fa-arrow-left"></i> Back to Employee List
                    </button>
                    
                    <div class="edit-form-container">
                        <h3 class="edit-form-title">
                            <i class="fas fa-edit"></i> Edit Employee
                        </h3>
                        
                        <?php if($employeeToEdit): ?>
                            <form method="POST">
                                <input type="hidden" name="update_employee" value="1">
                                <input type="hidden" name="employee_id" value="<?php echo $employeeToEdit['emp_id']; ?>">
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="editEmployeeName">Full Name</label>
                                        <input type="text" id="editEmployeeName" name="name" class="form-control" value="<?php echo htmlspecialchars($employeeToEdit['name']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="editEmployeePosition">Position</label>
                                        <input type="text" id="editEmployeePosition" name="position" class="form-control" value="<?php echo htmlspecialchars($employeeToEdit['position']); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="editEmployeeEmail">Email</label>
                                        <input type="email" id="editEmployeeEmail" name="email" class="form-control" value="<?php echo htmlspecialchars($employeeToEdit['email']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="editEmployeeStatus">Status</label>
                                        <select id="editEmployeeStatus" name="status" class="form-control" required>
                                            <option value="Active" <?php echo $employeeToEdit['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                                            <option value="Inactive" <?php echo $employeeToEdit['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="editEmployeePassword">New Password (leave blank to keep current)</label>
                                        <input type="password" id="editEmployeePassword" name="password" class="form-control">
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary">Update Employee</button>
                                <button type="button" class="btn btn-warning" onclick="window.location.href='?section=employees'">Cancel</button>
                            </form>
                        <?php else: ?>
                            <p>Employee not found.</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <!-- Add New Employee Form -->
                    <h3 class="section-title">Add New Employee</h3>
                    <form method="POST">
                        <input type="hidden" name="add_employee" value="1">
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="employeeName">Full Name</label>
                                <input type="text" id="employeeName" name="name" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="employeePosition">Position</label>
                                <select id="employeePosition" name="position" class="form-control" required>
                                    <option value="">Select Position</option>
                                    <option value="Manager">Manager</option>
                                    <option value="Developer">Developer</option>
                                    <option value="Designer">Designer</option>
                                    <option value="Analyst">Analyst</option>
                                    <option value="HR">HR</option>
                                    <option value="Accountant">Accountant</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="employeeEmail">Email</label>
                                <input type="email" id="employeeEmail" name="email" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="employeeStatus">Status</label>
                                <select id="employeeStatus" name="status" class="form-control" required>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn btn-primary">Add Employee</button>
                    </form>
                    
                    <!-- Employee List Table -->
                    <h3 class="section-title">Employee List</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Position</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Hire Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($employees as $employee): ?>
                            <tr>
                                <td>
                                    <?php echo $employee['name']; ?>
                                    <?php if($employee['position'] === 'Admin'): ?>
                                        <span class="admin-badge">ADMIN</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $employee['position']; ?></td>
                                <td><?php echo $employee['email']; ?></td>
                                <td><?php echo $employee['status']; ?></td>
                                <td><?php echo $employee['hire_date']; ?></td>
                                <td class="action-buttons">
                                    <a href="?section=employees&edit_employee=<?php echo $employee['emp_id']; ?>" class="btn btn-primary btn-sm">Edit</a>
                                    <?php if($employee['position'] !== 'Admin'): ?>
                                        <a href="?section=employees&delete_employee=<?php echo $employee['emp_id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this employee?')">Delete</a>
                                    <?php else: ?>
                                        <button class="btn btn-danger btn-sm" disabled title="Cannot delete admin">Delete</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Reports Section -->
            <div id="reports" class="content-area">
                <h2><i class="fas fa-chart-line"></i> Reports</h2>
                
                
                <!-- Enhanced PDF Download Section -->
                <div class="pdf-download-section">
                    <div class="pdf-download-content">
                        <h3>Generate Comprehensive Report</h3>
                        <p>Download detailed reports of all system data including employees, attendance, and leave records</p>
                        
                        <div class="report-period">
                            <select class="period-select" id="reportPeriod">
                                <option value="today">Today</option>
                                <option value="week">This Week</option>
                                <option value="month" selected>This Month</option>
                                <option value="quarter">This Quarter</option>
                                <option value="year">This Year</option>
                            </select>
                        </div>
                        
                        <div class="download-options">
                            <a href="?download=pdf&period=month" class="btn-pdf" id="pdfDownloadLink">
                                <i class="fas fa-file-pdf"></i>
                                Download PDF Report
                            </a>
                            <a href="?download=csv&period=month" class="btn-pdf-outline" id="csvDownloadLink">
                                <i class="fas fa-file-csv"></i>
                                CSV Format
                            </a>
                            </div>
                    </div>
                </div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <h4>Total Employees</h4>
                        <div class="stat-number"><?php echo count($employees); ?></div>
                    </div>
                    <div class="stat-card">
                        <h4>Average Attendance Rate</h4>
                        <div class="stat-number">92%</div>
                    </div>
                    <div class="stat-card">
                        <h4>Absence This Month</h4>
                        <div class="stat-number">8</div>
                    </div>
                    <div class="stat-card">
                        <h4>Leave Requests</h4>
                        <div class="stat-number"><?php echo count($leaveRequests); ?></div>
                    </div>
                </div>
            </div>

            <!-- Profile Section -->
            <div id="profile" class="content-area">
                <h2><i class="fas fa-user-cog"></i> Admin Profile</h2>
                <p>Manage your administrator account settings and preferences.</p>
                
                <div class="profile-info">
                    <div class="profile-info-card">
                        <h3><i class="fas fa-info-circle"></i> Account Information</h3>
                        <p><strong>Name:</strong> <?php echo !empty($adminData['name']) ? htmlspecialchars($adminData['name']) : 'Admin User'; ?></p>
                        <p><strong>Email:</strong> <?php echo !empty($adminData['email']) ? htmlspecialchars($adminData['email']) : 'admin@company.com'; ?></p>
                        <p><strong>Role:</strong> Administrator</p>
                        <p><strong>Last Login:</strong> <?php echo date('Y-m-d H:i:s'); ?></p>
                    </div>
                    
                    <div class="profile-info-card">
                        <h3><i class="fas fa-cog"></i> Account Status</h3>
                        <p><strong>Status:</strong> <?php echo !empty($adminData['status']) ? $adminData['status'] : 'Active'; ?></p>
                        <p><strong>Member Since:</strong> <?php echo !empty($adminData['hire_date']) ? $adminData['hire_date'] : date('Y-m-d', strtotime('-1 year')); ?></p>
                    </div>
                </div>
                
                <h3 class="section-title">Update Profile Information</h3>
                
                <form method="POST">
                    <input type="hidden" name="update_profile" value="1">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Full Name</label>
                            <input type="text" id="name" name="name" class="form-control" value="<?php echo !empty($adminData['name']) ? htmlspecialchars($adminData['name']) : 'Admin User'; ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input type="email" id="email" name="email" class="form-control" value="<?php echo !empty($adminData['email']) ? htmlspecialchars($adminData['email']) : 'admin@company.com'; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="position">Position</label>
                            <input type="text" id="position" name="position" class="form-control" value="<?php echo !empty($adminData['position']) ? htmlspecialchars($adminData['position']) : 'Admin'; ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">New Password</label>
                            <input type="password" id="password" name="password" class="form-control" placeholder="Leave blank to keep current password">
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Update Profile
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showSection(sectionId) {
            // Hide all sections
            document.querySelectorAll('.content-area').forEach(section => {
                section.classList.remove('active');
            });
            
            // Show selected section
            document.getElementById(sectionId).classList.add('active');
            
            // Update active nav link
            document.querySelectorAll('.nav-links a').forEach(link => {
                link.classList.remove('active');
            });
            
            // Find and activate the clicked nav link
            event.target.classList.add('active');
        }
        
        // Check if we need to show a specific section based on URL parameters
        window.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const section = urlParams.get('section');
            
            if (section) {
                showSection(section);
            }
            
            // If editing an attendance record, make sure the attendance section is active
            const editAttendance = urlParams.get('edit_attendance');
            if (editAttendance) {
                showSection('attendance');
            }
            
            // If editing an employee, make sure the employees section is active
            const editEmployee = urlParams.get('edit_employee');
            if (editEmployee) {
                showSection('employees');
            }
        });

        // Update download links based on selected period
        document.addEventListener('DOMContentLoaded', function() {
            const reportPeriod = document.getElementById('reportPeriod');
            const pdfDownloadLink = document.getElementById('pdfDownloadLink');
            const csvDownloadLink = document.getElementById('csvDownloadLink');
            const excelDownloadLink = document.getElementById('excelDownloadLink');
            
            function updateDownloadLinks() {
                const period = reportPeriod.value;
                
                if (pdfDownloadLink) {
                    const pdfBaseHref = pdfDownloadLink.getAttribute('href').split('?')[0];
                    pdfDownloadLink.setAttribute('href', pdfBaseHref + '?download=pdf&period=' + period);
                }
                
                if (csvDownloadLink) {
                    const csvBaseHref = csvDownloadLink.getAttribute('href').split('?')[0];
                    csvDownloadLink.setAttribute('href', csvBaseHref + '?download=csv&period=' + period);
                }
                
                if (excelDownloadLink) {
                    const excelBaseHref = excelDownloadLink.getAttribute('href').split('?')[0];
                    excelDownloadLink.setAttribute('href', excelBaseHref + '?download=excel&period=' + period);
                }
            }
            
            if (reportPeriod) {
                reportPeriod.addEventListener('change', updateDownloadLinks);
                // Initialize on load
                updateDownloadLinks();
            }
        });
    </script>
</body>
</html>
<?php
// Close database connection
$conn->close();
?>