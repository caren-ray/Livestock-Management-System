<?php 
session_start();
$is_admin = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin' && !empty($_SESSION['admin_username']);

// Backward compatibility for old admin sessions created before role keys were added.
if (!$is_admin && !empty($_SESSION['username']) && empty($_SESSION['pid']) && empty($_SESSION['eid'])) {
  $_SESSION['admin_username'] = $_SESSION['username'];
  $_SESSION['user_role'] = 'admin';
  $is_admin = true;
}

if (!$is_admin) {
  if (!empty($_SESSION['pid'])) {
    header("Location:user-panel.php");
    exit;
  }
  if (!empty($_SESSION['eid'])) {
    header("Location:emp-panel.php");
    exit;
  }
  header("Location:index.php");
  exit;
}

require_once __DIR__ . '/db.php';

mysqli_query(
  $con,
  "CREATE TABLE IF NOT EXISTS animal_requests (
    request_id INT(11) NOT NULL AUTO_INCREMENT,
    pid INT(11) NOT NULL,
    animal_id VARCHAR(10) NOT NULL,
    request_type ENUM('Purchase','Inquiry') NOT NULL DEFAULT 'Inquiry',
    message VARCHAR(255) NOT NULL,
    preferred_contact VARCHAR(100) DEFAULT NULL,
    status ENUM('Pending','Approved','Rejected','Fulfilled') NOT NULL DEFAULT 'Pending',
    admin_note VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
mysqli_query(
  $con,
  "ALTER TABLE animal_requests
   MODIFY status ENUM('Pending','Approved','Rejected','Fulfilled') NOT NULL DEFAULT 'Pending'"
);

function redirect_with_flash($message, $type, $tab_hash) {
  $_SESSION['flash_msg'] = $message;
  $_SESSION['flash_type'] = $type;
  header("Location: admin-panel1.php#" . $tab_hash);
  exit;
}

function request_cancelled_by_user($status, $admin_note = '') {
  return trim((string)$status) === 'Rejected'
    && strpos(trim((string)$admin_note), 'Cancelled by user before review.') === 0;
}

function request_status_label($request_type, $status, $admin_note = '') {
  $request_type = trim((string)$request_type);
  $status = trim((string)$status);
  $admin_note = trim((string)$admin_note);

  if (request_cancelled_by_user($status, $admin_note)) {
    return 'Cancelled';
  }

  if ($request_type === 'Inquiry') {
    if ($status === 'Pending') {
      return 'Pending Review';
    }
    if ($status === 'Approved') {
      return 'Responded';
    }
    if ($status === 'Rejected') {
      return 'Closed';
    }
  }

  if ($request_type === 'Purchase' && $status === 'Approved') {
    return 'Approved (Awaiting Employee)';
  }

  return $status;
}

function lms_h($value) {
  return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['empsub'])) {
    $emp = trim($_POST['emp'] ?? '');
    $emppassword = $_POST['emppassword'] ?? '';
    $confirm_password = $_POST['cdpassword'] ?? '';
    $empemail = trim($_POST['empemail'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $role = trim($_POST['role'] ?? '');
    $salary_raw = trim($_POST['salary'] ?? '');
    $errors = [];

    if ($emp === '' || !preg_match('/^[A-Za-z ]+$/', $emp)) {
      $errors[] = "Employee name should contain only letters and spaces.";
    }
    if (!filter_var($empemail, FILTER_VALIDATE_EMAIL)) {
      $errors[] = "Please enter a valid email address.";
    }
    if (!preg_match('/^\d{10,15}$/', $phone)) {
      $errors[] = "Phone must contain 10 to 15 digits only.";
    }
    if ($role === '' || !preg_match('/^[A-Za-z ]{2,80}$/', $role)) {
      $errors[] = "Employee role should contain only letters and spaces.";
    }
    if (strlen($emppassword) < 6) {
      $errors[] = "Password must be at least 6 characters.";
    }
    if ($emppassword !== $confirm_password) {
      $errors[] = "Password and Confirm Password do not match.";
    }
    if (!ctype_digit($salary_raw) || (int)$salary_raw < 0) {
      $errors[] = "Salary must be a positive whole number.";
    }

    if (!empty($errors)) {
      redirect_with_flash(implode(' ', $errors), 'danger', 'list-settings');
    }

    $salary = (int)$salary_raw;

    $stmt_check = mysqli_prepare($con, "SELECT eid FROM emptb WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_check, "s", $empemail);
    mysqli_stmt_execute($stmt_check);
    mysqli_stmt_store_result($stmt_check);
    if (mysqli_stmt_num_rows($stmt_check) > 0) {
      mysqli_stmt_close($stmt_check);
      redirect_with_flash("Employee email already exists.", 'warning', 'list-settings');
    }
    mysqli_stmt_close($stmt_check);

    $hashed_emp_password = lms_password_hash_value($emppassword);
    $stmt_insert = mysqli_prepare($con, "INSERT INTO emptb(username,password,email,phone,role,salary) VALUES (?,?,?,?,?,?)");
    mysqli_stmt_bind_param($stmt_insert, "sssssi", $emp, $hashed_emp_password, $empemail, $phone, $role, $salary);
    $ok = mysqli_stmt_execute($stmt_insert);
    mysqli_stmt_close($stmt_insert);

    if ($ok) {
      redirect_with_flash("Employee added successfully.", 'success', 'list-settings');
    }
    redirect_with_flash("Unable to add employee. Please check entered values.", 'danger', 'list-settings');
  }

  if (isset($_POST['empsub1'])) {
    $empemail = trim($_POST['empemail'] ?? '');
    if (!filter_var($empemail, FILTER_VALIDATE_EMAIL)) {
      redirect_with_flash("Please enter a valid employee email to delete.", 'danger', 'list-settings1');
    }

    $stmt_delete = mysqli_prepare($con, "DELETE FROM emptb WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt_delete, "s", $empemail);
    mysqli_stmt_execute($stmt_delete);
    $affected = mysqli_stmt_affected_rows($stmt_delete);
    mysqli_stmt_close($stmt_delete);

    if ($affected > 0) {
      redirect_with_flash("Employee removed successfully.", 'success', 'list-settings1');
    }
    redirect_with_flash("No employee found for that email.", 'warning', 'list-settings1');
  }

  if (isset($_POST['req_update'])) {
    $request_id = (int)($_POST['request_id'] ?? 0);
    $status = trim($_POST['status'] ?? '');
    $admin_note = trim($_POST['admin_note'] ?? '');
    $allowed_status = ['Pending', 'Approved', 'Rejected'];

    if ($request_id <= 0 || !in_array($status, $allowed_status, true)) {
      redirect_with_flash("Invalid request update payload.", 'danger', 'list-requests');
    }
    if (strlen($admin_note) > 255) {
      redirect_with_flash("Admin note is too long.", 'danger', 'list-requests');
    }

    $request_stmt = mysqli_prepare($con, "SELECT request_id, animal_id, request_type, status FROM animal_requests WHERE request_id = ? LIMIT 1");
    if (!$request_stmt) {
      redirect_with_flash("Unable to validate request right now.", 'danger', 'list-requests');
    }
    mysqli_stmt_bind_param($request_stmt, "i", $request_id);
    mysqli_stmt_execute($request_stmt);
    $request_result = mysqli_stmt_get_result($request_stmt);
    $request_row = $request_result ? mysqli_fetch_assoc($request_result) : null;
    mysqli_stmt_close($request_stmt);

    if (!$request_row) {
      redirect_with_flash("Request was not found.", 'warning', 'list-requests');
    }

    $current_status = trim($request_row['status'] ?? '');
    $request_type = trim($request_row['request_type'] ?? '');
    $animal_id = strtoupper(trim($request_row['animal_id'] ?? ''));

    if ($current_status !== 'Pending') {
      redirect_with_flash("Admin decision is final. Only Pending requests can be updated.", 'warning', 'list-requests');
    }

    if ($request_type === 'Inquiry' && in_array($status, ['Approved', 'Rejected'], true) && $admin_note === '') {
      redirect_with_flash("Please add an admin note before responding or closing an inquiry.", 'warning', 'list-requests');
    }

    // Tight guardrails for approval: only actionable purchase requests should become Approved.
    if ($status === 'Approved' && $request_type === 'Purchase') {
      $animal_stmt = mysqli_prepare($con, "SELECT status FROM animals WHERE animal_id = ? LIMIT 1");
      if (!$animal_stmt) {
        redirect_with_flash("Unable to validate animal status.", 'danger', 'list-requests');
      }
      mysqli_stmt_bind_param($animal_stmt, "s", $animal_id);
      mysqli_stmt_execute($animal_stmt);
      $animal_result = mysqli_stmt_get_result($animal_stmt);
      $animal_row = $animal_result ? mysqli_fetch_assoc($animal_result) : null;
      mysqli_stmt_close($animal_stmt);

      $animal_status = trim($animal_row['status'] ?? '');
      if (!$animal_row || $animal_status !== 'Active') {
        redirect_with_flash("Cannot approve purchase request. Animal is not Active.", 'warning', 'list-requests');
      }

      $sale_stmt = mysqli_prepare($con, "SELECT sale_id FROM sales_records WHERE animal_id = ? LIMIT 1");
      if (!$sale_stmt) {
        redirect_with_flash("Unable to verify existing sales.", 'danger', 'list-requests');
      }
      mysqli_stmt_bind_param($sale_stmt, "s", $animal_id);
      mysqli_stmt_execute($sale_stmt);
      $sale_result = mysqli_stmt_get_result($sale_stmt);
      $sale_exists = $sale_result && mysqli_num_rows($sale_result) > 0;
      mysqli_stmt_close($sale_stmt);

      if ($sale_exists) {
        redirect_with_flash("Cannot approve purchase request. Animal already has a sale record.", 'warning', 'list-requests');
      }

      $approved_stmt = mysqli_prepare(
        $con,
        "SELECT request_id
         FROM animal_requests
         WHERE animal_id = ?
           AND request_type = 'Purchase'
           AND status = 'Approved'
           AND request_id <> ?
         LIMIT 1"
      );
      if (!$approved_stmt) {
        redirect_with_flash("Unable to validate approval conflicts.", 'danger', 'list-requests');
      }
      mysqli_stmt_bind_param($approved_stmt, "si", $animal_id, $request_id);
      mysqli_stmt_execute($approved_stmt);
      $approved_result = mysqli_stmt_get_result($approved_stmt);
      $has_other_approved = $approved_result && mysqli_num_rows($approved_result) > 0;
      mysqli_stmt_close($approved_stmt);

      if ($has_other_approved) {
        redirect_with_flash("Another purchase request for this animal is already Approved.", 'warning', 'list-requests');
      }

      $fulfilled_stmt = mysqli_prepare(
        $con,
        "SELECT request_id
         FROM animal_requests
         WHERE animal_id = ?
           AND request_type = 'Purchase'
           AND status = 'Fulfilled'
         LIMIT 1"
      );
      if (!$fulfilled_stmt) {
        redirect_with_flash("Unable to verify fulfillment status.", 'danger', 'list-requests');
      }
      mysqli_stmt_bind_param($fulfilled_stmt, "s", $animal_id);
      mysqli_stmt_execute($fulfilled_stmt);
      $fulfilled_result = mysqli_stmt_get_result($fulfilled_stmt);
      $has_fulfilled = $fulfilled_result && mysqli_num_rows($fulfilled_result) > 0;
      mysqli_stmt_close($fulfilled_stmt);

      if ($has_fulfilled) {
        redirect_with_flash("Cannot approve purchase request. Animal already has a fulfilled request.", 'warning', 'list-requests');
      }
    }

    $stmt = mysqli_prepare($con, "UPDATE animal_requests SET status = ?, admin_note = ? WHERE request_id = ?");
    if (!$stmt) {
      redirect_with_flash("Unable to update request right now.", 'danger', 'list-requests');
    }
    mysqli_stmt_bind_param($stmt, "ssi", $status, $admin_note, $request_id);
    $exec_ok = mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if (!$exec_ok) {
      redirect_with_flash("Unable to update request.", 'danger', 'list-requests');
    }
    if ($affected > 0) {
      redirect_with_flash("Request status updated successfully.", 'success', 'list-requests');
    }
    redirect_with_flash("No changes saved (same values or request not found).", 'warning', 'list-requests');
  }
}

$flash_msg = $_SESSION['flash_msg'] ?? '';
$flash_type = $_SESSION['flash_type'] ?? 'info';
unset($_SESSION['flash_msg'], $_SESSION['flash_type']);

$emp_search = trim($_GET['emp_contact'] ?? '');
$user_search = trim($_GET['user_contact'] ?? '');
$req_term = trim($_GET['req_term'] ?? '');
$req_status = trim($_GET['req_status'] ?? '');
$animal_term = trim($_GET['animal_term'] ?? '');
$animal_purpose = trim($_GET['animal_purpose'] ?? '');
$animal_status = trim($_GET['animal_status'] ?? '');
$animal_county = trim($_GET['animal_county'] ?? '');
$emp_search = substr($emp_search, 0, 100);
$user_search = substr($user_search, 0, 100);
$req_term = substr($req_term, 0, 100);
$req_status = substr($req_status, 0, 20);
$animal_term = substr($animal_term, 0, 100);
$animal_purpose = substr($animal_purpose, 0, 20);
$animal_status = substr($animal_status, 0, 20);
$animal_county = substr($animal_county, 0, 50);
$allowed_animal_purposes = ['Dairy', 'Breeding', 'Beef'];
$allowed_animal_statuses = ['Active', 'Sold', 'Deceased'];

// --- Dashboard Stats Queries ---
$query_animals = "SELECT COUNT(*) AS total_animals FROM animals";
$result_animals = mysqli_query($con, $query_animals);
$data_animals = mysqli_fetch_assoc($result_animals);
$animalCount = $data_animals['total_animals'];

$query_emps = "SELECT COUNT(*) AS total_emps FROM emptb";
$result_emps = mysqli_query($con, $query_emps);
$data_emps = mysqli_fetch_assoc($result_emps);
$empCount = $data_emps['total_emps'];

$query_health = "SELECT COUNT(*) AS total_health FROM health_records";
$result_health = mysqli_query($con, $query_health);
$data_health = mysqli_fetch_assoc($result_health);
$healthCount = $data_health['total_health'];

$query_breeding = "SELECT COUNT(*) AS total_breeding FROM breeding_records";
$result_breeding = mysqli_query($con, $query_breeding);
$data_breeding = mysqli_fetch_assoc($result_breeding);
$breedingCount = $data_breeding['total_breeding'];

$query_meds = "SELECT COUNT(*) AS total_meds FROM medicines";
$result_meds = mysqli_query($con, $query_meds);
$data_meds = mysqli_fetch_assoc($result_meds);
$medCount = $data_meds['total_meds'];

// --- Sales Count Query ---
$query_sales = "SELECT COUNT(*) AS total_sales FROM sales_records";
$result_sales = mysqli_query($con, $query_sales);
$data_sales = mysqli_fetch_assoc($result_sales);
$salesCount = $data_sales['total_sales'];

// --- Feed Count Query ---
$query_feed = "SELECT COUNT(*) AS total_feed FROM feeding_records";
$result_feed = mysqli_query($con, $query_feed);
$data_feed = mysqli_fetch_assoc($result_feed);
$feedCount = $data_feed['total_feed']; 

// --- Client Requests Count Query ---
$query_requests = "SELECT COUNT(*) AS total_requests FROM animal_requests";
$result_requests = mysqli_query($con, $query_requests);
$data_requests = mysqli_fetch_assoc($result_requests);
$requestCount = $data_requests['total_requests'];

?>
<!DOCTYPE html>
<html lang="en">
  <head>

	<title>Livestock Management System</title>
	<link rel="icon" type="image/x-icon" href="favicon.ico"/>
    <link rel="stylesheet" href="brand.css">
	<meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    
	    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
	    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
	    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/css/bootstrap.min.css" integrity="sha384-/Y6pD6FV/Vv2HJnA6t+vslU6fwYXjCFtcEpHbNJ0lyAFsXTsjBbfaDjzALeQsN6M" crossorigin="anonymous">
        <link rel="stylesheet" href="vendor/DataTables/css/jquery.dataTables.min.css">
    
	    <style >
	        :root {
            --primary-dark-green: #122f20;
            --primary-dark-hover: #184d33;
            --primary-accent-green: #6AE388;
            
            --background-light: #F7FBF7;
            --text-dark: #1A2F25;
            --text-light: #FFFFFF;
            --card-background: #EAF7EB;
            --card-icon-bg: #D4EDDA;
        }
    
        body {
            font-family: 'Poppins', sans-serif;
            background-color: var(--background-light);
            display: flex; /* Use flexbox for layout */
            overflow-x: hidden;
        }

        /* --- Sidebar Styling --- */
        .sidebar {
            width: 250px;
            background-color: var(--primary-dark-green);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            padding-top: 20px;
            color: var(--text-light);
            border-top-right-radius: 15px; /* Rounded corner like image */
            border-bottom-right-radius: 15px;
            overflow-y: auto;
            z-index: 1030;
        }
        
        .sidebar-header {
            text-align: center;
            padding: 10px 16px;
            margin-bottom: 20px;
        }

        .list-group {
            border-radius: 0;
        }

        .list-group-item {
            background-color: var(--primary-dark-green);
            color: var(--text-light);
            border: none;
            padding: 15px 35px;
            font-size: 1.1rem;
            opacity: 0.8;
            transition: all 0.3s ease;
            border-left: 4px solid transparent; 
        }
        
        .list-group-item:hover {
            background-color: var(--primary-dark-hover);
            color: var(--primary-light);
            opacity: 1;
        }

        .list-group-item.active {
            background-color: var(--primary-dark-green) !important;
            color: var(--primary-accent-green) !important; 
            font-weight: bold;
            opacity: 1;
            border: none;
            border-left: 4px solid var(--primary-accent-green);
            padding-left: 31px; 
        }
        
        /* --- Dropdown Styling --- */
        .sidebar-heading {
            padding: 10px 35px;
            font-size: 0.9rem;
            font-weight: 600;
            color: #888; 
            text-transform: uppercase;
            margin-top: 10px;
        }
        
        .list-group-item.sidebar-heading {
            color: #888 !important;
            font-weight: 600;
            font-size: 0.9rem;
            opacity: 1;
            background-color: var(--primary-dark-green) !important;
        }
        .list-group-item.sidebar-heading:hover {
            border-left: 4px solid transparent;
            padding-left: 35px;
        }

        .submenu {
            padding-left: 15px; 
            background-color: #0f251a; 
        }
        .submenu .list-group-item {
            font-size: 0.95rem;
            padding: 10px 35px;
            opacity: 0.7;
        }
        .submenu .list-group-item:hover {
            opacity: 1;
        }
        
        .sidebar-toggle {
            cursor: pointer;
        }
        .sidebar-toggle::after {
            content: '+';
            float: right;
            font-size: 1.5rem;
            font-weight: 200;
            transition: transform 0.3s ease;
        }
        .sidebar-toggle[aria-expanded="true"]::after {
            content: '−'; /* Minus sign */
        }

        /* --- Content Area Styling --- */
	        .main-content {
	            margin-left: 250px; 
	            padding: 30px;
	            width: calc(100% - 250px);
	        }
        .main-content h3, .main-content h4 {
            font-family: 'Poppins', sans-serif;
            font-weight: 600;
            color: var(--text-dark);
        }

        /* --- New Stat Card Styling --- */
       .stat-card {
            background-color: var(--card-background);
            border-radius: 12px;
            padding: 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1); 
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: scale(1.02);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }           

        .stat-card-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: var(--card-icon-bg); 
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: var(--primary-dark-green);
            margin-right: 20px;
        }
        .stat-card-info h5 {
            font-size: 1rem;
            color: #888;
            margin-bottom: 5px;
        }
        .stat-card-info h2 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }
        .stat-card-info a {
            text-decoration: none;
        }
        .stat-card-info a:hover h2,
        .stat-card-info a:hover h5 {
            color: var(--primary-dark-green);
        }

        /* --- Chart Card Styling --- */
        .chart-card {
            background-color: #fff;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 20px;
        }

        /* --- Small Stat Card Styling --- */
        .small-stat-card {
            background-color: var(--card-background);
            border-radius: 12px;
            padding: 15px;
            display: flex;
            align-items: center;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 15px;
            transition: all 0.3s ease;
        }
        .small-stat-card:hover {
            transform: scale(1.02);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        .small-stat-card-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--card-icon-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: var(--primary-dark-green);
            margin-right: 15px;
        }
        .small-stat-card-info h5 {
            font-size: 0.9rem;
            color: #888;
            margin-bottom: 0;
        }
        .small-stat-card-info h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }
        .small-stat-card-info a {
            text-decoration: none;
        }


        /* --- Table Styling --- */
        .table {
            border-collapse: collapse; 
            width: 100%;
        }
	        .table thead th {
	            border-bottom: 2px solid var(--primary-dark-green);
	            color: var(--text-dark);
	            font-weight: 600;
	            padding: 12px 15px;
	        }
        .table tbody td {
            padding: 12px 15px;
        }

        /* Keep wide request data inside its own scroll area (not the whole page). */
        #list-requests .dataTables_wrapper {
            width: 100%;
            overflow-x: auto;
        }
        #list-requests .admin-data-table {
            min-width: 1150px;
        }

        .table-striped tbody tr:nth-of-type(odd) {
            background-color: rgba(0,0,0,0.02);
        }
        .table-hover tbody tr:hover {
            background-color: var(--card-background);
        }
        
        .btn-report {
            background-color: var(--primary-accent-green);
            border-color: var(--primary-accent-green);
            color: var(--primary-dark-green);
            font-weight: 600;
            border-radius: 8px;
            padding: 0.5rem 1rem;
            margin-bottom: 15px;
        }
        .btn-report:hover {
            background-color: #58c270;
            border-color: #58c270;
            color: var(--primary-dark-green);
        }
        
        .btn-primary {
            background-color: var(--primary-dark-green);
            border-color: var(--primary-dark-green);
            border-radius: 8px;
            font-weight: 500;
            padding: 0.5rem 1rem;
        }
        .btn-primary:hover {
            background-color: var(--primary-dark-hover);
            border-color: var(--primary-dark-hover);
        }
        
        .btn-warning {
             background-color: #e6c200;
             border-color: #e6c200;
             color: white;
             border-radius: 6px;
             font-size: 0.9rem;
             padding: 0.3rem 0.6rem;
        }

        .form-control {
            border-radius: 8px;
        }

        /* Hide the old header */
        .navbar { 
            display: none !important;
        }
        
    </style>
    </head>

  <body>
    
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="brand-badge brand-badge--sidebar" aria-label="Livestock Management System">
                <img class="brand-badge__logo brand-badge__logo--full" src="brand-logo.png" alt="Livestock Management System logo">
            </div>
        </div>
        <div class="list-group" id="list-tab" role="tablist">
          <a class="list-group-item list-group-item-action active" id="list-dash-list" data-toggle="list" href="#list-dash" role="tab" aria-controls="home">Dashboard</a>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#view-data-submenu" role="button" aria-expanded="false" aria-controls="view-data-submenu">View Data</a>
          <div class="collapse" id="view-data-submenu">
              <div class="list-group submenu">
                  <a class="list-group-item list-group-item-action" href="#list-animal" id="list-animal-list" role="tab" data-toggle="list" aria-controls="home">Animals List</a>
                  <a class="list-group-item list-group-item-action" href="#list-med" id="list-med-list"  role="tab" data-toggle="list" aria-controls="home">Medicines List</a>
                  <a class="list-group-item list-group-item-action" href="#list-health" id="list-health-list"  role="tab" data-toggle="list" aria-controls="home">Health Records</a>
                  <a class="list-group-item list-group-item-action" href="#list-breeding" id="list-breeding-list"  role="tab" data-toggle="list" aria-controls="home">Breeding Records</a>
                  <a class="list-group-item list-group-item-action" href="#list-feed" id="list-feed-list"  role="tab" data-toggle="list" aria-controls="home">Feed Records</a>
                  <a class="list-group-item list-group-item-action" href="#list-sales" id="list-sales-list"  role="tab" data-toggle="list" aria-controls="home">Sales Records</a>
              </div>
          </div>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#manage-users-submenu" role="button" aria-expanded="false" aria-controls="manage-users-submenu">Manage Users</a>
          <div class="collapse" id="manage-users-submenu">
              <div class="list-group submenu">
                <a class="list-group-item list-group-item-action" href="#list-emp" id="list-emp-list"  role="tab"     aria-controls="home" data-toggle="list">Employee List</a>
                <a class="list-group-item list-group-item-action" href="#list-user" id="list-user-list"  role="tab" data-toggle="list" aria-controls="home">User List</a>
                <a class="list-group-item list-group-item-action" href="#list-requests" id="list-requests-list" role="tab" data-toggle="list" aria-controls="home">Client Requests</a>
                <a class="list-group-item list-group-item-action" href="#list-settings" id="list-adoc-list"  role="tab" data-toggle="list" aria-controls="home">Add Employee</a>
                <a class="list-group-item list-group-item-action" href="#list-settings1" id="list-ddoc-list"  role="tab" data-toggle="list" aria-controls="home">Delete Employee</a>
              </div>
          </div>
          
          <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
        </div><br>
    </div>
    
	    <div class="main-content">
	        <h3 style="padding-bottom: 20px;"> WELCOME ADMIN </h3>
            <?php if ($flash_msg !== '') { ?>
              <div id="flash-alert" class="alert alert-<?php echo htmlspecialchars($flash_type); ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($flash_msg); ?>
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                  <span aria-hidden="true">&times;</span>
                </button>
              </div>
            <?php } ?>
	        
	        <div class="tab-content" id="nav-tabContent">

          <div class="tab-pane fade show active" id="list-dash" role="tabpanel" aria-labelledby="list-dash-list">
            
            <div class="row">
              <div class="col-md-4">
                <a href="#list-animal" onclick="clickDiv('#list-animal-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-paw"></i></div>
                    <div class="stat-card-info">
                        <h5>Total Animals</h5>
                        <h2><?php echo $animalCount; ?></h2>
                    </div>
                </div>
                </a>
              </div>
              <div class="col-md-4">
                <a href="#list-emp" onclick="clickDiv('#list-emp-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-users"></i></div>
                    <div class="stat-card-info">
                        <h5>Total Employees</h5>
                        <h2><?php echo $empCount; ?></h2>
                    </div>
                </div>
                </a>
              </div>
              <div class="col-md-4">
                <a href="#list-sales" onclick="clickDiv('#list-sales-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-money"></i></div>
                    <div class="stat-card-info">
                        <h5>Sales Records</h5>
                        <h2><?php echo $salesCount; ?></h2>
                    </div>
                </div>
                </a>
              </div>
              <div class="col-md-4">
                <a href="#list-requests" onclick="clickDiv('#list-requests-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-file-text-o"></i></div>
                    <div class="stat-card-info">
                        <h5>Client Requests</h5>
                        <h2><?php echo $requestCount; ?></h2>
                    </div>
                </div>
                </a>
              </div>
            </div>
            <div class="row">
                <div class="col-md-12">
                    <div class="chart-card">
                        <h4 style="margin-bottom: 18px;">Operations Snapshot</h4>
                        <div class="row">
                            <div class="col-md-6 col-lg-3">
                                <a href="#list-health" onclick="clickDiv('#list-health-list')" style="text-decoration:none;">
                                <div class="small-stat-card">
                                    <div class="small-stat-card-icon"><i class="fa fa-heartbeat"></i></div>
                                    <div class="small-stat-card-info">
                                        <h5>Health Records</h5>
                                        <h2><?php echo $healthCount; ?></h2>
                                    </div>
                                </div>
                                </a>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <a href="#list-breeding" onclick="clickDiv('#list-breeding-list')" style="text-decoration:none;">
                                <div class="small-stat-card">
                                    <div class="small-stat-card-icon"><i class="fa fa-venus-mars"></i></div>
                                    <div class="small-stat-card-info">
                                        <h5>Breeding Records</h5>
                                        <h2><?php echo $breedingCount; ?></h2>
                                    </div>
                                </div>
                                </a>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <a href="#list-feed" onclick="clickDiv('#list-feed-list')" style="text-decoration:none;">
                                <div class="small-stat-card">
                                    <div class="small-stat-card-icon"><i class="fa fa-cutlery"></i></div>
                                    <div class="small-stat-card-info">
                                        <h5>Feed Records</h5>
                                        <h2><?php echo $feedCount; ?></h2>
                                    </div>
                                </div>
                                </a>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <a href="#list-med" onclick="clickDiv('#list-med-list')" style="text-decoration:none;">
                                <div class="small-stat-card">
                                    <div class="small-stat-card-icon"><i class="fa fa-medkit"></i></div>
                                    <div class="small-stat-card-info">
                                        <h5>Medicines</h5>
                                        <h2><?php echo $medCount; ?></h2>
                                    </div>
                                </div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
          </div>
          
	          <div class="tab-pane fade" id="list-emp" role="tabpanel" aria-labelledby="list-emp-list">
	            <form class="form-group" action="admin-panel1.php#list-emp" method="get" style="margin-bottom: 15px;">
	              <div class="row">
	                <div class="col-md-10"><input type="text" name="emp_contact" placeholder="Search by email, employee name, or role" class = "form-control" value="<?php echo htmlspecialchars($emp_search); ?>"></div>
	                <div class="col-md-2"><input type="submit" class="btn btn-primary" value="Search"></div>
	              </div>
	            </form>
	            <a href="report-employees.php" target="_blank" class="btn btn-report"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
	                <thead>
	                  <tr>
	                    <th scope="col">Employee Name</th>
                    <th scope="col">Email</th>
                    <th scope="col">Phone</th>
                    <th scope="col">Role</th>
                    <th scope="col">Salary</th>
                  </tr>
                </thead>
                <tbody>
	                  <?php
                        $emp_clause = "";
                        if ($emp_search !== '') {
                          $emp_search_sql = mysqli_real_escape_string($con, $emp_search);
                          $emp_clause = " WHERE email LIKE '%".$emp_search_sql."%' OR username LIKE '%".$emp_search_sql."%' OR role LIKE '%".$emp_search_sql."%'";
                        }
                        $query = "SELECT username, email, phone, role, salary FROM emptb" . $emp_clause . " ORDER BY eid DESC";
                        $result = mysqli_query($con,$query);
                        if ($result && mysqli_num_rows($result) > 0) {
                          while ($row = mysqli_fetch_array($result)){
                            echo "<tr>
                              <td>".htmlspecialchars($row['username'])."</td>
                              <td>".htmlspecialchars($row['email'])."</td>
                              <td>".htmlspecialchars($row['phone'])."</td>
                              <td>".htmlspecialchars($row['role'])."</td>
                              <td>".htmlspecialchars(lms_format_currency($row['salary'], 0))."</td>
                            </tr>";
                          }
                        }
	                  ?>
	                </tbody>
	            </table>
	            <br>
	          </div>
          
	          <div class="tab-pane fade" id="list-user" role="tabpanel" aria-labelledby="list-user-list">
	            <form class="form-group" action="admin-panel1.php#list-user" method="get" style="margin-bottom: 15px;">
	              <div class="row">
	                <div class="col-md-10"><input type="text" name="user_contact" placeholder="Search by contact, name, email, or county" class = "form-control" value="<?php echo htmlspecialchars($user_search); ?>"></div>
	                <div class="col-md-2"><input type="submit" class="btn btn-primary" value="Search"></div>
	              </div>
	            </form>
	            <a href="report-users.php" target="_blank" class="btn btn-report"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                  <th scope="col">User ID</th>
                    <th scope="col">First Name</th>
                    <th scope="col">Last Name</th>
                    <th scope="col">Gender</th>
                    <th scope="col">Email</th>
                    <th scope="col">Contact</th>
                    <th scope="col">County</th>
                  </tr>
                </thead>
                <tbody>
	                  <?php
                        $user_clause = "";
                        if ($user_search !== '') {
                          $user_search_sql = mysqli_real_escape_string($con, $user_search);
                          $user_clause = " WHERE contact LIKE '%".$user_search_sql."%' OR email LIKE '%".$user_search_sql."%' OR fname LIKE '%".$user_search_sql."%' OR lname LIKE '%".$user_search_sql."%' OR county LIKE '%".$user_search_sql."%'";
                        }
                        $query = "SELECT pid, fname, lname, gender, email, contact, county FROM userreg" . $user_clause . " ORDER BY pid DESC";
                        $result = mysqli_query($con,$query);
                        if ($result && mysqli_num_rows($result) > 0) {
                          while ($row = mysqli_fetch_array($result)){
                            echo "<tr>
                              <td>".htmlspecialchars($row['pid'])."</td>
                              <td>".htmlspecialchars($row['fname'])."</td>
                              <td>".htmlspecialchars($row['lname'])."</td>
                              <td>".htmlspecialchars($row['gender'])."</td>
                              <td>".htmlspecialchars($row['email'])."</td>
                              <td>".htmlspecialchars($row['contact'])."</td>
                              <td>".htmlspecialchars($row['county'])."</td>
                            </tr>";
                          }
                        }
	                  ?>
	                </tbody>
	            </table>
	            <br>
	          </div>

          <div class="tab-pane fade" id="list-requests" role="tabpanel" aria-labelledby="list-requests-list">
            <form class="form-group" action="admin-panel1.php#list-requests" method="get" style="margin-bottom: 15px;">
              <div class="row">
                <div class="col-md-6">
                  <input type="text" name="req_term" placeholder="Search by user, email, contact, or animal ID" class="form-control" value="<?php echo htmlspecialchars($req_term); ?>">
                </div>
                <div class="col-md-4">
	                  <select name="req_status" class="form-control">
	                    <option value="">All Statuses</option>
	                    <option value="Pending" <?php echo $req_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
	                    <option value="Approved" <?php echo $req_status === 'Approved' ? 'selected' : ''; ?>>Approved / Responded</option>
	                    <option value="Rejected" <?php echo $req_status === 'Rejected' ? 'selected' : ''; ?>>Rejected / Closed</option>
	                    <option value="Fulfilled" <?php echo $req_status === 'Fulfilled' ? 'selected' : ''; ?>>Fulfilled (Purchase)</option>
	                  </select>
	                </div>
                <div class="col-md-2">
                  <input type="submit" class="btn btn-primary btn-block" value="Filter">
                </div>
              </div>
            </form>

            <div class="alert alert-info" role="alert" style="margin-top: 10px;">
              <strong>Flow:</strong> Inquiry requests are admin-response only. Purchase requests go to employee fulfillment after approval.
              <strong>Rule:</strong> Admin decisions are final after a request leaves <strong>Pending</strong>.
            </div>

            <table class="table table-hover table-striped admin-data-table">
              <thead>
                <tr>
                  <th scope="col">ID</th>
                  <th scope="col">User</th>
                  <th scope="col">Contact</th>
                  <th scope="col">Animal</th>
                  <th scope="col">Type</th>
                  <th scope="col">Message</th>
                  <th scope="col">Preferred Contact</th>
                  <th scope="col">Status</th>
                  <th scope="col">Admin Note</th>
                  <th scope="col">Submitted At</th>
                  <th scope="col">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php
                  $req_where = " WHERE 1=1";
                  if ($req_term !== '') {
                    $req_term_sql = mysqli_real_escape_string($con, $req_term);
                    $req_where .= " AND (r.animal_id LIKE '%".$req_term_sql."%' OR u.fname LIKE '%".$req_term_sql."%' OR u.lname LIKE '%".$req_term_sql."%' OR u.email LIKE '%".$req_term_sql."%' OR u.contact LIKE '%".$req_term_sql."%')";
                  }
	                  if (in_array($req_status, ['Pending', 'Approved', 'Rejected', 'Fulfilled'], true)) {
	                    $req_status_sql = mysqli_real_escape_string($con, $req_status);
	                    $req_where .= " AND r.status = '".$req_status_sql."'";
	                  }

                  $query = "SELECT r.request_id, r.animal_id, r.request_type, r.message, r.preferred_contact, r.status, r.admin_note, r.created_at,
                                   u.fname, u.lname, u.email, u.contact
                            FROM animal_requests r
                            LEFT JOIN userreg u ON u.pid = r.pid
                            ".$req_where."
                            ORDER BY r.created_at DESC";
                  $result = mysqli_query($con, $query);
                  if ($result && mysqli_num_rows($result) > 0) {
                    while ($row = mysqli_fetch_assoc($result)) {
                ?>
                  <tr>
                    <td><?php echo (int)$row['request_id']; ?></td>
                    <td><?php echo htmlspecialchars(trim(($row['fname'] ?? '').' '.($row['lname'] ?? ''))); ?><br><small><?php echo htmlspecialchars($row['email'] ?? ''); ?></small></td>
                    <td><?php echo htmlspecialchars($row['contact'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($row['animal_id']); ?></td>
                    <td><?php echo htmlspecialchars(($row['request_type'] ?? '') === 'Inquiry' ? 'Inquiry (Admin Reply)' : 'Purchase (Employee Fulfillment)'); ?></td>
                    <td><?php echo htmlspecialchars($row['message']); ?></td>
                    <td><?php echo htmlspecialchars($row['preferred_contact'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars(request_status_label($row['request_type'] ?? '', $row['status'] ?? '', $row['admin_note'] ?? '')); ?></td>
                    <td><?php echo htmlspecialchars($row['admin_note'] ?? ''); ?></td>
                    <td><?php echo htmlspecialchars($row['created_at']); ?></td>
	                    <td>
                        <?php
                          $row_status = trim($row['status'] ?? '');
                          $row_type = trim($row['request_type'] ?? '');
                          $cancelled_by_user = request_cancelled_by_user($row_status, $row['admin_note'] ?? '');
                        ?>
	                      <?php if ($row_status === 'Fulfilled') { ?>
	                        <span class="badge badge-success">Completed by Employee</span>
	                      <?php } elseif ($row_status === 'Pending') { ?>
	                      <form method="post" action="admin-panel1.php#list-requests">
	                        <input type="hidden" name="request_id" value="<?php echo (int)$row['request_id']; ?>">
	                        <select name="status" class="form-control form-control-sm" style="margin-bottom:6px;" required>
	                          <option value="Pending" <?php echo $row_status === 'Pending' ? 'selected' : ''; ?>>Pending Review</option>
	                          <option value="Approved" <?php echo $row_status === 'Approved' ? 'selected' : ''; ?>>
                              <?php echo $row_type === 'Inquiry' ? 'Responded' : 'Approved'; ?>
                            </option>
	                          <option value="Rejected" <?php echo $row_status === 'Rejected' ? 'selected' : ''; ?>>
                              <?php echo $row_type === 'Inquiry' ? 'Closed' : 'Rejected'; ?>
                            </option>
	                        </select>
	                        <input
                            type="text"
                            name="admin_note"
                            class="form-control form-control-sm"
                            maxlength="255"
                            placeholder="<?php echo $row_type === 'Inquiry' ? 'Reply / resolution note (required)' : 'Admin note (optional)'; ?>"
                            value="<?php echo htmlspecialchars($row['admin_note'] ?? ''); ?>"
                            style="margin-bottom:6px;"
                          >
	                        <button type="submit" name="req_update" class="btn btn-primary btn-sm">Update</button>
	                      </form>
                        <?php } elseif ($row_status === 'Approved') { ?>
                          <?php if ($row_type === 'Inquiry') { ?>
                            <span class="badge badge-success">Inquiry Responded (Final)</span>
                          <?php } else { ?>
                            <span class="badge badge-primary">Approved by Admin (Final)</span>
                          <?php } ?>
                        <?php } elseif ($row_status === 'Rejected') { ?>
                          <?php if ($cancelled_by_user) { ?>
                            <span class="badge badge-secondary">Cancelled by User</span>
                          <?php } elseif ($row_type === 'Inquiry') { ?>
                            <span class="badge badge-secondary">Inquiry Closed (Final)</span>
                          <?php } else { ?>
                            <span class="badge badge-danger">Rejected by Admin (Final)</span>
                          <?php } ?>
	                      <?php } ?>
	                    </td>
                  </tr>
                <?php
                    }
                  }
                ?>
              </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-med" role="tabpanel" aria-labelledby="list-med-list">
            <a href="report-medicines.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                    <th scope="col">Medicine ID</th>
                    <th scope="col">Medicine Name</th>
                    <th scope="col">Medicine Type</th>
                    <th scope="col">Medicine Cost</th>
                    <th scope="col">Medicine Description</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $query = "select * from medicines";
                    $result = mysqli_query($con,$query);
                    while ($row = mysqli_fetch_array($result)){
                      ?>
                      <tr>
                        <td><?php echo lms_h($row['med_id']);?></td>
                        <td><?php echo lms_h($row['med_name']);?></td>
                        <td><?php echo lms_h($row['med_type']);?></td>
                        <td><?php echo lms_h(lms_format_currency($row['med_cost']));?></td>
                        <td><?php echo lms_h($row['med_desc']);?></td>
                      </tr>
                    <?php } ?>
                </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-health" role="tabpanel" aria-labelledby="list-health-list">
            <a href="report-health.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                    <th scope="col">Record ID</th>
                    <th scope="col">Animal ID</th>
                    <th scope="col">Event Date</th>
                    <th scope="col">Event Type</th>
                    <th scope="col">Medicine ID</th>
                    <th scope="col">Notes</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $query = "select * from health_records ORDER BY event_date DESC";
                    $result = mysqli_query($con,$query);
                    while ($row = mysqli_fetch_array($result)){
                      ?>
                      <tr>
                        <td><?php echo lms_h($row['record_id']);?></td>
                        <td><?php echo lms_h($row['animal_id']);?></td>
                        <td><?php echo lms_h($row['event_date']);?></td>
                        <td><?php echo lms_h($row['event_type']);?></td>
                        <td><?php echo lms_h($row['med_id']);?></td>
                        <td><?php echo lms_h($row['notes']);?></td>
                      </tr>
                    <?php } ?>
                </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-breeding" role="tabpanel" aria-labelledby="list-breeding-list">
            <a href="report-breeding.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                    <th scope="col">Record ID</th>
                    <th scope="col">Animal ID (Dam)</th>
                    <th scope="col">Sire ID</th>
                    <th scope="col">Event Date</th>
                    <th scope="col">Event Type</th>
                    <th scope="col">Notes</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $query = "select * from breeding_records ORDER BY event_date DESC";
                    $result = mysqli_query($con,$query);
                    while ($row = mysqli_fetch_array($result)){
                      ?>
                      <tr>
                        <td><?php echo lms_h($row['record_id']);?></td>
                        <td><?php echo lms_h($row['animal_id']);?></td>
                        <td><?php echo lms_h($row['sire_id']);?></td>
                        <td><?php echo lms_h($row['event_date']);?></td>
                        <td><?php echo lms_h($row['event_type']);?></td>
                        <td><?php echo lms_h($row['notes']);?></td>
                      </tr>
                    <?php } ?>
                </tbody>
            </table>
            <br>
          </div>
            
          <div class="tab-pane fade" id="list-feed" role="tabpanel" aria-labelledby="list-feed-list">
            <a href="report-feeding.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                    <th scope="col">Record ID</th>
                    <th scope="col">Animal ID</th>
                    <th scope="col">Feed Date</th>
                    <th scope="col">Feed Type</th>
                    <th scope="col">Quantity (KG)</th>
                    <th scope="col">Unit Cost</th>
                    <th scope="col">Total Cost</th>
                    <th scope="col">Notes</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $query = "select * from feeding_records ORDER BY feed_date DESC";
                    $result = mysqli_query($con,$query);
                    while ($row = mysqli_fetch_array($result)){
                      // Ensure we handle optional columns gracefully if DB update hasn't run yet
                      $unit_cost = isset($row['unit_cost']) ? $row['unit_cost'] : '0.00';
                      $total_cost = isset($row['total_cost']) ? $row['total_cost'] : '0.00';
                      ?>
                      <tr>
                        <td><?php echo lms_h($row['record_id']);?></td>
                        <td><?php echo lms_h($row['animal_id']);?></td>
                        <td><?php echo lms_h($row['feed_date']);?></td>
                        <td><?php echo lms_h($row['feed_type']);?></td>
                        <td><?php echo lms_h($row['quantity_kg']);?></td>
                        <td><?php echo lms_h(lms_format_currency($unit_cost));?></td>
                        <td><?php echo lms_h(lms_format_currency($total_cost));?></td>
                        <td><?php echo lms_h($row['notes']);?></td>
                      </tr>
                    <?php } ?>
                </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-sales" role="tabpanel" aria-labelledby="list-sales-list">
            <a href="report-sales.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
              <thead>
                <tr>
                  <th scope="col">Sale ID</th>
                  <th scope="col">Animal ID</th>
                  <th scope="col">Sale Date</th>
                  <th scope="col">Sale Price</th>
                  <th scope="col">Buyer Name</th>
                  <th scope="col">Buyer Phone</th>
                  <th scope="col">Notes</th>
                </tr>
              </thead>
              <tbody>
                <?php 
                  $query = "select * from sales_records ORDER BY sale_date DESC";
                  $result = mysqli_query($con,$query);
                  while ($row = mysqli_fetch_array($result)){
                    ?>
                    <tr>
                      <td><?php echo lms_h($row['sale_id']);?></td>
                      <td><?php echo lms_h($row['animal_id']);?></td>
                      <td><?php echo lms_h($row['sale_date']);?></td>
                      <td><?php echo lms_h(lms_format_currency($row['sale_price']));?></td>
                      <td><?php echo lms_h($row['buyer_name']);?></td>
                      <td><?php echo lms_h($row['buyer_phone']);?></td>
                      <td><?php echo lms_h($row['notes']);?></td>
                    </tr>
                  <?php } ?>
              </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-animal" role="tabpanel" aria-labelledby="list-animal-list">
            <form class="form-group" action="admin-panel1.php#list-animal" method="get" style="margin-bottom: 15px;">
              <div class="row">
                <div class="col-md-4"><input type="text" name="animal_term" placeholder="Search by animal ID or breed" class="form-control" value="<?php echo htmlspecialchars($animal_term); ?>"></div>
                <div class="col-md-2">
                  <select name="animal_purpose" class="form-control">
                    <option value="">All Purposes</option>
                    <option value="Dairy" <?php echo $animal_purpose === 'Dairy' ? 'selected' : ''; ?>>Dairy</option>
                    <option value="Breeding" <?php echo $animal_purpose === 'Breeding' ? 'selected' : ''; ?>>Breeding</option>
                    <option value="Beef" <?php echo $animal_purpose === 'Beef' ? 'selected' : ''; ?>>Beef</option>
                  </select>
                </div>
                <div class="col-md-2">
                  <select name="animal_status" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="Active" <?php echo $animal_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Sold" <?php echo $animal_status === 'Sold' ? 'selected' : ''; ?>>Sold</option>
                    <option value="Deceased" <?php echo $animal_status === 'Deceased' ? 'selected' : ''; ?>>Deceased</option>
                  </select>
                </div>
                <div class="col-md-2"><input type="text" name="animal_county" placeholder="County" class="form-control" value="<?php echo htmlspecialchars($animal_county); ?>"></div>
                <div class="col-md-2"><input type="submit" class="btn btn-primary btn-block" value="Filter"></div>
              </div>
            </form>
            <a href="report-animals.php" target="_blank" class="btn btn-report" style="margin-bottom: 15px;"><i class="fa fa-download"></i> Download Full List PDF</a>
	            <table class="table table-hover table-striped admin-data-table">
                <thead>
                  <tr>
                    <th scope="col">Animal ID</th>
                    <th scope="col">Notes</th>
                    <th scope="col">Breed</th>
                    <th scope="col">Purpose</th>
                    <th scope="col">Origin County</th>
                    <th scope="col">Gender</th>
                    <th scope="col">Date of Birth</th>
                    <th scope="col">Acquisition Date</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $animal_where = " WHERE 1=1";
                    if ($animal_term !== '') {
                      $animal_term_sql = mysqli_real_escape_string($con, $animal_term);
                      $animal_where .= " AND (animal_id LIKE '%".$animal_term_sql."%' OR breed LIKE '%".$animal_term_sql."%')";
                    }
                    if (in_array($animal_purpose, $allowed_animal_purposes, true)) {
                      $animal_purpose_sql = mysqli_real_escape_string($con, $animal_purpose);
                      $animal_where .= " AND purpose = '".$animal_purpose_sql."'";
                    }
                    if (in_array($animal_status, $allowed_animal_statuses, true)) {
                      $animal_status_sql = mysqli_real_escape_string($con, $animal_status);
                      $animal_where .= " AND status = '".$animal_status_sql."'";
                    }
                    if ($animal_county !== '') {
                      $animal_county_sql = mysqli_real_escape_string($con, $animal_county);
                      $animal_where .= " AND origin_county LIKE '%".$animal_county_sql."%'";
                    }
                    $query = "SELECT * FROM animals" . $animal_where . " ORDER BY animal_id";
                    $result = mysqli_query($con,$query);
                    while ($row = mysqli_fetch_array($result)){
                      ?>
                      <tr>
                        <td><?php echo lms_h($row['animal_id']);?></td>
                        <td><?php echo lms_h($row['notes']);?></td>
                        <td><?php echo lms_h($row['breed']);?></td>
                        <td><?php echo lms_h($row['purpose']);?></td>
                        <td><?php echo lms_h($row['origin_county']);?></td>
                        <td><?php echo lms_h($row['gender']);?></td>
                        <td><?php echo lms_h($row['date_of_birth']);?></td>
                        <td><?php echo lms_h($row['acquisition_date']);?></td>
                        <td><?php echo lms_h($row['status']);?></td>
                        <td>
                            <a href="animal-profile.php?animal_id=<?php echo rawurlencode((string)$row['animal_id']); ?>" class="btn btn-primary" style="background-color:#122f20; border-color:#122f20;">
                                View
                            </a>
                            <a href="report-single-animal.php?animal_id=<?php echo rawurlencode((string)$row['animal_id']); ?>" target="_blank" class="btn btn-warning">
                                <i class="fa fa-download"></i> Report
                            </a>
                        </td>
                      </tr>
                    <?php } ?>
                </tbody>
            </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-settings" role="tabpanel" aria-labelledby="list-settings-list">
            <form class="form-group" method="post" action="admin-panel1.php">
              <div class="row">
                      <div class="col-md-4"><label>Employee Name:</label></div>
                      <div class="col-md-8"><input type="text" class="form-control" name="emp" onkeydown="return alphaOnly(event);" placeholder="e.g., John Doe" required></div><br><br>
	                      <div class="col-md-4"><label>Email ID:</label></div>
	                      <div class="col-md-8"><input type="email"  class="form-control" name="empemail" placeholder="e.g., john.doe@example.com" required></div><br><br>
	                      <div class="col-md-4"><label>Phone:</label></div>
	                      <div class="col-md-8"><input type="tel"  class="form-control" name="phone" placeholder="e.g., 0712345678" minlength="10" maxlength="15" pattern="[0-9]{10,15}" inputmode="numeric" required></div><br><br>
	                      <div class="col-md-4"><label>Role:</label></div>
	                      <div class="col-md-8"><input type="text" class="form-control" name="role" placeholder="e.g., Animal Health Assistant" onkeydown="return alphaOnly(event);" required></div><br><br>
	                      <div class="col-md-4"><label>Password:</label></div>
	                      <div class="col-md-8"><input type="password" class="form-control"  onkeyup='check();' name="emppassword" id="emppassword" placeholder="Min. 6 characters"  required></div><br><br>
	                      <div class="col-md-4"><label>Confirm Password:</label></div>
	                      <div class="col-md-8"  id='cpass'><input type="password" class="form-control" onkeyup='check();' name="cdpassword" id="cdpassword" placeholder="Re-type password" required>&nbsp &nbsp<span id='message'></span> </div><br><br>
	                        
	                      
	                      <div class="col-md-4"><label>Salary:</label></div>
	                      <div class="col-md-8"><input type="number" class="form-control"  name="salary" placeholder="e.g., 50000" min="0" step="1" inputmode="numeric" required></div><br><br>
	                    </div>
	              <input type="submit" name="empsub" value="Add Employee" class="btn btn-primary">
	            </form>
          </div>

          <div class="tab-pane fade" id="list-settings1" role="tabpanel" aria-labelledby="list-settings1-list">
            <form class="form-group" method="post" action="admin-panel1.php">
              <div class="row">
              
                      <div class="col-md-4"><label>Email ID:</label></div>
                      <div class="col-md-8"><input type="email"  class="form-control" name="empemail" placeholder="Enter Email ID of employee to delete" required></div><br><br>
                      
                    </div>
	              <input type="submit" name="empsub1" value="Delete Employee" class="btn btn-primary" onclick="return confirm('Do you really want to delete?')">
	            </form>
	          </div>

	          
      </div>
    </div>
    
	    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
	    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.11.0/umd/popper.min.js" integrity="sha384-b/U6ypiBEHpOf/4+1nzFpr53nxSS+GLCkfwBdFNTxtclqqenISfwAzpKaMNFNmj4" crossorigin="anonymous"></script>
	    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/js/bootstrap.min.js" integrity="sha384-h0AbiXch4ZDo7tp9hKZ4TsHbi047NrKGLO3SEJAg45jXxnGIfYzk4Si90RDIqNm1" crossorigin="anonymous"></script>
       <script src="vendor/DataTables/jquery.dataTables.min.js"></script>
	   <script src="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/6.10.1/sweetalert2.all.min.js"></script>
   
	   <script>
          function alphaOnly(event) {
            var key = event.which || event.keyCode;
            if (key === 8 || key === 9 || key === 32 || key === 46) {
              return true;
            }
            return (key >= 65 && key <= 90) || (key >= 97 && key <= 122);
          }

          function check() {
            const pass = document.getElementById('emppassword');
            const cpass = document.getElementById('cdpassword');
            const message = document.getElementById('message');
            if (!pass || !cpass || !message) {
              return true;
            }

            if (pass.value === cpass.value) {
              message.style.color = '#5dd05d';
              message.innerHTML = 'Matched';
            } else {
              message.style.color = '#f55252';
              message.innerHTML = 'Not Matching';
            }
            return true;
          }

          // Use one global tab activation flow so nested list-groups do not break Dashboard switching.
          function activateSidebarTab($link) {
            if (!$link || !$link.length) {
              return;
            }

            const target = $link.attr('href');
            if (!target || target.charAt(0) !== '#') {
              return;
            }

            // Switch content pane explicitly.
            $('.tab-pane').removeClass('show active');
            $(target).addClass('show active');

            // Keep one active sidebar item across nested menu groups.
            $('#list-tab a[data-toggle="list"]').removeClass('active');
            $link.addClass('active');

            // Auto-open the parent collapsed section if needed.
            const $collapse = $link.closest('.collapse');
            if ($collapse.length) {
              $collapse.collapse('show');
            }

            if (window.location.hash !== target) {
              window.location.hash = target;
            }
          }

          // Handles dashboard/sidebar tab clicks consistently.
          $(document).on('click', '#list-tab a[data-toggle="list"]', function(e) {
            const href = $(this).attr('href') || '';
            if (href.charAt(0) === '#') {
              e.preventDefault();
              activateSidebarTab($(this));
            }
          });

          // Used by dashboard cards.
	      function clickDiv(id) {
            activateSidebarTab($(id));
            return false;
	      }

		          // Support deep-link hashes such as admin-panel1.php#list-user.
		          $(function() {
                const $flashAlert = $('#flash-alert');
                if ($flashAlert.length) {
                  setTimeout(function() {
                    $flashAlert.alert('close');
                  }, 3500);
                }

		                if ($.fn.DataTable) {
		                  $('.admin-data-table').DataTable({
		                    pageLength: 10,
		                    lengthMenu: [10, 25, 50, 100],
		                    order: []
		                  });

                  $('a[data-toggle="list"]').on('shown.bs.tab', function() {
                    $.fn.dataTable.tables({visible: true, api: true}).columns.adjust();
                  });
                }

	            const hash = window.location.hash;
	            if (hash) {
	              const $hashLink = $('#list-tab a[data-toggle="list"][href="' + hash + '"]');
              if ($hashLink.length) {
                activateSidebarTab($hashLink);
                return;
              }
            }
            activateSidebarTab($('#list-dash-list'));
          });
	    </script>
	  </body>
</html>
