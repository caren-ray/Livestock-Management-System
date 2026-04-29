<?php
session_start();

if (!isset($_SESSION['pid']) || !isset($_SESSION['username']) || $_SESSION['pid'] === '') {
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

function redirect_with_user_flash($message, $type, $tab_hash) {
  $_SESSION['user_flash_msg'] = $message;
  $_SESSION['user_flash_type'] = $type;
  header("Location: user-panel.php#" . $tab_hash);
  exit;
}

function user_request_is_cancelled($status, $admin_note) {
  return trim((string)$status) === 'Rejected'
    && strpos(trim((string)$admin_note), 'Cancelled by user before review.') === 0;
}

function user_request_status_label($request_type, $status) {
  $request_type = trim((string)$request_type);
  $status = trim((string)$status);
  $admin_note = '';

  if (func_num_args() > 2) {
    $admin_note = (string)func_get_arg(2);
  }

  if (user_request_is_cancelled($status, $admin_note)) {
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
    return 'Approved (Awaiting Sale)';
  }

  return $status;
}

function user_request_next_step($request_type, $status, $admin_note) {
  $request_type = trim((string)$request_type);
  $status = trim((string)$status);
  $admin_note = trim((string)$admin_note);

  if (user_request_is_cancelled($status, $admin_note)) {
    return 'You cancelled this request before admin review.';
  }

  if ($status === 'Pending') {
    return 'Waiting for admin review. You can still cancel it if your plans change.';
  }

  if ($request_type === 'Inquiry' && $status === 'Approved') {
    return $admin_note !== ''
      ? 'Admin has replied. Review the admin note for the response.'
      : 'Admin has replied to your inquiry.';
  }

  if ($request_type === 'Inquiry' && $status === 'Rejected') {
    return 'Inquiry closed. Send a new inquiry if you need clarification.';
  }

  if ($request_type === 'Purchase' && $status === 'Approved') {
    return 'Approved by admin. Staff will now contact you and handle sale processing.';
  }

  if ($request_type === 'Purchase' && $status === 'Fulfilled') {
    return 'Sale completed. Follow up with staff if you need pickup or delivery details.';
  }

  if ($request_type === 'Purchase' && $status === 'Rejected') {
    return 'Purchase request was not approved. Review the admin note or submit a new request.';
  }

  return 'No further action is required right now.';
}

$pid = (int)$_SESSION['pid'];
$username = $_SESSION['username'];
$user_contact = trim($_SESSION['contact'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (isset($_POST['cancel_request'])) {
    $request_id = (int)($_POST['request_id'] ?? 0);
    if ($request_id <= 0) {
      redirect_with_user_flash("Invalid request selected for cancellation.", 'danger', 'list-requests');
    }

    $stmt = mysqli_prepare(
      $con,
      "SELECT request_id, status
       FROM animal_requests
       WHERE request_id = ? AND pid = ?
       LIMIT 1"
    );
    if (!$stmt) {
      redirect_with_user_flash("Unable to validate your request right now.", 'danger', 'list-requests');
    }
    mysqli_stmt_bind_param($stmt, "ii", $request_id, $pid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $request_row = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$request_row) {
      redirect_with_user_flash("Request not found.", 'warning', 'list-requests');
    }
    if (trim((string)($request_row['status'] ?? '')) !== 'Pending') {
      redirect_with_user_flash("Only pending requests can be cancelled.", 'warning', 'list-requests');
    }

    $cancel_note = 'Cancelled by user before review.';
    $cancel_stmt = mysqli_prepare(
      $con,
      "UPDATE animal_requests
       SET status = 'Rejected', admin_note = ?
       WHERE request_id = ? AND pid = ? AND status = 'Pending'"
    );
    if (!$cancel_stmt) {
      redirect_with_user_flash("Unable to cancel the request right now.", 'danger', 'list-requests');
    }
    mysqli_stmt_bind_param($cancel_stmt, "sii", $cancel_note, $request_id, $pid);
    mysqli_stmt_execute($cancel_stmt);
    $affected = mysqli_stmt_affected_rows($cancel_stmt);
    mysqli_stmt_close($cancel_stmt);

    if ($affected > 0) {
      redirect_with_user_flash("Pending request cancelled successfully.", 'success', 'list-requests');
    }
    redirect_with_user_flash("Request could not be cancelled. It may already have been reviewed.", 'warning', 'list-requests');
  }

  if (isset($_POST['request_submit'])) {
    $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
    $request_type = trim($_POST['request_type'] ?? 'Inquiry');
    $preferred_contact = trim($_POST['preferred_contact'] ?? '');
    $message = trim($_POST['message'] ?? '');

    $allowed_types = ['Purchase', 'Inquiry'];
    $errors = [];

    if ($animal_id === '' || !preg_match('/^[A-Za-z0-9_-]{2,20}$/', $animal_id)) {
      $errors[] = "Please select a valid animal.";
    }
    if (!in_array($request_type, $allowed_types, true)) {
      $errors[] = "Please select a valid request type.";
    }
    if (strlen($message) < 5 || strlen($message) > 255) {
      $errors[] = "Message should be 5-255 characters.";
    }
    if (strlen($preferred_contact) > 100) {
      $errors[] = "Preferred contact is too long.";
    }

    $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
    $request_type_sql = mysqli_real_escape_string($con, $request_type);
    $message_sql = mysqli_real_escape_string($con, $message);
    $preferred_contact_sql = mysqli_real_escape_string($con, $preferred_contact);

    if (empty($errors)) {
      $active_check = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' AND status='Active' LIMIT 1");
      if (!$active_check || mysqli_num_rows($active_check) === 0) {
        $errors[] = "Selected animal is not available (Active).";
      }
    }

    if (empty($errors)) {
      $dup = mysqli_query(
        $con,
        "SELECT request_id FROM animal_requests WHERE pid=$pid AND animal_id='$animal_id_sql' AND status='Pending' LIMIT 1"
      );
      if ($dup && mysqli_num_rows($dup) > 0) {
        $errors[] = "You already have a pending request for this animal.";
      }
    }

    if (!empty($errors)) {
      redirect_with_user_flash(implode(' ', $errors), 'danger', 'list-request');
    }

    $insert_sql = "INSERT INTO animal_requests(pid, animal_id, request_type, message, preferred_contact, status)
                   VALUES ($pid, '$animal_id_sql', '$request_type_sql', '$message_sql', '$preferred_contact_sql', 'Pending')";

    if (mysqli_query($con, $insert_sql)) {
      $success_message = $request_type === 'Purchase'
        ? "Purchase request submitted. Admin will review it before staff handles fulfillment."
        : "Inquiry submitted. Admin will review it and reply through your request updates.";
      redirect_with_user_flash($success_message, 'success', 'list-requests');
    }
    redirect_with_user_flash("Unable to submit request right now.", 'danger', 'list-request');
  }
}

$user_flash_msg = $_SESSION['user_flash_msg'] ?? '';
$user_flash_type = $_SESSION['user_flash_type'] ?? 'info';
unset($_SESSION['user_flash_msg'], $_SESSION['user_flash_type']);

$pref_animal = strtoupper(trim($_GET['animal_id'] ?? ''));
$pref_type = trim($_GET['type'] ?? 'Inquiry');
if (!in_array($pref_type, ['Purchase', 'Inquiry'], true)) {
  $pref_type = 'Inquiry';
}

$animal_search = trim($_GET['animal_search'] ?? '');
$animal_purpose = trim($_GET['animal_purpose'] ?? '');
$animal_county = trim($_GET['animal_county'] ?? '');
$animal_search = substr($animal_search, 0, 80);
$animal_purpose = substr($animal_purpose, 0, 20);
$animal_county = substr($animal_county, 0, 50);
$allowed_animal_purposes = ['Dairy', 'Breeding', 'Beef'];
$animal_clause = "WHERE status='Active'";
if ($animal_search !== '') {
  $animal_search_sql = mysqli_real_escape_string($con, $animal_search);
  $animal_clause .= " AND (animal_id LIKE '%$animal_search_sql%' OR breed LIKE '%$animal_search_sql%' OR purpose LIKE '%$animal_search_sql%' OR origin_county LIKE '%$animal_search_sql%')";
}
if (in_array($animal_purpose, $allowed_animal_purposes, true)) {
  $animal_purpose_sql = mysqli_real_escape_string($con, $animal_purpose);
  $animal_clause .= " AND purpose = '$animal_purpose_sql'";
}
if ($animal_county !== '') {
  $animal_county_sql = mysqli_real_escape_string($con, $animal_county);
  $animal_clause .= " AND origin_county LIKE '%$animal_county_sql%'";
}

$active_animals_query = "SELECT animal_id, breed, purpose, origin_county, gender, date_of_birth, status, notes FROM animals $animal_clause ORDER BY animal_id";
$active_animals_result = mysqli_query($con, $active_animals_query);

$active_animals_for_form = mysqli_query($con, "SELECT animal_id, breed, purpose FROM animals WHERE status='Active' ORDER BY animal_id");
$active_animal_options = "";
if ($active_animals_for_form && mysqli_num_rows($active_animals_for_form) > 0) {
  while ($row = mysqli_fetch_assoc($active_animals_for_form)) {
    $selected = ($pref_animal !== '' && $pref_animal === $row['animal_id']) ? ' selected' : '';
    $label = htmlspecialchars($row['animal_id'] . ' - ' . $row['breed'] . ' (' . ($row['purpose'] ?: 'General') . ')');
    $value = htmlspecialchars($row['animal_id']);
    $active_animal_options .= "<option value=\"$value\"$selected>$label</option>";
  }
} else {
  $active_animal_options = '<option value="" disabled>No active animals available.</option>';
}

$status_filter = trim($_GET['status'] ?? 'All');
$allowed_statuses = ['All', 'Pending', 'Approved', 'Rejected', 'Fulfilled'];
if (!in_array($status_filter, $allowed_statuses, true)) {
  $status_filter = 'All';
}

$request_where = "WHERE r.pid = $pid";
if ($status_filter !== 'All') {
  $status_sql = mysqli_real_escape_string($con, $status_filter);
  $request_where .= " AND r.status = '$status_sql'";
}

$my_requests_query = "SELECT r.request_id, r.animal_id, r.request_type, r.message, r.preferred_contact, r.status, r.admin_note, r.created_at, a.breed
                      FROM animal_requests r
                      LEFT JOIN animals a ON a.animal_id = r.animal_id
                      $request_where
                      ORDER BY r.created_at DESC";
$my_requests_result = mysqli_query($con, $my_requests_query);

$active_count_res = mysqli_query($con, "SELECT COUNT(*) AS total FROM animals WHERE status='Active'");
$active_count = $active_count_res ? (int)(mysqli_fetch_assoc($active_count_res)['total'] ?? 0) : 0;

$my_req_count_res = mysqli_query($con, "SELECT COUNT(*) AS total FROM animal_requests WHERE pid=$pid");
$my_req_count = $my_req_count_res ? (int)(mysqli_fetch_assoc($my_req_count_res)['total'] ?? 0) : 0;

$pending_req_count_res = mysqli_query($con, "SELECT COUNT(*) AS total FROM animal_requests WHERE pid=$pid AND status='Pending'");
$pending_req_count = $pending_req_count_res ? (int)(mysqli_fetch_assoc($pending_req_count_res)['total'] ?? 0) : 0;
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <title>Livestock Management System - User Portal</title>
    <link rel="icon" type="image/x-icon" href="favicon.ico"/>
    <link rel="stylesheet" href="brand.css">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/css/bootstrap.min.css" integrity="sha384-/Y6pD6FV/Vv2HJnA6t+vslU6fwYXjCFtcEpHbNJ0lyAFsXTsjBbfaDjzALeQsN6M" crossorigin="anonymous">

    <style>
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
        display: flex;
      }

      .sidebar {
        width: 250px;
        background-color: var(--primary-dark-green);
        height: 100vh;
        position: fixed;
        left: 0;
        top: 0;
        padding-top: 20px;
        color: var(--text-light);
        border-top-right-radius: 15px;
        border-bottom-right-radius: 15px;
        overflow-y: auto;
      }

      .sidebar-header {
        text-align: center;
        padding: 10px 16px;
        margin-bottom: 20px;
      }

      .list-group-item {
        background-color: var(--primary-dark-green);
        color: var(--text-light);
        border: none;
        padding: 14px 30px;
        font-size: 1rem;
        opacity: 0.85;
        transition: all 0.2s ease;
        border-left: 4px solid transparent;
      }

      .list-group-item:hover {
        background-color: var(--primary-dark-hover);
        opacity: 1;
      }

      .list-group-item.active {
        background-color: var(--primary-dark-green) !important;
        color: var(--primary-accent-green) !important;
        font-weight: 600;
        opacity: 1;
        border-left: 4px solid var(--primary-accent-green);
        padding-left: 26px;
      }

      .main-content {
        margin-left: 250px;
        padding: 30px;
        width: calc(100% - 250px);
      }

      .stat-card {
        background-color: var(--card-background);
        border-radius: 12px;
        padding: 20px;
        display: flex;
        align-items: center;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        margin-bottom: 20px;
      }

      .stat-card-icon {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        background-color: var(--card-icon-bg);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        color: var(--primary-dark-green);
        margin-right: 15px;
      }

      .stat-card-info h6 {
        margin: 0;
        color: #6b7b71;
        font-size: 0.9rem;
      }

      .stat-card-info h3 {
        margin: 3px 0 0;
        color: var(--text-dark);
        font-size: 1.6rem;
      }

      .table thead th {
        border-bottom: 2px solid var(--primary-dark-green);
        color: var(--text-dark);
      }

      .status-pill {
        display: inline-block;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 600;
      }

      .status-pending { background: #fff3cd; color: #856404; }
      .status-approved { background: #d4edda; color: #155724; }
      .status-rejected { background: #f8d7da; color: #721c24; }
      .status-fulfilled { background: #d1ecf1; color: #0c5460; }

      .btn-primary {
        background-color: var(--primary-dark-green);
        border-color: var(--primary-dark-green);
      }

      .btn-primary:hover {
        background-color: var(--primary-dark-hover);
        border-color: var(--primary-dark-hover);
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
        <a class="list-group-item list-group-item-action active" id="list-dash-list" href="#list-dash" role="tab" data-toggle="list">Dashboard</a>
        <a class="list-group-item list-group-item-action" id="list-animals-list" href="#list-animals" role="tab" data-toggle="list">Available Animals</a>
        <a class="list-group-item list-group-item-action" id="list-request-list" href="#list-request" role="tab" data-toggle="list">New Request</a>
        <a class="list-group-item list-group-item-action" id="list-requests-list" href="#list-requests" role="tab" data-toggle="list">My Requests</a>
        <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
      </div>
    </div>

    <div class="main-content">
      <h3 style="margin-bottom: 20px;">Welcome <?php echo htmlspecialchars($username); ?></h3>

      <?php if ($user_flash_msg !== '') { ?>
        <div id="user-flash-alert" class="alert alert-<?php echo htmlspecialchars($user_flash_type); ?> alert-dismissible fade show" role="alert">
          <?php echo htmlspecialchars($user_flash_msg); ?>
          <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
      <?php } ?>

      <div class="tab-content" id="nav-tabContent">
        <div class="tab-pane fade show active" id="list-dash" role="tabpanel" aria-labelledby="list-dash-list">
          <div class="row">
            <div class="col-md-4">
              <div class="stat-card">
                <div class="stat-card-icon"><i class="fa fa-paw"></i></div>
                <div class="stat-card-info">
                  <h6>Active Animals</h6>
                  <h3><?php echo $active_count; ?></h3>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="stat-card">
                <div class="stat-card-icon"><i class="fa fa-file-text-o"></i></div>
                <div class="stat-card-info">
                  <h6>My Total Requests</h6>
                  <h3><?php echo $my_req_count; ?></h3>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="stat-card">
                <div class="stat-card-icon"><i class="fa fa-hourglass-half"></i></div>
                <div class="stat-card-info">
                  <h6>Pending Requests</h6>
                  <h3><?php echo $pending_req_count; ?></h3>
                </div>
              </div>
            </div>
          </div>

          <div class="card" style="border:0; box-shadow:0 5px 15px rgba(0,0,0,.08); border-radius:12px;">
            <div class="card-body">
              <h5 style="margin-bottom:10px;">Quick Actions</h5>
              <a href="#list-animals" onclick="clickDiv('#list-animals-list')" class="btn btn-primary" style="margin-right:10px;">Browse Active Animals</a>
              <a href="#list-request" onclick="clickDiv('#list-request-list')" class="btn btn-outline-secondary">Submit New Request</a>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="list-animals" role="tabpanel" aria-labelledby="list-animals-list">
          <form class="form-group" method="get" action="user-panel.php#list-animals" style="margin-bottom: 12px;">
            <div class="row">
              <div class="col-md-5"><input type="text" name="animal_search" class="form-control" placeholder="Search active animals by ID or breed" value="<?php echo htmlspecialchars($animal_search); ?>"></div>
              <div class="col-md-3">
                <select name="animal_purpose" class="form-control">
                  <option value="">All Purposes</option>
                  <option value="Dairy" <?php echo $animal_purpose === 'Dairy' ? 'selected' : ''; ?>>Dairy</option>
                  <option value="Breeding" <?php echo $animal_purpose === 'Breeding' ? 'selected' : ''; ?>>Breeding</option>
                  <option value="Beef" <?php echo $animal_purpose === 'Beef' ? 'selected' : ''; ?>>Beef</option>
                </select>
              </div>
              <div class="col-md-2"><input type="text" name="animal_county" class="form-control" placeholder="County" value="<?php echo htmlspecialchars($animal_county); ?>"></div>
              <div class="col-md-2"><input type="submit" class="btn btn-primary btn-block" value="Filter"></div>
            </div>
          </form>

          <table class="table table-hover table-striped" style="background:#fff; border-radius:10px; overflow:hidden;">
            <thead>
              <tr>
                <th>Animal ID</th>
                <th>Breed</th>
                <th>Purpose</th>
                <th>Origin County</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php
                if (!$active_animals_result || mysqli_num_rows($active_animals_result) === 0) {
                  echo "<tr><td colspan='6'>No active animals found.</td></tr>";
                } else {
                  while ($row = mysqli_fetch_assoc($active_animals_result)) {
                    $aid = htmlspecialchars($row['animal_id']);
                    $availability = trim((string)($row['status'] ?? '')) === 'Active' ? 'Available' : trim((string)($row['status'] ?? ''));
                    echo "<tr>";
                    echo "<td>{$aid}</td>";
                    echo "<td>" . htmlspecialchars($row['breed']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['purpose'] ?? '') . "</td>";
                    echo "<td>" . htmlspecialchars($row['origin_county'] ?? '') . "</td>";
                    echo "<td>" . htmlspecialchars($availability) . "</td>";
                    echo "<td>\n";
                    echo "  <a class='btn btn-sm btn-primary' href='animal-profile.php?animal_id={$aid}'>View</a>\n";
                    echo "  <a class='btn btn-sm btn-outline-success' href='user-panel.php?animal_id={$aid}&type=Purchase#list-request'>Request</a>\n";
                    echo "</td>";
                    echo "</tr>";
                  }
                }
              ?>
            </tbody>
          </table>
        </div>

        <div class="tab-pane fade" id="list-request" role="tabpanel" aria-labelledby="list-request-list">
          <div class="card" style="border:0; box-shadow:0 5px 15px rgba(0,0,0,.08); border-radius:12px;">
            <div class="card-body">
              <h5 id="request-form-title" style="margin-bottom: 15px;">Send Inquiry</h5>
              <form method="post" action="user-panel.php">
                <div class="row">
                  <div class="col-md-4"><label>Animal</label></div>
                  <div class="col-md-8">
                    <select class="form-control" name="animal_id" required>
                      <option value="">-- Select Active Animal --</option>
                      <?php echo $active_animal_options; ?>
                    </select>
                  </div>

                  <div class="col-md-4" style="margin-top:12px;"><label>Request Type</label></div>
                  <div class="col-md-8" style="margin-top:12px;">
                    <select class="form-control" name="request_type" id="request_type" required>
                      <option value="Inquiry" <?php echo $pref_type === 'Inquiry' ? 'selected' : ''; ?>>Inquiry</option>
                      <option value="Purchase" <?php echo $pref_type === 'Purchase' ? 'selected' : ''; ?>>Purchase</option>
                    </select>
                    <small id="request-type-help" class="form-text text-muted" style="margin-top:6px;">
                      Inquiry: Admin reviews and replies. Purchase: Admin approves, then employee fulfills through sale processing.
                    </small>
                  </div>

                  <div class="col-md-4" style="margin-top:12px;"><label>Preferred Contact</label></div>
                  <div class="col-md-8" style="margin-top:12px;"><input type="text" class="form-control" name="preferred_contact" maxlength="100" value="<?php echo htmlspecialchars($user_contact); ?>" placeholder="Phone or email for callback"></div>

                  <div class="col-md-4" style="margin-top:12px;"><label>Message</label></div>
                  <div class="col-md-8" style="margin-top:12px;">
                    <textarea class="form-control" name="message" id="request-message" rows="4" maxlength="255" placeholder="Ask about breed, availability, pricing, farm visit, or any detail you need" required></textarea>
                    <small id="request-message-help" class="form-text text-muted" style="margin-top:6px;">Use this message to tell the team exactly what you want to know.</small>
                  </div>
                </div>
                <div style="margin-top:15px;">
                  <input type="submit" class="btn btn-primary" id="request-submit-button" name="request_submit" value="Send Inquiry">
                </div>
              </form>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="list-requests" role="tabpanel" aria-labelledby="list-requests-list">
          <form class="form-group" method="get" action="user-panel.php#list-requests" style="margin-bottom: 12px;">
            <div class="row">
              <div class="col-md-10">
                <select name="status" class="form-control">
                  <option value="All" <?php echo $status_filter === 'All' ? 'selected' : ''; ?>>All Statuses</option>
                  <option value="Pending" <?php echo $status_filter === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                  <option value="Approved" <?php echo $status_filter === 'Approved' ? 'selected' : ''; ?>>Approved / Responded</option>
                  <option value="Rejected" <?php echo $status_filter === 'Rejected' ? 'selected' : ''; ?>>Rejected / Closed</option>
                  <option value="Fulfilled" <?php echo $status_filter === 'Fulfilled' ? 'selected' : ''; ?>>Fulfilled (Purchase)</option>
                </select>
              </div>
              <div class="col-md-2"><input type="submit" class="btn btn-primary btn-block" value="Filter"></div>
            </div>
          </form>

          <table class="table table-hover table-striped" style="background:#fff; border-radius:10px; overflow:hidden;">
            <thead>
              <tr>
                <th>ID</th>
                <th>Animal</th>
                <th>Type</th>
                <th>Message</th>
                <th>Preferred Contact</th>
                <th>Status</th>
                <th>Admin Note</th>
                <th>Next Step</th>
                <th>Submitted</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php
                if (!$my_requests_result || mysqli_num_rows($my_requests_result) === 0) {
                  echo "<tr><td colspan='10'>No requests found.</td></tr>";
                } else {
                  while ($row = mysqli_fetch_assoc($my_requests_result)) {
                    $status = $row['status'];
                    $status_class = 'status-pending';
                    if ($status === 'Approved') {
                      $status_class = 'status-approved';
                    } elseif ($status === 'Rejected') {
                      $status_class = 'status-rejected';
                    } elseif ($status === 'Fulfilled') {
                      $status_class = 'status-fulfilled';
                    }
                    $request_type = trim($row['request_type'] ?? '');
                    $status_label = user_request_status_label($request_type, $status, $row['admin_note'] ?? '');
                    $request_type_label = $request_type === 'Inquiry' ? 'Inquiry (Admin Reply)' : 'Purchase (Sale Flow)';
                    $next_step = user_request_next_step($request_type, $status, $row['admin_note'] ?? '');
                    $is_pending_request = trim((string)$status) === 'Pending';

                    echo "<tr>";
                    echo "<td>" . (int)$row['request_id'] . "</td>";
                    echo "<td>" . htmlspecialchars($row['animal_id']) . "<br><small>" . htmlspecialchars($row['breed'] ?? 'N/A') . "</small></td>";
                    echo "<td>" . htmlspecialchars($request_type_label) . "</td>";
                    echo "<td>" . htmlspecialchars($row['message']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['preferred_contact'] ?? '') . "</td>";
                    echo "<td><span class='status-pill {$status_class}'>" . htmlspecialchars($status_label) . "</span></td>";
                    echo "<td>" . htmlspecialchars($row['admin_note'] ?? '') . "</td>";
                    echo "<td>" . htmlspecialchars($next_step) . "</td>";
                    echo "<td>" . htmlspecialchars($row['created_at']) . "</td>";
                    echo "<td>";
                    if ($is_pending_request) {
                      echo "<form method='post' action='user-panel.php#list-requests' onsubmit=\"return confirm('Cancel this pending request?');\">";
                      echo "<input type='hidden' name='request_id' value='" . (int)$row['request_id'] . "'>";
                      echo "<button type='submit' name='cancel_request' class='btn btn-outline-danger btn-sm'>Cancel</button>";
                      echo "</form>";
                    } else {
                      echo "<span class='text-muted'>No action</span>";
                    }
                    echo "</td>";
                    echo "</tr>";
                  }
                }
              ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.11.0/umd/popper.min.js" integrity="sha384-b/U6ypiBEHpOf/4+1nzFpr53nxSS+GLCkfwBdFNTxtclqqenISfwAzpKaMNFNmj4" crossorigin="anonymous"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/js/bootstrap.min.js" integrity="sha384-h0AbiXch4ZDo7tp9hKZ4TsHbi047NrKGLO3SEJAg45jXxnGIfYzk4Si90RDIqNm1" crossorigin="anonymous"></script>

    <script>
      function activateSidebarTab($link) {
        if (!$link || !$link.length) {
          return;
        }

        const target = $link.attr('href');
        if (!target || target.charAt(0) !== '#') {
          return;
        }

        $('.tab-pane').removeClass('show active');
        $(target).addClass('show active');

        $('#list-tab a[data-toggle="list"]').removeClass('active');
        $link.addClass('active');

        if (window.location.hash !== target) {
          window.location.hash = target;
        }
      }

      $(document).on('click', '#list-tab a[data-toggle="list"]', function(e) {
        const href = $(this).attr('href') || '';
        if (href.charAt(0) === '#') {
          e.preventDefault();
          activateSidebarTab($(this));
        }
      });

      function clickDiv(id) {
        activateSidebarTab($(id));
        return false;
      }

      $(function() {
        const $flashAlert = $('#user-flash-alert');
        if ($flashAlert.length) {
          setTimeout(function() {
            $flashAlert.alert('close');
          }, 3500);
        }

        const $requestType = $('select[name="request_type"]');
        const $requestTypeHelp = $('#request-type-help');
        const $requestTitle = $('#request-form-title');
        const $requestMessage = $('#request-message');
        const $requestMessageHelp = $('#request-message-help');
        const $requestSubmitButton = $('#request-submit-button');
        if ($requestType.length && $requestTypeHelp.length && $requestTitle.length && $requestMessage.length && $requestMessageHelp.length && $requestSubmitButton.length) {
          const updateRequestTypeHelp = function() {
            if ($requestType.val() === 'Purchase') {
              $requestTitle.text('Submit Purchase Request');
              $requestTypeHelp.text('Purchase: Admin reviews this first. Once approved, staff will contact you and handle sale fulfillment.');
              $requestMessage.attr('placeholder', 'Share your intended purchase timeline, quantity, location, budget, or any sale-related details');
              $requestMessageHelp.text('Use this message to explain your buying plan so staff can prepare the next steps.');
              $requestSubmitButton.val('Submit Purchase Request');
            } else {
              $requestTitle.text('Send Inquiry');
              $requestTypeHelp.text('Inquiry: Ask for more details and admin will reply through your request updates.');
              $requestMessage.attr('placeholder', 'Ask about breed, availability, pricing, farm visit, or any detail you need');
              $requestMessageHelp.text('Use this message to tell the team exactly what you want to know.');
              $requestSubmitButton.val('Send Inquiry');
            }
          };
          updateRequestTypeHelp();
          $requestType.on('change', updateRequestTypeHelp);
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
