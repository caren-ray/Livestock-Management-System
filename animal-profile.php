<?php
session_start();

require_once __DIR__ . '/db.php';

$session_role = $_SESSION['user_role'] ?? '';
$role = '';

if (($session_role === 'admin' && !empty($_SESSION['admin_username'])) || (!empty($_SESSION['username']) && empty($_SESSION['pid']) && empty($_SESSION['eid']))) {
  $role = 'admin';
  if (empty($_SESSION['admin_username']) && !empty($_SESSION['username'])) {
    $_SESSION['admin_username'] = $_SESSION['username'];
  }
  $_SESSION['user_role'] = 'admin';
} elseif (($session_role === 'user' && !empty($_SESSION['pid'])) || (!empty($_SESSION['pid']) && !empty($_SESSION['username']))) {
  $role = 'user';
  $_SESSION['user_role'] = 'user';
} elseif (($session_role === 'employee' && !empty($_SESSION['eid']) && !empty($_SESSION['empname'])) || (!empty($_SESSION['eid']) && !empty($_SESSION['empname']))) {
  $role = 'employee';
  $_SESSION['user_role'] = 'employee';
} else {
  header("Location:index.php");
  exit;
}

function redirect_user_profile_notice($message) {
  $_SESSION['user_flash_msg'] = $message;
  $_SESSION['user_flash_type'] = 'warning';
  header("Location:user-panel.php#list-animals");
  exit;
}

function lms_public_age_label($date_of_birth) {
  $dob = DateTime::createFromFormat('Y-m-d', (string)$date_of_birth);
  if (!$dob || $dob->format('Y-m-d') !== (string)$date_of_birth) {
    return 'Not available';
  }

  $today = new DateTime('today');
  if ($dob > $today) {
    return 'Not available';
  }

  $diff = $dob->diff($today);
  if ($diff->y > 0) {
    $label = $diff->y . ' year' . ($diff->y === 1 ? '' : 's');
    if ($diff->m > 0) {
      $label .= ' ' . $diff->m . ' month' . ($diff->m === 1 ? '' : 's');
    }
    return $label;
  }
  if ($diff->m > 0) {
    $label = $diff->m . ' month' . ($diff->m === 1 ? '' : 's');
    if ($diff->d > 0) {
      $label .= ' ' . $diff->d . ' day' . ($diff->d === 1 ? '' : 's');
    }
    return $label;
  }
  if ($diff->d > 0) {
    return $diff->d . ' day' . ($diff->d === 1 ? '' : 's');
  }
  return 'Less than 1 day';
}

function lms_public_purpose_copy($purpose) {
  $purpose = trim((string)$purpose);
  if ($purpose === 'Dairy') {
    return 'Best suited for milk production and dairy-focused farm planning.';
  }
  if ($purpose === 'Breeding') {
    return 'Best suited for herd improvement and breeding-focused farm planning.';
  }
  if ($purpose === 'Beef') {
    return 'Best suited for beef production and meat-focused farm planning.';
  }
  return 'Suitable for general livestock management use.';
}

function lms_public_availability_label($status) {
  return trim((string)$status) === 'Active' ? 'Available' : 'Unavailable';
}

$animal_id = strtoupper(trim($_GET['animal_id'] ?? ''));
if ($animal_id === '' || !preg_match('/^[A-Za-z0-9_-]{2,20}$/', $animal_id)) {
  echo "Invalid animal ID.";
  exit;
}

$animal_stmt = mysqli_prepare($con, "SELECT animal_id, status, notes, breed, purpose, origin_county, gender, date_of_birth, acquisition_date FROM animals WHERE animal_id = ? LIMIT 1");
mysqli_stmt_bind_param($animal_stmt, "s", $animal_id);
mysqli_stmt_execute($animal_stmt);
$animal_result = mysqli_stmt_get_result($animal_stmt);
$animal_data = $animal_result ? mysqli_fetch_assoc($animal_result) : null;
mysqli_stmt_close($animal_stmt);

if (!$animal_data) {
  echo "Error: Animal not found.";
  exit;
}

$is_public_user_view = $role === 'user';
if ($is_public_user_view && trim((string)($animal_data['status'] ?? '')) !== 'Active') {
  redirect_user_profile_notice("That animal is no longer available for public viewing.");
}

function fetch_records_by_animal($con, $sql, $animal_id) {
  $stmt = mysqli_prepare($con, $sql);
  mysqli_stmt_bind_param($stmt, "s", $animal_id);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  mysqli_stmt_close($stmt);
  return $result;
}

$health_result = null;
$breeding_result = null;
$feeding_result = null;
$sales_result = null;

if (!$is_public_user_view) {
  $health_result = fetch_records_by_animal(
    $con,
    "SELECT record_id, event_date, event_type, med_id, notes FROM health_records WHERE animal_id = ? ORDER BY event_date DESC",
    $animal_id
  );
  $breeding_result = fetch_records_by_animal(
    $con,
    "SELECT record_id, sire_id, event_date, event_type, notes FROM breeding_records WHERE animal_id = ? ORDER BY event_date DESC",
    $animal_id
  );
  $feeding_result = fetch_records_by_animal(
    $con,
    "SELECT record_id, feed_date, feed_type, quantity_kg, notes FROM feeding_records WHERE animal_id = ? ORDER BY feed_date DESC",
    $animal_id
  );
  $sales_result = fetch_records_by_animal(
    $con,
    "SELECT sale_id, sale_date, sale_price, buyer_name, buyer_phone, notes FROM sales_records WHERE animal_id = ? ORDER BY sale_date DESC",
    $animal_id
  );
}

$animal_profile_url = 'animal-profile.php?animal_id=' . urlencode($animal_id);
$user_request_url = 'user-panel.php?animal_id=' . urlencode($animal_id) . '&type=Purchase#list-request';
$user_inquiry_url = 'user-panel.php?animal_id=' . urlencode($animal_id) . '&type=Inquiry#list-request';
$public_age_label = lms_public_age_label($animal_data['date_of_birth'] ?? '');
$public_purpose_copy = lms_public_purpose_copy($animal_data['purpose'] ?? '');
$public_availability_label = lms_public_availability_label($animal_data['status'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <title>Animal Profile - <?php echo htmlspecialchars($animal_data['animal_id']); ?></title>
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
        padding: 15px 35px;
        font-size: 1.05rem;
        opacity: 0.85;
        transition: all 0.2s ease;
        border-left: 4px solid transparent;
      }

      .list-group-item:hover {
        background-color: var(--primary-dark-hover);
        color: var(--text-light);
        opacity: 1;
      }

      .list-group-item.active {
        background-color: var(--primary-accent-green);
        color: var(--primary-dark-green);
        opacity: 1;
        border-left: 4px solid var(--primary-accent-green);
        font-weight: 600;
      }

      .list-group-item.active:hover {
        color: var(--primary-dark-green);
      }

      .sidebar-toggle {
        position: relative;
        font-weight: 600;
      }

      .sidebar-toggle::after {
        content: '\25BE';
        position: absolute;
        right: 24px;
        transition: transform 0.2s ease;
      }

      .sidebar-toggle[aria-expanded="true"]::after {
        transform: rotate(180deg);
      }

      .submenu {
        background-color: #0f251a;
      }

      .submenu .list-group-item {
        background-color: #0f251a;
        padding-left: 48px;
        font-size: 0.98rem;
      }

      .main-content {
        margin-left: 250px;
        padding: 30px;
        width: calc(100% - 250px);
      }

      .main-content h3, .main-content h4 {
        font-weight: 600;
        color: var(--text-dark);
      }

      .profile-card {
        background-color: #fff;
        border-radius: 12px;
        padding: 25px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        margin-bottom: 30px;
      }

      .profile-card-header {
        border-bottom: 2px solid var(--card-background);
        padding-bottom: 15px;
        margin-bottom: 20px;
      }

      .profile-card-header h2 {
        font-weight: 700;
        color: var(--primary-dark-green);
        margin: 0;
      }

      .profile-card-header h2 span {
        font-weight: 400;
        color: #888;
        font-size: 1.5rem;
      }

      .detail-item {
        margin-bottom: 10px;
      }

      .detail-item strong {
        color: var(--text-dark);
        width: 120px;
        display: inline-block;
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

      .table-striped tbody tr:nth-of-type(odd) {
        background-color: rgba(0,0,0,0.02);
      }

      .table-hover tbody tr:hover {
        background-color: var(--card-background);
      }

      .public-profile-note {
        background-color: #ffffff;
        border-left: 4px solid var(--primary-accent-green);
        border-radius: 12px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        color: var(--text-dark);
        margin-bottom: 24px;
        padding: 18px 22px;
      }

      .public-profile-note p:last-child {
        margin-bottom: 0;
      }

      .public-decision-card {
        background: linear-gradient(135deg, #ffffff 0%, #eef8f0 100%);
        border-radius: 18px;
        box-shadow: 0 8px 24px rgba(0, 0, 0, 0.1);
        margin-bottom: 28px;
        overflow: hidden;
      }

      .public-decision-visual {
        align-items: center;
        background: radial-gradient(circle at top left, #dff7e5 0%, #f7fbf7 65%);
        display: flex;
        justify-content: center;
        min-height: 280px;
        padding: 32px 24px;
      }

      .public-decision-visual img {
        display: block;
        max-width: min(300px, 100%);
        width: 100%;
      }

      .public-decision-body {
        padding: 30px 30px 26px;
      }

      .public-decision-body h2 {
        color: var(--primary-dark-green);
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 10px;
      }

      .public-decision-body p {
        color: #476055;
        margin-bottom: 14px;
      }

      .public-badges {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 18px;
      }

      .public-badge {
        background-color: #e6f6ea;
        border: 1px solid #c8ebd0;
        border-radius: 999px;
        color: var(--primary-dark-green);
        display: inline-flex;
        font-size: 0.9rem;
        font-weight: 600;
        padding: 7px 12px;
      }

      .public-badge--status {
        background-color: #d6f5de;
        border-color: #9fe0ae;
      }

      .public-metrics {
        display: grid;
        gap: 14px;
        grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
        margin: 22px 0;
      }

      .public-metric {
        background-color: rgba(255, 255, 255, 0.9);
        border: 1px solid #e1eee4;
        border-radius: 12px;
        padding: 14px 16px;
      }

      .public-metric span {
        color: #6a7f73;
        display: block;
        font-size: 0.82rem;
        margin-bottom: 4px;
        text-transform: uppercase;
      }

      .public-metric strong {
        color: var(--text-dark);
        font-size: 1rem;
      }

      .public-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 20px;
      }

      .btn-outline-primary {
        border-color: var(--primary-dark-green);
        color: var(--primary-dark-green);
      }

      .btn-outline-primary:hover {
        background-color: var(--primary-dark-green);
        border-color: var(--primary-dark-green);
        color: #fff;
      }

      @media (max-width: 767px) {
        .public-decision-body {
          padding: 24px 20px 22px;
        }

        .public-decision-body h2 {
          font-size: 1.65rem;
        }

        .public-decision-visual {
          min-height: 220px;
          padding: 24px 18px;
        }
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
      <?php if ($role === 'admin') { ?>
        <div class="list-group" role="tablist">
          <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-dash">Dashboard</a>
          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#view-data-submenu" role="button" aria-expanded="true" aria-controls="view-data-submenu">View Data</a>
          <div class="collapse show" id="view-data-submenu">
            <div class="list-group submenu">
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-animal">Animals List</a>
              <a class="list-group-item list-group-item-action active" href="<?php echo htmlspecialchars($animal_profile_url); ?>">Animal Profile</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-med">Medicines List</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-health">Health Records</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-breeding">Breeding Records</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-feed">Feed Records</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-sales">Sales Records</a>
            </div>
          </div>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#manage-users-submenu" role="button" aria-expanded="false" aria-controls="manage-users-submenu">Manage Users</a>
          <div class="collapse" id="manage-users-submenu">
            <div class="list-group submenu">
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-emp">Employee List</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-user">User List</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-requests">Client Requests</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-settings">Add Employee</a>
              <a class="list-group-item list-group-item-action" href="admin-panel1.php#list-settings1">Delete Employee</a>
            </div>
          </div>

          <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
        </div>
      <?php } elseif ($role === 'employee') { ?>
        <div class="list-group" role="tablist">
          <a class="list-group-item list-group-item-action" href="emp-panel.php#list-dash">Dashboard</a>
          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#view-data-submenu" role="button" aria-expanded="true" aria-controls="view-data-submenu">View Data</a>
          <div class="collapse show" id="view-data-submenu">
            <div class="list-group submenu">
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-animal">Animals</a>
              <a class="list-group-item list-group-item-action active" href="<?php echo htmlspecialchars($animal_profile_url); ?>">Animal Profile</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-med">Medicine</a>
            </div>
          </div>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#add-record-submenu" role="button" aria-expanded="false" aria-controls="add-record-submenu">Add New Record</a>
          <div class="collapse" id="add-record-submenu">
            <div class="list-group submenu">
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-settings">Add Animal</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-settings2">Add Medicine</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-health">Add Health Record</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-breeding">Add Breeding Record</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-feeding">Add Feed Record</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-sale">Record Manual Sale</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-approved-requests">Approved Client Requests</a>
            </div>
          </div>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#admin-submenu" role="button" aria-expanded="false" aria-controls="admin-submenu">Administration</a>
          <div class="collapse" id="admin-submenu">
            <div class="list-group submenu">
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-settings1">Delete Animal</a>
              <a class="list-group-item list-group-item-action" href="emp-panel.php#list-settings3">Delete Medicine</a>
            </div>
          </div>

          <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
        </div>
      <?php } else { ?>
        <div class="list-group" role="tablist">
          <a class="list-group-item list-group-item-action" href="user-panel.php#list-dash">Dashboard</a>
          <a class="list-group-item list-group-item-action" href="user-panel.php#list-animals">Available Animals</a>
          <a class="list-group-item list-group-item-action active" href="<?php echo htmlspecialchars($animal_profile_url); ?>">Animal Profile</a>
          <a class="list-group-item list-group-item-action" href="user-panel.php#list-request">New Request</a>
          <a class="list-group-item list-group-item-action" href="user-panel.php#list-requests">My Requests</a>
          <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
        </div>
      <?php } ?>
    </div>

    <div class="main-content">
      <h3 style="padding-bottom: 20px;">ANIMAL PROFILE</h3>

      <?php if ($is_public_user_view) { ?>
        <div class="public-decision-card">
          <div class="row no-gutters">
            <div class="col-lg-5">
              <div class="public-decision-visual">
                <img src="brand-logo.png" alt="Livestock Management System">
              </div>
            </div>
            <div class="col-lg-7">
              <div class="public-decision-body">
                <h2><?php echo htmlspecialchars($animal_data['animal_id']); ?> <span style="font-weight:400; color:#5f7468;">(<?php echo htmlspecialchars($animal_data['breed']); ?>)</span></h2>
                <div class="public-badges">
                  <span class="public-badge public-badge--status"><?php echo htmlspecialchars($public_availability_label); ?></span>
                  <span class="public-badge"><?php echo htmlspecialchars($animal_data['purpose'] ?? 'General'); ?></span>
                  <span class="public-badge"><?php echo htmlspecialchars($animal_data['origin_county'] ?? 'County not listed'); ?></span>
                </div>
                <p><?php echo htmlspecialchars($public_purpose_copy); ?></p>
                <p><?php echo htmlspecialchars(($animal_data['notes'] ?? '') !== '' ? $animal_data['notes'] : 'No additional description has been added for this animal yet.'); ?></p>

                <div class="public-metrics">
                  <div class="public-metric">
                    <span>Age</span>
                    <strong><?php echo htmlspecialchars($public_age_label); ?></strong>
                  </div>
                  <div class="public-metric">
                    <span>Gender</span>
                    <strong><?php echo htmlspecialchars($animal_data['gender']); ?></strong>
                  </div>
                  <div class="public-metric">
                    <span>Date of Birth</span>
                    <strong><?php echo htmlspecialchars($animal_data['date_of_birth']); ?></strong>
                  </div>
                  <div class="public-metric">
                    <span>Acquisition Date</span>
                    <strong><?php echo htmlspecialchars($animal_data['acquisition_date'] ?? 'Not listed'); ?></strong>
                  </div>
                </div>

                <div class="public-actions">
                  <a class="btn btn-primary" href="<?php echo htmlspecialchars($user_request_url); ?>">Request Purchase</a>
                  <a class="btn btn-outline-primary" href="<?php echo htmlspecialchars($user_inquiry_url); ?>">Send Inquiry</a>
                  <a class="btn btn-outline-secondary" href="user-panel.php#list-animals">Back to Animals</a>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="public-profile-note">
          <p>Need more details or want to confirm availability? Use the request options above and the team will follow up with you.</p>
        </div>
      <?php } else { ?>
        <div class="profile-card">
          <div class="profile-card-header">
            <h2><?php echo htmlspecialchars($animal_data['animal_id']); ?> <span>(<?php echo htmlspecialchars($animal_data['breed']); ?>)</span></h2>
          </div>
          <div class="row">
            <div class="col-md-6">
              <div class="detail-item"><strong>Status:</strong> <?php echo htmlspecialchars($animal_data['status']); ?></div>
              <div class="detail-item"><strong>Purpose:</strong> <?php echo htmlspecialchars($animal_data['purpose'] ?? ''); ?></div>
              <div class="detail-item"><strong>Gender:</strong> <?php echo htmlspecialchars($animal_data['gender']); ?></div>
            </div>
            <div class="col-md-6">
              <div class="detail-item"><strong>Date of Birth:</strong> <?php echo htmlspecialchars($animal_data['date_of_birth']); ?></div>
              <div class="detail-item"><strong>Acquisition Date:</strong> <?php echo htmlspecialchars($animal_data['acquisition_date'] ?? ''); ?></div>
              <div class="detail-item"><strong>Origin County:</strong> <?php echo htmlspecialchars($animal_data['origin_county'] ?? ''); ?></div>
              <div class="detail-item"><strong>Notes:</strong> <?php echo htmlspecialchars($animal_data['notes']); ?></div>
            </div>
          </div>
        </div>

        <h4>Health Records</h4>
        <table class="table table-hover table-striped">
          <thead>
            <tr>
              <th scope="col">Record ID</th>
              <th scope="col">Event Date</th>
              <th scope="col">Event Type</th>
              <th scope="col">Medicine ID</th>
              <th scope="col">Notes</th>
            </tr>
          </thead>
          <tbody>
            <?php
              if (!$health_result || mysqli_num_rows($health_result) === 0) {
                echo '<tr><td colspan="5">No health records found for this animal.</td></tr>';
              } else {
                while ($row = mysqli_fetch_assoc($health_result)) {
            ?>
              <tr>
                <td><?php echo (int)$row['record_id']; ?></td>
                <td><?php echo htmlspecialchars($row['event_date']); ?></td>
                <td><?php echo htmlspecialchars($row['event_type']); ?></td>
                <td><?php echo htmlspecialchars($row['med_id']); ?></td>
                <td><?php echo htmlspecialchars($row['notes']); ?></td>
              </tr>
            <?php
                }
              }
            ?>
          </tbody>
        </table>
        <br>

        <h4>Breeding Records</h4>
        <table class="table table-hover table-striped">
          <thead>
            <tr>
              <th scope="col">Record ID</th>
              <th scope="col">Sire ID</th>
              <th scope="col">Event Date</th>
              <th scope="col">Event Type</th>
              <th scope="col">Notes</th>
            </tr>
          </thead>
          <tbody>
            <?php
              if (!$breeding_result || mysqli_num_rows($breeding_result) === 0) {
                echo '<tr><td colspan="5">No breeding records found for this animal.</td></tr>';
              } else {
                while ($row = mysqli_fetch_assoc($breeding_result)) {
            ?>
              <tr>
                <td><?php echo (int)$row['record_id']; ?></td>
                <td><?php echo htmlspecialchars($row['sire_id']); ?></td>
                <td><?php echo htmlspecialchars($row['event_date']); ?></td>
                <td><?php echo htmlspecialchars($row['event_type']); ?></td>
                <td><?php echo htmlspecialchars($row['notes']); ?></td>
              </tr>
            <?php
                }
              }
            ?>
          </tbody>
        </table>
        <br>

        <h4>Feeding Records</h4>
        <table class="table table-hover table-striped">
          <thead>
            <tr>
              <th scope="col">Record ID</th>
              <th scope="col">Feed Date</th>
              <th scope="col">Feed Type</th>
              <th scope="col">Quantity (KG)</th>
              <th scope="col">Notes</th>
            </tr>
          </thead>
          <tbody>
            <?php
              if (!$feeding_result || mysqli_num_rows($feeding_result) === 0) {
                echo '<tr><td colspan="5">No feeding records found for this animal.</td></tr>';
              } else {
                while ($row = mysqli_fetch_assoc($feeding_result)) {
            ?>
              <tr>
                <td><?php echo (int)$row['record_id']; ?></td>
                <td><?php echo htmlspecialchars($row['feed_date']); ?></td>
                <td><?php echo htmlspecialchars($row['feed_type']); ?></td>
                <td><?php echo htmlspecialchars($row['quantity_kg']); ?></td>
                <td><?php echo htmlspecialchars($row['notes']); ?></td>
              </tr>
            <?php
                }
              }
            ?>
          </tbody>
        </table>
        <br>

        <h4>Sales Records</h4>
        <table class="table table-hover table-striped">
          <thead>
            <tr>
              <th scope="col">Sale ID</th>
              <th scope="col">Sale Date</th>
              <th scope="col">Sale Price</th>
              <th scope="col">Buyer Name</th>
              <th scope="col">Buyer Phone</th>
              <th scope="col">Notes</th>
            </tr>
          </thead>
          <tbody>
            <?php
              if (!$sales_result || mysqli_num_rows($sales_result) === 0) {
                echo '<tr><td colspan="6">No sales records found for this animal.</td></tr>';
              } else {
                while ($row = mysqli_fetch_assoc($sales_result)) {
            ?>
              <tr>
                <td><?php echo (int)$row['sale_id']; ?></td>
                <td><?php echo htmlspecialchars($row['sale_date']); ?></td>
                <td><?php echo htmlspecialchars(lms_format_currency($row['sale_price'])); ?></td>
                <td><?php echo htmlspecialchars($row['buyer_name']); ?></td>
                <td><?php echo htmlspecialchars($row['buyer_phone'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['notes']); ?></td>
              </tr>
            <?php
                }
              }
            ?>
          </tbody>
        </table>
        <br>
      <?php } ?>
    </div>

    <script src="https://code.jquery.com/jquery-3.2.1.slim.min.js" integrity="sha384-KJ3o2DKtIkvYIK3UENzmM7KCkRr/rE9/Qpg6aAZGJwFDMVNA/GpGFF93hXpG5KkN" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.11.0/umd/popper.min.js" integrity="sha384-b/U6ypiBEHpOf/4+1nzFpr53nxSS+GLCkfwBdFNTxtclqqenISfwAzpKaMNFNmj4" crossorigin="anonymous"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/js/bootstrap.min.js" integrity="sha384-h0AbiXch4ZDo7tp9hKZ4TsHbi047NrKGLO3SEJAg45jXxnGIfYzk4Si90RDIqNm1" crossorigin="anonymous"></script>
  </body>
</html>
