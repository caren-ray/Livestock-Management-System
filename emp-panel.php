<?php 
include('func1.php');
require_once __DIR__ . '/db.php';

  if (!isset($_SESSION['eid']) || !isset($_SESSION['empname']) || $_SESSION['eid'] === '') {
    header("Location:index.php");
    exit;
  }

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

  $eid = $_SESSION['eid'];
  $emp = $_SESSION['empname'];

  $today_date = date("Y-m-d"); // Used for validations
  $animal_term = trim($_GET['animal_term'] ?? '');
  $animal_purpose = trim($_GET['animal_purpose'] ?? '');
  $animal_status = trim($_GET['animal_status'] ?? '');
  $animal_county = trim($_GET['animal_county'] ?? '');
  $animal_term = substr($animal_term, 0, 100);
  $animal_purpose = substr($animal_purpose, 0, 20);
  $animal_status = substr($animal_status, 0, 20);
  $animal_county = substr($animal_county, 0, 50);
  $allowed_animal_purposes = ['Dairy', 'Breeding', 'Beef'];
  $allowed_animal_statuses = ['Active', 'Sold', 'Deceased'];

  function lms_h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
  }

  $prefill_sale_request_id = 0;
  $prefill_sale_animal_id = '';
  $prefill_sale_buyer_name = '';
  $prefill_sale_buyer_phone = '';
  $prefill_sale_notes = '';
  $prefill_sale_warning = '';
  $requested_sale_request_id = (int)($_GET['request_id'] ?? 0);

  if ($requested_sale_request_id > 0) {
    $req_stmt = mysqli_prepare(
      $con,
      "SELECT r.request_id, r.animal_id, r.status, r.request_type, r.message, u.fname, u.lname, u.contact, a.status AS animal_status
       FROM animal_requests r
       LEFT JOIN userreg u ON u.pid = r.pid
       LEFT JOIN animals a ON a.animal_id = r.animal_id
       WHERE r.request_id = ?
       LIMIT 1"
    );
    if ($req_stmt) {
      mysqli_stmt_bind_param($req_stmt, "i", $requested_sale_request_id);
      mysqli_stmt_execute($req_stmt);
      $req_result = mysqli_stmt_get_result($req_stmt);
      $req_row = $req_result ? mysqli_fetch_assoc($req_result) : null;
      mysqli_stmt_close($req_stmt);

      if (!$req_row) {
        $prefill_sale_warning = "Selected request was not found.";
      } elseif (($req_row['status'] ?? '') !== 'Approved') {
        $prefill_sale_warning = "Selected request is not in Approved status.";
      } elseif (($req_row['request_type'] ?? '') !== 'Purchase') {
        $prefill_sale_warning = "Only Approved Purchase requests can be converted to a sale.";
      } elseif (($req_row['animal_status'] ?? '') !== 'Active') {
        $prefill_sale_warning = "Approved request exists, but the animal is not Active anymore.";
      } else {
        $prefill_sale_request_id = (int)$req_row['request_id'];
        $prefill_sale_animal_id = strtoupper(trim($req_row['animal_id'] ?? ''));
        $prefill_sale_buyer_name = trim(($req_row['fname'] ?? '') . ' ' . ($req_row['lname'] ?? ''));
        if ($prefill_sale_buyer_name === '') {
          $prefill_sale_buyer_name = 'Requested Client';
        }
        $prefill_sale_buyer_phone = trim($req_row['contact'] ?? '');
        $prefill_sale_notes = 'Converted from approved request #' . $prefill_sale_request_id;
      }
    }
  }

  // --- Get a list of all animals for dropdowns ---
  $animal_list_query = "SELECT animal_id FROM animals ORDER BY animal_id";
  $animal_result = mysqli_query($con, $animal_list_query);
  $animal_options = "";
  if(mysqli_num_rows($animal_result) > 0) {
      while($row = mysqli_fetch_array($animal_result)) {
          $animal_options .= '<option value="'.lms_h($row['animal_id']).'">'.lms_h($row['animal_id']).'</option>';
      }
  } else {
      $animal_options = '<option value="" disabled>No animals found. Please add an animal first.</option>';
  }
  
  // --- Get a list of only ACTIVE animals for new records ---
  $active_animal_list_query = "SELECT animal_id FROM animals WHERE status='Active' ORDER BY animal_id";
  $active_animal_result = mysqli_query($con, $active_animal_list_query);
  $active_animal_options = "";
  $active_animal_options_for_sale = "";
  if(mysqli_num_rows($active_animal_result) > 0) {
      while($row = mysqli_fetch_array($active_animal_result)) {
          $animal_option_id = $row['animal_id'];
          $active_animal_options .= '<option value="'.lms_h($animal_option_id).'">'.lms_h($animal_option_id).'</option>';
          $selected = ($prefill_sale_animal_id !== '' && $prefill_sale_animal_id === $animal_option_id) ? ' selected' : '';
          $active_animal_options_for_sale .= '<option value="'.lms_h($animal_option_id).'"'.$selected.'>'.lms_h($animal_option_id).'</option>';
      }
  } else {
      $active_animal_options = '<option value="" disabled>No active animals found.</option>';
      $active_animal_options_for_sale = '<option value="" disabled>No active animals found.</option>';
  }

  // --- Get a list of all medicines for dropdowns ---
  $medicine_list_query = "SELECT med_id, med_name FROM medicines ORDER BY med_name";
  $medicine_result = mysqli_query($con, $medicine_list_query);
  $medicine_options = "";
  if(mysqli_num_rows($medicine_result) > 0) {
      while($row = mysqli_fetch_array($medicine_result)) {
          // Format: "M001 - Penicillin G"
          $medicine_options .= '<option value="'.lms_h($row['med_id']).'">'.lms_h($row['med_id']).' - '.lms_h($row['med_name']).'</option>';
      }
  } else {
      $medicine_options = '<option value="" disabled>No medicines found. Please add medicine first.</option>';
  }
  
  // --- Get Recent Health Activity ---
  $recent_health_query = "SELECT * FROM health_records ORDER BY record_id DESC LIMIT 5";
  $recent_health_result = mysqli_query($con, $recent_health_query);

  // --- Approved requests ready for employee conversion ---
  $approved_requests_query = "SELECT r.request_id, r.animal_id, r.request_type, r.message, r.preferred_contact, r.created_at,
                                     u.fname, u.lname, u.email, u.contact, a.status AS animal_status
                              FROM animal_requests r
                              LEFT JOIN userreg u ON u.pid = r.pid
                              LEFT JOIN animals a ON a.animal_id = r.animal_id
                              WHERE r.status='Approved' AND r.request_type='Purchase'
                              ORDER BY r.created_at DESC";
  $approved_requests_result = mysqli_query($con, $approved_requests_query);
  
  // --- END: Get lists ---
  function redirect_with_emp_flash($message, $type, $tab_hash) {
    $_SESSION['emp_flash_msg'] = $message;
    $_SESSION['emp_flash_type'] = $type;
    header("Location: emp-panel.php#" . $tab_hash);
    exit;
  }

  function is_valid_iso_date($date_value) {
    $date = DateTime::createFromFormat('Y-m-d', $date_value);
    return $date && $date->format('Y-m-d') === $date_value;
  }

  $emp_flash_msg = $_SESSION['emp_flash_msg'] ?? '';
  $emp_flash_type = $_SESSION['emp_flash_type'] ?? 'info';
  unset($_SESSION['emp_flash_msg'], $_SESSION['emp_flash_type']);

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Add animal ---
    if (isset($_POST['psub'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      $notes = trim($_POST['notes'] ?? '');
      $breed = trim($_POST['breed'] ?? '');
      $purpose = trim($_POST['purpose'] ?? '');
      $origin_county = trim($_POST['origin_county'] ?? '');
      $gender = trim($_POST['gender'] ?? '');
      $date_of_birth = trim($_POST['date_of_birth'] ?? '');
      $acquisition_date = trim($_POST['acquisition_date'] ?? '');
      $status = trim($_POST['status'] ?? '');

      $errors = [];
      if ($animal_id === '' || !preg_match('/^[A-Za-z0-9_-]{2,20}$/', $animal_id)) {
        $errors[] = "Animal ID should be 2-20 letters/numbers.";
      }
      if ($notes === '') {
        $errors[] = "Notes are required.";
      }
      if ($breed === '') {
        $errors[] = "Breed is required.";
      }
      if (!in_array($purpose, ['Dairy', 'Breeding', 'Beef'], true)) {
        $errors[] = "Please select a valid purpose.";
      }
      if ($origin_county === '' || !preg_match('/^[A-Za-z ]{2,50}$/', $origin_county)) {
        $errors[] = "Origin county should contain only letters and spaces.";
      }
      if (!in_array($gender, ['Male', 'Female'], true)) {
        $errors[] = "Please select a valid gender.";
      }
      if (!is_valid_iso_date($date_of_birth) || $date_of_birth > $today_date) {
        $errors[] = "Date of birth cannot be in the future.";
      }
      if (!is_valid_iso_date($acquisition_date) || $acquisition_date > $today_date) {
        $errors[] = "Acquisition date cannot be in the future.";
      }
      if (is_valid_iso_date($date_of_birth) && is_valid_iso_date($acquisition_date) && $acquisition_date < $date_of_birth) {
        $errors[] = "Acquisition date cannot be earlier than date of birth.";
      }
      if (!in_array($status, ['Active', 'Sold', 'Deceased'], true)) {
        $errors[] = "Please select a valid status.";
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $notes_sql = mysqli_real_escape_string($con, $notes);
      $breed_sql = mysqli_real_escape_string($con, $breed);
      $purpose_sql = mysqli_real_escape_string($con, $purpose);
      $origin_county_sql = mysqli_real_escape_string($con, $origin_county);
      $gender_sql = mysqli_real_escape_string($con, $gender);
      $date_sql = mysqli_real_escape_string($con, $date_of_birth);
      $acquisition_date_sql = mysqli_real_escape_string($con, $acquisition_date);
      $status_sql = mysqli_real_escape_string($con, $status);

      if (empty($errors)) {
        $exists = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' LIMIT 1");
        if ($exists && mysqli_num_rows($exists) > 0) {
          $errors[] = "Animal ID already exists.";
        }
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-settings');
      }

      $query = "INSERT INTO animals(animal_id, notes, breed, purpose, origin_county, gender, date_of_birth, acquisition_date, status)
                VALUES ('$animal_id_sql','$notes_sql','$breed_sql','$purpose_sql','$origin_county_sql','$gender_sql','$date_sql','$acquisition_date_sql','$status_sql')";
      $result = mysqli_query($con, $query);
      if ($result) {
        redirect_with_emp_flash("Animal added successfully.", 'success', 'list-settings');
      }
      redirect_with_emp_flash("Unable to add animal
    . Check entered values.", 'danger', 'list-settings');
    }

    // --- Delete Animal (blocked if history exists) ---
    if (isset($_POST['psub1'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      if ($animal_id === '') {
        redirect_with_emp_flash("Please select an animal to delete.", 'danger', 'list-settings1');
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $ref_sql = "SELECT
                  (SELECT COUNT(*) FROM health_records WHERE animal_id='$animal_id_sql') +
                  (SELECT COUNT(*) FROM breeding_records WHERE animal_id='$animal_id_sql' OR sire_id='$animal_id_sql') +
                  (SELECT COUNT(*) FROM feeding_records WHERE animal_id='$animal_id_sql') +
                  (SELECT COUNT(*) FROM sales_records WHERE animal_id='$animal_id_sql') AS ref_total";
      $ref_result = mysqli_query($con, $ref_sql);
      $ref_row = $ref_result ? mysqli_fetch_assoc($ref_result) : ['ref_total' => 0];

      if ((int)$ref_row['ref_total'] > 0) {
        redirect_with_emp_flash("Cannot delete animal with existing records. Keep it and use status (Sold/Deceased).", 'warning', 'list-settings1');
      }

      $delete_query = "DELETE FROM animals WHERE animal_id='$animal_id_sql' LIMIT 1";
      mysqli_query($con, $delete_query);
      if (mysqli_affected_rows($con) > 0) {
        redirect_with_emp_flash("Animal removed successfully.", 'success', 'list-settings1');
      }
      redirect_with_emp_flash("No animal found for that ID.", 'warning', 'list-settings1');
    }

    // --- Add Medicine ---
    if (isset($_POST['msub'])) {
      $mid = strtoupper(trim($_POST['mid'] ?? ''));
      $mname = trim($_POST['mname'] ?? '');
      $mtype = trim($_POST['mtype'] ?? '');
      $mcost_raw = trim($_POST['mcost'] ?? '');
      $mdesc = trim($_POST['mdesc'] ?? '');

      $errors = [];
      if ($mid === '' || !preg_match('/^[A-Za-z0-9_-]{2,20}$/', $mid)) {
        $errors[] = "Medicine ID should be 2-20 letters/numbers.";
      }
      if ($mname === '') {
        $errors[] = "Medicine name is required.";
      }
      if ($mtype === '') {
        $errors[] = "Medicine type is required.";
      }
      if (!is_numeric($mcost_raw) || (float)$mcost_raw < 0) {
        $errors[] = "Medicine cost must be a non-negative number.";
      }
      if ($mdesc === '') {
        $errors[] = "Medicine description is required.";
      }

      $mid_sql = mysqli_real_escape_string($con, $mid);
      $mname_sql = mysqli_real_escape_string($con, $mname);
      $mtype_sql = mysqli_real_escape_string($con, $mtype);
      $mcost_sql = mysqli_real_escape_string($con, number_format((float)$mcost_raw, 2, '.', ''));
      $mdesc_sql = mysqli_real_escape_string($con, $mdesc);

      if (empty($errors)) {
        $exists = mysqli_query($con, "SELECT med_id FROM medicines WHERE med_id='$mid_sql' LIMIT 1");
        if ($exists && mysqli_num_rows($exists) > 0) {
          $errors[] = "Medicine ID already exists.";
        }
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-settings2');
      }

      $query = "INSERT INTO medicines(med_id, med_name, med_type, med_cost, med_desc) VALUES ('$mid_sql','$mname_sql','$mtype_sql','$mcost_sql','$mdesc_sql')";
      $result = mysqli_query($con, $query);
      if ($result) {
        redirect_with_emp_flash("Medicine added successfully.", 'success', 'list-settings2');
      }
      redirect_with_emp_flash("Unable to add medicine. Check entered values.", 'danger', 'list-settings2');
    }

    // --- Delete Medicine (by ID, blocked if used) ---
    if (isset($_POST['msub1'])) {
      $mid = strtoupper(trim($_POST['mid'] ?? ''));
      if ($mid === '') {
        redirect_with_emp_flash("Please select a medicine to delete.", 'danger', 'list-settings3');
      }

      $mid_sql = mysqli_real_escape_string($con, $mid);
      $used_result = mysqli_query($con, "SELECT COUNT(*) AS total FROM health_records WHERE med_id='$mid_sql'");
      $used_row = $used_result ? mysqli_fetch_assoc($used_result) : ['total' => 0];
      if ((int)$used_row['total'] > 0) {
        redirect_with_emp_flash("Cannot delete medicine already used in health records.", 'warning', 'list-settings3');
      }

      mysqli_query($con, "DELETE FROM medicines WHERE med_id='$mid_sql' LIMIT 1");
      if (mysqli_affected_rows($con) > 0) {
        redirect_with_emp_flash("Medicine removed successfully.", 'success', 'list-settings3');
      }
      redirect_with_emp_flash("No medicine found for that ID.", 'warning', 'list-settings3');
    }

    // --- Add Health Record ---
    if (isset($_POST['health_submit'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      $event_date = trim($_POST['event_date'] ?? '');
      $event_type = trim($_POST['event_type'] ?? '');
      $med_id = strtoupper(trim($_POST['med_id'] ?? ''));
      $notes = trim($_POST['notes'] ?? '');

      $errors = [];
      $allowed_types = ['Vaccination', 'Deworming', 'Illness', 'Injury', 'Check-up'];

      if ($animal_id === '') {
        $errors[] = "Animal ID is required.";
      }
      if (!is_valid_iso_date($event_date) || $event_date > $today_date) {
        $errors[] = "Event date must be today or in the past.";
      }
      if (!in_array($event_type, $allowed_types, true)) {
        $errors[] = "Please select a valid event type.";
      }
      if ($notes === '') {
        $errors[] = "Notes are required.";
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $event_date_sql = mysqli_real_escape_string($con, $event_date);
      $event_type_sql = mysqli_real_escape_string($con, $event_type);
      $med_id_sql = mysqli_real_escape_string($con, $med_id);
      $notes_sql = mysqli_real_escape_string($con, $notes);

      $active_animal_check = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' AND status='Active' LIMIT 1");
      if (!$active_animal_check || mysqli_num_rows($active_animal_check) === 0) {
        $errors[] = "Selected animal is not active.";
      }

      if ($med_id !== '') {
        $med_exists = mysqli_query($con, "SELECT med_id FROM medicines WHERE med_id='$med_id_sql' LIMIT 1");
        if (!$med_exists || mysqli_num_rows($med_exists) === 0) {
          $errors[] = "Selected medicine does not exist.";
        }
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-health');
      }

      $query = "INSERT INTO health_records(animal_id, event_date, event_type, med_id, notes) VALUES ('$animal_id_sql','$event_date_sql','$event_type_sql','$med_id_sql','$notes_sql')";
      if (mysqli_query($con, $query)) {
        redirect_with_emp_flash("Health record added successfully.", 'success', 'list-health');
      }
      redirect_with_emp_flash("Failed to add health record.", 'danger', 'list-health');
    }

    // --- Add Breeding Record ---
    if (isset($_POST['breeding_submit'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      $event_date = trim($_POST['event_date'] ?? '');
      $event_type = trim($_POST['event_type'] ?? '');
      $sire_id = strtoupper(trim($_POST['sire_id'] ?? ''));
      $notes = trim($_POST['notes'] ?? '');

      $errors = [];
      $allowed_types = [
        'Artificial Insemination',
        'Natural Mating',
        'Pregnancy Check - Positive',
        'Pregnancy Check - Negative',
        'Birth'
      ];

      if ($animal_id === '') {
        $errors[] = "Animal ID is required.";
      }
      if (!is_valid_iso_date($event_date) || $event_date > $today_date) {
        $errors[] = "Event date must be today or in the past.";
      }
      if (!in_array($event_type, $allowed_types, true)) {
        $errors[] = "Please select a valid event type.";
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $event_date_sql = mysqli_real_escape_string($con, $event_date);
      $event_type_sql = mysqli_real_escape_string($con, $event_type);
      $sire_id_sql = mysqli_real_escape_string($con, $sire_id);
      $notes_sql = mysqli_real_escape_string($con, $notes);

      $active_animal_check = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' AND status='Active' LIMIT 1");
      if (!$active_animal_check || mysqli_num_rows($active_animal_check) === 0) {
        $errors[] = "Selected animal is not active.";
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-breeding');
      }

      $query = "INSERT INTO breeding_records(animal_id, event_date, event_type, sire_id, notes) VALUES ('$animal_id_sql','$event_date_sql','$event_type_sql','$sire_id_sql','$notes_sql')";
      if (mysqli_query($con, $query)) {
        redirect_with_emp_flash("Breeding record added successfully.", 'success', 'list-breeding');
      }
      redirect_with_emp_flash("Failed to add breeding record.", 'danger', 'list-breeding');
    }

    // --- Add Feed Record ---
    if (isset($_POST['feeding_submit'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      $feed_date = trim($_POST['feed_date'] ?? '');
      $feed_type = trim($_POST['feed_type'] ?? '');
      $quantity_kg_raw = trim($_POST['quantity_kg'] ?? '');
      $unit_cost_raw = trim($_POST['unit_cost'] ?? '');
      $notes = trim($_POST['notes'] ?? '');

      $errors = [];
      if ($animal_id === '') {
        $errors[] = "Animal ID is required.";
      }
      if (!is_valid_iso_date($feed_date) || $feed_date > $today_date) {
        $errors[] = "Feed date must be today or in the past.";
      }
      if ($feed_type === '') {
        $errors[] = "Feed type is required.";
      }
      if (!is_numeric($quantity_kg_raw) || (float)$quantity_kg_raw <= 0) {
        $errors[] = "Quantity must be a number greater than 0.";
      }
      if (!is_numeric($unit_cost_raw) || (float)$unit_cost_raw < 0) {
        $errors[] = "Unit cost must be a non-negative number.";
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $feed_date_sql = mysqli_real_escape_string($con, $feed_date);
      $feed_type_sql = mysqli_real_escape_string($con, $feed_type);
      $quantity_kg = (float)$quantity_kg_raw;
      $unit_cost = (float)$unit_cost_raw;
      $total_cost = $quantity_kg * $unit_cost;
      $quantity_kg_sql = mysqli_real_escape_string($con, number_format($quantity_kg, 2, '.', ''));
      $unit_cost_sql = mysqli_real_escape_string($con, number_format($unit_cost, 2, '.', ''));
      $total_cost_sql = mysqli_real_escape_string($con, number_format($total_cost, 2, '.', ''));
      $notes_sql = mysqli_real_escape_string($con, $notes);

      $active_animal_check = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' AND status='Active' LIMIT 1");
      if (!$active_animal_check || mysqli_num_rows($active_animal_check) === 0) {
        $errors[] = "Selected animal is not active.";
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-feeding');
      }

      $query = "INSERT INTO feeding_records(animal_id, feed_date, feed_type, quantity_kg, unit_cost, total_cost, notes) VALUES ('$animal_id_sql','$feed_date_sql','$feed_type_sql','$quantity_kg_sql','$unit_cost_sql','$total_cost_sql','$notes_sql')";
      if (mysqli_query($con, $query)) {
        redirect_with_emp_flash("Feed record added successfully. Total Cost: " . lms_format_currency($total_cost), 'success', 'list-feeding');
      }
      redirect_with_emp_flash("Failed to add feed record.", 'danger', 'list-feeding');
    }

    // --- Record Sale (manual or from an approved client request) ---
    if (isset($_POST['sale_submit'])) {
      $animal_id = strtoupper(trim($_POST['animal_id'] ?? ''));
      $sale_date = trim($_POST['sale_date'] ?? '');
      $sale_price_raw = trim($_POST['sale_price'] ?? '');
      $buyer_name = trim($_POST['buyer_name'] ?? '');
      $buyer_phone = trim($_POST['buyer_phone'] ?? '');
      $notes = trim($_POST['notes'] ?? '');
      $request_id = (int)($_POST['request_id'] ?? 0);

      $errors = [];
      if ($animal_id === '') {
        $errors[] = "Animal ID is required.";
      }
      if (!is_valid_iso_date($sale_date) || $sale_date > $today_date) {
        $errors[] = "Sale date must be today or in the past.";
      }
      if (!is_numeric($sale_price_raw) || (float)$sale_price_raw <= 0) {
        $errors[] = "Sale price must be greater than 0.";
      }
      if ($buyer_name === '') {
        $errors[] = "Buyer name is required.";
      }
      if (!preg_match('/^\d{10,15}$/', $buyer_phone)) {
        $errors[] = "Buyer phone must contain 10 to 15 digits only.";
      }

      $animal_id_sql = mysqli_real_escape_string($con, $animal_id);
      $sale_date_sql = mysqli_real_escape_string($con, $sale_date);
      $sale_price_sql = mysqli_real_escape_string($con, number_format((float)$sale_price_raw, 2, '.', ''));
      $buyer_name_sql = mysqli_real_escape_string($con, $buyer_name);
      $buyer_phone_sql = mysqli_real_escape_string($con, $buyer_phone);
      $notes_sql = mysqli_real_escape_string($con, $notes);

      $active_animal_check = mysqli_query($con, "SELECT animal_id FROM animals WHERE animal_id='$animal_id_sql' AND status='Active' LIMIT 1");
      if (!$active_animal_check || mysqli_num_rows($active_animal_check) === 0) {
        $errors[] = "Only active animals can be sold.";
      }

      if ($request_id > 0) {
        $request_stmt = mysqli_prepare($con, "SELECT animal_id, status, request_type FROM animal_requests WHERE request_id = ? LIMIT 1");
        if (!$request_stmt) {
          $errors[] = "Unable to validate the linked request.";
        } else {
          mysqli_stmt_bind_param($request_stmt, "i", $request_id);
          mysqli_stmt_execute($request_stmt);
          $request_result = mysqli_stmt_get_result($request_stmt);
          $request_row = $request_result ? mysqli_fetch_assoc($request_result) : null;
          mysqli_stmt_close($request_stmt);

          if (!$request_row) {
            $errors[] = "Linked request was not found.";
          } else {
            $request_animal = strtoupper(trim($request_row['animal_id'] ?? ''));
            $request_status = trim($request_row['status'] ?? '');
            $request_type = trim($request_row['request_type'] ?? '');
            if ($request_status !== 'Approved') {
              $errors[] = "Only Approved requests can be converted to a sale.";
            }
            if ($request_type !== 'Purchase') {
              $errors[] = "Only Approved Purchase requests can be converted to a sale.";
            }
            if ($request_animal !== $animal_id) {
              $errors[] = "Selected animal does not match the linked request.";
            }
          }
        }
      }

      if (!empty($errors)) {
        redirect_with_emp_flash(implode(' ', $errors), 'danger', 'list-sale');
      }

      mysqli_begin_transaction($con);
      $insert_sale = mysqli_query($con, "INSERT INTO sales_records(animal_id, sale_date, sale_price, buyer_name, buyer_phone, notes) VALUES ('$animal_id_sql','$sale_date_sql','$sale_price_sql','$buyer_name_sql','$buyer_phone_sql','$notes_sql')");
      $update_status = false;
      $update_request = true;
      $close_open_requests = true;
      $closed_requests_count = 0;
      if ($insert_sale) {
        $update_result = mysqli_query($con, "UPDATE animals SET status='Sold' WHERE animal_id='$animal_id_sql' AND status='Active'");
        $update_status = $update_result && mysqli_affected_rows($con) === 1;
        if ($update_status && $request_id > 0) {
          $update_request_result = mysqli_query($con, "UPDATE animal_requests SET status='Fulfilled' WHERE request_id=$request_id AND status='Approved'");
          $update_request = $update_request_result && mysqli_affected_rows($con) === 1;
        }
        if ($update_status && $update_request) {
          $exclude_request_clause = $request_id > 0 ? " AND request_id <> $request_id" : "";
          $close_open_result = mysqli_query(
            $con,
            "UPDATE animal_requests
             SET status='Rejected',
                 admin_note = CASE
                   WHEN admin_note IS NULL OR TRIM(admin_note) = '' THEN 'Closed automatically: animal sold.'
                   WHEN admin_note LIKE '%Closed automatically: animal sold.%' THEN admin_note
                   ELSE CONCAT(admin_note, ' | Closed automatically: animal sold.')
                 END
             WHERE animal_id='$animal_id_sql'
               AND status IN ('Pending','Approved')$exclude_request_clause"
          );
          $close_open_requests = ($close_open_result !== false);
          if ($close_open_requests) {
            $closed_requests_count = mysqli_affected_rows($con);
          }
        }
      }

      if ($insert_sale && $update_status && $update_request && $close_open_requests) {
        mysqli_commit($con);
        if ($request_id > 0) {
          $msg = "Sale saved and request marked as Fulfilled.";
          if ($closed_requests_count > 0) {
            $msg .= " Closed $closed_requests_count other open request(s) for this animal.";
          }
          redirect_with_emp_flash($msg, 'success', 'list-approved-requests');
        }
        $msg = "Manual sale recorded successfully.";
        if ($closed_requests_count > 0) {
          $msg .= " Closed $closed_requests_count open request(s) for this animal.";
        }
        redirect_with_emp_flash($msg, 'success', 'list-sale');
      }
      mysqli_rollback($con);
      if ($request_id > 0) {
        redirect_with_emp_flash("Unable to save sale from request. It may already be processed.", 'danger', 'list-approved-requests');
      }
      redirect_with_emp_flash("Unable to save sale. Animal may already be sold.", 'danger', 'list-sale');
    }
  }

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
            border-top-right-radius: 15px;
            border-bottom-right-radius: 15px;
            overflow-y: auto; /* Make sidebar scrollable */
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
            border-left: 4px solid transparent; /* Placeholder for active border */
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
            padding-left: 31px; /* (35px - 4px) */
        }

        /* --- NEW: Sidebar Headers (FIXED) --- */
        .sidebar-heading {
            padding: 10px 35px;
            font-size: 0.9rem;
            font-weight: 600;
            color: #888; /* Muted text color */
            text-transform: uppercase;
            margin-top: 10px;
        }
        
        /* Make heading non-interactive */
        .list-group-item.sidebar-heading {
            color: #888 !important;
            font-weight: 600;
            font-size: 0.9rem;
            opacity: 1;
            background-color: var(--primary-dark-green) !important; /* Fix for hover */
        }
        .list-group-item.sidebar-heading:hover {
            border-left: 4px solid transparent;
            padding-left: 35px;
        }

        /* --- NEW: Collapsible Submenu Styling --- */
        .submenu {
            padding-left: 15px; /* Indent sub-items */
            background-color: #0f251a; /* Slightly lighter than main sidebar */
        }
        .submenu .list-group-item {
            font-size: 0.95rem;
            padding: 10px 35px;
            opacity: 0.7;
        }
        .submenu .list-group-item:hover {
            opacity: 1;
        }
        
        /* --- NEW: Dropdown Toggle Icon ( + / - ) --- */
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
            transform: rotate(180deg);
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

        /* --- Stat Card Styling --- */
        .stat-card {
            background-color: var(--card-background);
            border-radius: 12px;
            padding: 25px;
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
            width: 50px; 
            height: 50px;
            border-radius: 50%;
            background-color: var(--card-icon-bg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: var(--primary-dark-green);
            margin-right: 20px;
            flex-shrink: 0;
        }
        .stat-card-info h5 {
            font-size: 1rem;
            color: #888;
            margin-bottom: 5px;
        }
        .stat-card-info h2 {
            font-size: 1.8rem;
            font-weight: 600;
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
        .table-striped tbody tr:nth-of-type(odd) {
            background-color: rgba(0,0,0,0.02);
        }
        .table-hover tbody tr:hover {
            background-color: var(--card-background);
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
          <a class="list-group-item list-group-item-action active" id="list-dash-list" href="#list-dash" role="tab" aria-controls="home" data-toggle="list">Dashboard</a>
          
          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#view-data-submenu" role="button" aria-expanded="false" aria-controls="view-data-submenu">View Data</a>
          <div class="collapse" id="view-data-submenu">
              <div class="list-group submenu">
                  <a class="list-group-item list-group-item-action" href="#list-animal" id="list-animal-list" role="tab" data-toggle="list" aria-controls="home">Animals</a>
                  <a class="list-group-item list-group-item-action" href="#list-med" id="list-med-list" role="tab" data-toggle="list" aria-controls="home">Medicine</a>
              </div>
          </div>
          
          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#add-record-submenu" role="button" aria-expanded="false" aria-controls="add-record-submenu">Add New Record</a>
          <div class="collapse" id="add-record-submenu">
              <div class="list-group submenu">
                  <a class="list-group-item list-group-item-action" href="#list-settings" id="list-padoc-list"  role="tab" data-toggle="list" aria-controls="home">Add Animal</a>
                  <a class="list-group-item list-group-item-action" href="#list-settings2" id="list-madoc-list"  role="tab" data-toggle="list" aria-controls="home">Add Medicine</a>
                  <a class="list-group-item list-group-item-action" href="#list-health" id="list-health-list"  role="tab" data-toggle="list" aria-controls="home">Add Health Record</a>
                  <a class="list-group-item list-group-item-action" href="#list-breeding" id="list-breeding-list"  role="tab" data-toggle="list" aria-controls="home">Add Breeding Record</a>
                  <a class="list-group-item list-group-item-action" href="#list-feeding" id="list-feeding-list"  role="tab" data-toggle="list" aria-controls="home">Add Feed Record</a>
                  <a class="list-group-item list-group-item-action" href="#list-sale" id="list-sale-list"  role="tab" data-toggle="list" aria-controls="home">Record Manual Sale</a>
                  <a class="list-group-item list-group-item-action" href="#list-approved-requests" id="list-approved-requests-list" role="tab" data-toggle="list" aria-controls="home">Approved Client Requests</a>
              </div>
          </div>

          <a class="list-group-item list-group-item-action sidebar-toggle" data-toggle="collapse" href="#admin-submenu" role="button" aria-expanded="false" aria-controls="admin-submenu">Administration</a>
          <div class="collapse" id="admin-submenu">
              <div class="list-group submenu">
                  <a class="list-group-item list-group-item-action" href="#list-settings1" id="list-pddoc-list"  role="tab" data-toggle="list" aria-controls="home">Delete Animal</a>
                  <a class="list-group-item list-group-item-action" href="#list-settings3" id="list-mddoc-list"  role="tab" data-toggle="list" aria-controls="home">Delete Medicine</a>
              </div>
          </div>
          
          <a class="list-group-item list-group-item-action" href="logout1.php">Logout</a>
        </div><br>
    </div>
    
    <div class="main-content">
        <h3 style = "padding-bottom: 20px;font-family: 'Poppins', sans-serif;"> Welcome &nbsp<?php echo htmlspecialchars($emp); ?>  </h3>
        <?php if ($emp_flash_msg !== '') { ?>
          <div id="emp-flash-alert" class="alert alert-<?php echo htmlspecialchars($emp_flash_type); ?> alert-dismissible fade show" role="alert">
            <?php echo htmlspecialchars($emp_flash_msg); ?>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
        <?php } ?>
        
        <div class="tab-content" id="nav-tabContent">
        
          <div class="tab-pane fade show active" id="list-dash" role="tabpanel" aria-labelledby="list-dash-list">
            <h4 style="margin-bottom: 15px;">Dashboard Overview</h4>
            
            <div class="row">

              <div class="col-md-4">
                <a href="#list-settings" onclick="clickDiv('#list-padoc-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-plus"></i></div>
                    <div class="stat-card-info">
                        <h5>New Animal</h5>
                        <h2>Add Animal</h2>
                    </div>
                </div>
                </a>
              </div>
              
              <div class="col-md-4">
                <a href="#list-health" onclick="clickDiv('#list-health-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-heartbeat"></i></div>
                    <div class="stat-card-info">
                        <h5>New Record</h5>
                        <h2>Add Health Record</h2>
                    </div>
                </div>
                </a>
              </div>

              <div class="col-md-4">
                <a href="#list-breeding" onclick="clickDiv('#list-breeding-list')" style="text-decoration:none;">
                <div class="stat-card">
                    <div class="stat-card-icon"><i class="fa fa-venus-mars"></i></div>
                    <div class="stat-card-info">
                        <h5>New Record</h5>
                        <h2>Add Breeding Record</h2>
                    </div>
                </div>
                </a>
              </div>

            </div> <div class="row">
                <div class="col-md-4">
                    <a href="#list-feeding" onclick="clickDiv('#list-feeding-list')" style="text-decoration:none;">
                    <div class="stat-card">
                        <div class="stat-card-icon"><i class="fa fa-cutlery"></i></div>
                        <div class="stat-card-info">
                            <h5>New Record</h5>
                            <h2>Add Feed Record</h2>
                        </div>
                    </div>
                    </a>
                </div>

                <div class="col-md-4">
                    <a href="#list-settings2" onclick="clickDiv('#list-madoc-list')" style="text-decoration:none;">
                    <div class="stat-card">
                        <div class="stat-card-icon"><i class="fa fa-medkit"></i></div>
                        <div class="stat-card-info">
                            <h5>New Medicine</h5>
                            <h2>Add Medicine</h2>
                        </div>
                    </div>
                    </a>
                </div>
                
                <div class="col-md-4">
                    <a href="#list-sale" onclick="clickDiv('#list-sale-list')" style="text-decoration:none;">
                    <div class="stat-card">
                        <div class="stat-card-icon"><i class="fa fa-money"></i></div>
                        <div class="stat-card-info">
                            <h5>New Sale</h5>
                            <h2>Record Manual Sale</h2>
                        </div>
                    </div>
                    </a>
                </div>
                
            </div> <div class="row" style="margin-top: 20px;">
                <div class="col-md-12">
                    <h4>Recent Health Activity</h4>
                    <table class="table table-hover table-striped">
                        <thead>
                          <tr>
                            <th scope="col">Animal ID</th>
                            <th scope="col">Event Date</th>
                            <th scope="col">Event Type</th>
                            <th scope="col">Medicine ID</th>
                            <th scope="col">Notes</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php 
                            if(mysqli_num_rows($recent_health_result) == 0) {
                                echo '<tr><td colspan="5">No recent activity found.</td></tr>';
                            } else {
                                while ($row = mysqli_fetch_array($recent_health_result)){
                          ?>
                                  <tr>
                                    <td><?php echo lms_h($row['animal_id']);?></td>
                                    <td><?php echo lms_h($row['event_date']);?></td>
                                    <td><?php echo lms_h($row['event_type']);?></td>
                                    <td><?php echo lms_h($row['med_id']);?></td>
                                    <td><?php echo lms_h($row['notes']);?></td>
                                  </tr>
                          <?php } } ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
          </div>
    
          <div class="tab-pane fade" id="list-animal" role="tabpanel" aria-labelledby="list-animal-list">
            <form class="form-group" method="get" action="emp-panel.php#list-animal" style="margin-bottom: 15px;">
              <div class="row">
                <div class="col-md-4"><input type="text" name="animal_term" class="form-control" placeholder="Search by animal ID or breed" value="<?php echo htmlspecialchars($animal_term); ?>"></div>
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
                <div class="col-md-2"><input type="text" name="animal_county" class="form-control" placeholder="County" value="<?php echo htmlspecialchars($animal_county); ?>"></div>
                <div class="col-md-2"><input type="submit" class="btn btn-primary btn-block" value="Filter"></div>
              </div>
            </form>
              <table class="table table-hover table-striped">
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
                      </tr>
                    <?php } ?>
                </tbody>
              </table>
            <br>
          </div>

          <div class="tab-pane fade" id="list-med" role="tabpanel" aria-labelledby="list-med-list">
            <table class="table table-hover table-striped">
                <thead>
                  <tr>
                    <th scope="col">Medicine ID</th>
                    <th scope="col">Medicine Name</th>
                    <th scope="small">Medicine Type</th>
                    <th scope="col">Medicine Cost</th>
                    <th scope="col">Medicine Description</th>
                  </tr>
                </thead>
                <tbody>
                  <?php 
                    $query = "select * from medicines;";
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
                    <?php }
                    ?>
                </tbody>
              </table>
          </div>

          <div class="tab-pane fade" id="list-settings" role="tabpanel" aria-labelledby="list-settings-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Animal ID:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="animal_id" placeholder="e.g., A001 (Must be unique)" required></div><br><br>
                      
                      <div class="col-md-4"><label>Notes:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="notes" placeholder="e.g., New purchase from Farm X" required></div><br><br>
                      <div class="col-md-4"><label>Breed:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="breed" placeholder="e.g., Friesian" required></div><br><br>

                      <div class="col-md-4"><label>Purpose:</label></div>
                      <div class="col-md-8">
                        <select name="purpose" class="form-control" required>
                            <option value="">-- Select Purpose --</option>
                            <option value="Dairy">Dairy</option>
                            <option value="Breeding">Breeding</option>
                            <option value="Beef">Beef</option>
                        </select>
                      </div><br><br>

                      <div class="col-md-4"><label>Origin County:</label></div>
                      <div class="col-md-8"><input type="text" class="form-control" name="origin_county" placeholder="e.g., Kiambu" onkeydown="return alphaOnly(event);" required></div><br><br>
                      
                      <div class="col-md-4"><label>Gender:</label></div>
                      <div class="col-md-8">
                        <select name="gender" class="form-control" required>
                            <option value="">-- Select Gender --</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                        </select>
                      </div><br><br>
                      
                      <div class="col-md-4"><label>Date of Birth (Max Today):</label></div>
                      <div class="col-md-8"><input type="date"  class="form-control" name="date_of_birth" max="<?php echo $today_date; ?>" required></div><br><br>

                      <div class="col-md-4"><label>Acquisition Date (Max Today):</label></div>
                      <div class="col-md-8"><input type="date" class="form-control" name="acquisition_date" max="<?php echo $today_date; ?>" required></div><br><br>
                      
                      <div class="col-md-4"><label>Status:</label></div>
                      <div class="col-md-8">
                        <select name="status" class="form-control" required>
                            <option value="Active">Active</option>
                            <option value="Sold">Sold</option>
                            <option value="Deceased">Deceased</option>
                        </select>
                      </div><br><br>
                    </div>
              <input type="submit" name="psub" value="Remove animal" class="btn btn-primary">
            </form>
          </div>
          <input type="submit" name="psub" value="Add animal" class="btn btn-primary">
            </form>
          </div>

          <div class="tab-pane fade" id="list-settings1" role="tabpanel" aria-labelledby="list-settings1-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Animal ID:</label></div>
                      <div class="col-md-8">
                        <select name="animal_id" class="form-control" required>
                            <option value="">-- Select Animal to Delete --</option>
                            <?php echo $animal_options; ?>
                        </select>
                      </div><br><br>
                    </div>
              <input type="submit" name="psub1" value="Delete Animal" class="btn btn-primary" onclick="return confirm('Do you really want to delete this animal?')">
            </form>
          </div>

          <div class="tab-pane fade" id="list-settings2" role="tabpanel" aria-labelledby="list-settings2-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                       <div class="col-md-4"><label>Medicine ID:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="mid" placeholder="e.g., M001" required></div><br><br>
                      <div class="col-md-4"><label>Medicine Name:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="mname" placeholder="e.g., Penicillin" required></div><br><br>
                      <div class="col-md-4"><label>Medicine Type:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="mtype" placeholder="e.g., Antibiotic" required></div><br><br>
                      <div class="col-md-4"><label>Medicine Cost:</label></div>
                      <div class="col-md-8"><input type="number" step="0.01" min="0" class="form-control" name="mcost" placeholder="e.g., 1500.00" inputmode="decimal" required></div><br><br>
                      <div class="col-md-4"><label>Medicine description:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="mdesc" placeholder="e.g., 100ml bottle" required></div><br><br>
                    </div>
              <input type="submit" name="msub" value="Add Medicine" class="btn btn-primary">
            </form>
          </div>

          <div class="tab-pane fade" id="list-settings3" role="tabpanel" aria-labelledby="list-settings3-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Medicine ID:</label></div>
                      <div class="col-md-8">
                        <select name="mid" class="form-control" required>
                            <option value="">-- Select Medicine to Delete --</option>
                            <?php echo $medicine_options; ?>
                        </select>
                      </div><br><br>
                    </div>
              <input type="submit" name="msub1" value="Delete Medicine" class="btn btn-primary" onclick="return confirm('Do you really want to delete?')">
            </form>
          </div>
          
          <div class="tab-pane fade" id="list-health" role="tabpanel" aria-labelledby="list-health-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Animal ID:</label></div>
                      <div class="col-md-8">
                        <select name="animal_id" class="form-control" required>
                            <option value="">-- Select Animal --</option>
                            <?php echo $active_animal_options; // Use ACTIVE animals ?>
                        </select>
                      </div><br><br>
                      
                      <div class="col-md-4"><label>Event Date (Today or Past):</label></div>
                      <div class="col-md-8"><input type="date"  class="form-control" name="event_date" max="<?php echo $today_date; ?>" required></div><br><br>
                      
                      <div class="col-md-4"><label>Event Type:</label></div>
                      <div class="col-md-8">
                        <select name="event_type" class="form-control" required>
                            <option value="">-- Select Type --</option>
                            <option value="Vaccination">Vaccination</option>
                            <option value="Deworming">Deworming</option>
                            <option value="Illness">Illness</option>
                            <option value="Injury">Injury</option>
                            <option value="Check-up">Check-up</option>
                        </select>
                      </div><br><br>

                      <div class="col-md-4"><label>Medicine (if any):</label></div>
                      <div class="col-md-8">
                        <select name="med_id" class="form-control">
                            <option value="">-- Select Medicine (if used) --</option>
                            <?php echo $medicine_options; ?>
                        </select>
                      </div><br><br>

                      <div class="col-md-4"><label>Notes:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="notes" placeholder="e.g., Administered 10cc" required></div><br><br>
                    </div>
              <input type="submit" name="health_submit" value="Add Health Record" class="btn btn-primary">
            </form>
          </div>

          <div class="tab-pane fade" id="list-breeding" role="tabpanel" aria-labelledby="list-breeding-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Animal ID (Dam/Mother):</label></div>
                      <div class="col-md-8">
                        <select name="animal_id" class="form-control" required>
                            <option value="">-- Select Animal --</option>
                            <?php echo $active_animal_options; // Use ACTIVE animals ?>
                        </select>
                      </div><br><br>
                      
                      <div class="col-md-4"><label>Sire ID (Father):</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="sire_id" placeholder="e.g., S001 or 'N/A'"></div><br><br>

                      <div class="col-md-4"><label>Event Date (Today or Past):</label></div>
                      <div class="col-md-8"><input type="date"  class="form-control" name="event_date" max="<?php echo $today_date; ?>" required></div><br><br>
                      
                      <div class="col-md-4"><label>Event Type:</label></div>
                      <div class="col-md-8">
                        <select name="event_type" class="form-control" required>
                            <option value="">-- Select Type --</option>
                            <option value="Artificial Insemination">Artificial Insemination</option>
                            <option value="Natural Mating">Natural Mating</option>
                            <option value="Pregnancy Check - Positive">Pregnancy Check - Positive</option>
                            <option value="Pregnancy Check - Negative">Pregnancy Check - Negative</option>
                            <option value="Birth">Birth</option>
                        </select>
                      </div><br><br>

                      <div class="col-md-4"><label>Notes:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="notes" placeholder="e.g., Successful AI"></div><br><br>
                    </div>
              <input type="submit" name="breeding_submit" value="Add Breeding Record" class="btn btn-primary">
            </form>
          </div>
          
          <div class="tab-pane fade" id="list-feeding" role="tabpanel" aria-labelledby="list-feeding-list">
            <form class="form-group" method="post" action="emp-panel.php">
              <div class="row">
                      <div class="col-md-4"><label>Animal ID:</label></div>
                      <div class="col-md-8">
                        <select name="animal_id" class="form-control" required>
                            <option value="">-- Select Animal --</option>
                            <?php echo $active_animal_options; // Use ACTIVE animals ?>
                        </select>
                      </div><br><br>
                      
                      <div class="col-md-4"><label>Feed Date (Today or Past):</label></div>
                      <div class="col-md-8"><input type="date"  class="form-control" name="feed_date" max="<?php echo $today_date; ?>" required></div><br><br>

                      <div class="col-md-4"><label>Feed Type:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="feed_type" placeholder="e.g., Hay, Grain, Silage" required></div><br><br>

                      <div class="col-md-4"><label>Quantity (in KG):</label></div>
                      <div class="col-md-8"><input type="number" step="0.1" min="0.1" class="form-control" name="quantity_kg" placeholder="e.g., 50.5" required></div><br><br>

                      <div class="col-md-4"><label>Unit Cost (Per KG):</label></div>
                      <div class="col-md-8"><input type="number" step="0.01" min="0" class="form-control" name="unit_cost" placeholder="e.g., 10.00" required></div><br><br>

                      <div class="col-md-4"><label>Notes:</label></div>
                      <div class="col-md-8"><input type="text"  class="form-control" name="notes" placeholder="e.g., Morning feeding"></div><br><br>
                    </div>
              <input type="submit" name="feeding_submit" value="Add Feed Record" class="btn btn-primary">
            </form>
          </div>
          
          <div class="tab-pane fade" id="list-approved-requests" role="tabpanel" aria-labelledby="list-approved-requests-list">
            <h4 style="margin-bottom: 15px;">Approved Client Requests</h4>
            <table class="table table-hover table-striped">
              <thead>
                <tr>
                  <th scope="col">Request ID</th>
                  <th scope="col">Animal ID</th>
                  <th scope="col">Client</th>
                  <th scope="col">Client Contact</th>
                  <th scope="col">Preferred Contact</th>
                  <th scope="col">Type</th>
                  <th scope="col">Message</th>
                  <th scope="col">Submitted At</th>
                  <th scope="col">Animal Status</th>
                  <th scope="col">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php
                  if (!$approved_requests_result || mysqli_num_rows($approved_requests_result) === 0) {
                    echo "<tr><td colspan='10'>No approved client requests waiting for fulfillment.</td></tr>";
                  } else {
                    while ($req = mysqli_fetch_assoc($approved_requests_result)) {
                      $client_name = trim(($req['fname'] ?? '') . ' ' . ($req['lname'] ?? ''));
                      if ($client_name === '') {
                        $client_name = 'N/A';
                      }
                      $animal_status = trim($req['animal_status'] ?? 'Unknown');
                      $is_active_animal = ($animal_status === 'Active');
                ?>
                <tr>
                  <td><?php echo (int)$req['request_id']; ?></td>
                  <td><?php echo htmlspecialchars($req['animal_id'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($client_name); ?></td>
                  <td><?php echo htmlspecialchars(($req['email'] ?? '') . ' / ' . ($req['contact'] ?? '')); ?></td>
                  <td><?php echo htmlspecialchars($req['preferred_contact'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($req['request_type'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($req['message'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($req['created_at'] ?? ''); ?></td>
                  <td><?php echo htmlspecialchars($animal_status); ?></td>
                  <td>
                    <?php if ($is_active_animal) { ?>
                      <a href="emp-panel.php?request_id=<?php echo (int)$req['request_id']; ?>#list-sale" class="btn btn-primary btn-sm">Convert to Sale</a>
                    <?php } else { ?>
                      <span class="text-muted">Animal not active</span>
                    <?php } ?>
                  </td>
                </tr>
                <?php
                    }
                  }
                ?>
              </tbody>
            </table>
          </div>

          <div class="tab-pane fade" id="list-sale" role="tabpanel" aria-labelledby="list-sale-list">
              <h4 style="margin-bottom: 15px;"><?php echo $prefill_sale_request_id > 0 ? 'Convert Approved Request to Sale' : 'Record Manual Sale'; ?></h4>
              <?php if ($prefill_sale_warning !== '') { ?>
                <div class="alert alert-warning" role="alert">
                  <?php echo htmlspecialchars($prefill_sale_warning); ?>
                </div>
              <?php } ?>
              <?php if ($prefill_sale_request_id > 0) { ?>
                <div class="alert alert-info" role="alert">
                  Preparing sale for approved request #<?php echo (int)$prefill_sale_request_id; ?>.
                  Saving this sale will mark the request as <strong>Fulfilled</strong>.
                </div>
              <?php } else { ?>
                <div class="alert alert-secondary" role="alert">
                  Use this form for direct or offline sales that did not start from a client portal request.
                </div>
              <?php } ?>
              <form class="form-group" method="post" action="emp-panel.php">
                <input type="hidden" name="request_id" value="<?php echo (int)$prefill_sale_request_id; ?>">
                <div class="row">
                        <div class="col-md-4"><label>Animal ID Sold:</label></div>
                        <div class="col-md-8">
                            <select name="animal_id" class="form-control" required>
                                <option value="">-- Select Animal --</option>
                                <?php echo $active_animal_options_for_sale; ?>
                            </select>
                        </div><br><br>
                        
                        <div class="col-md-4"><label>Sale Date (Today or Past):</label></div>
                        <div class="col-md-8"><input type="date"  class="form-control" name="sale_date" max="<?php echo $today_date; ?>" required></div><br><br>

                        <div class="col-md-4"><label>Sale Price:</label></div>
                        <div class="col-md-8"><input type="number" step="0.01" min="0.01" class="form-control" name="sale_price" placeholder="e.g., 1200.50" required></div><br><br>

                        <div class="col-md-4"><label>Buyer Name:</label></div>
                        <div class="col-md-8"><input type="text" class="form-control" name="buyer_name" placeholder="e.g., John Doe" value="<?php echo htmlspecialchars($prefill_sale_buyer_name); ?>" required></div><br><br>

                        <div class="col-md-4"><label>Buyer Phone:</label></div>
                        <div class="col-md-8"><input type="tel" class="form-control" name="buyer_phone" placeholder="e.g., 0712345678" minlength="10" maxlength="15" pattern="[0-9]{10,15}" inputmode="numeric" value="<?php echo htmlspecialchars($prefill_sale_buyer_phone); ?>" required></div><br><br>

                        <div class="col-md-4"><label>Notes:</label></div>
                        <div class="col-md-8"><input type="text"  class="form-control" name="notes" placeholder="e.g., Sold at market" value="<?php echo htmlspecialchars($prefill_sale_notes); ?>"></div><br><br>
                      </div>
                <input type="submit" name="sale_submit" value="<?php echo $prefill_sale_request_id > 0 ? 'Convert to Sale' : 'Record Manual Sale'; ?>" class="btn btn-primary">
              </form>
          </div>

      </div>
    </div>

    
    <script src="https://code.jquery.com/jquery-3.2.1.slim.min.js" integrity="sha384-KJ3o2DKtIkvYIK3UENzmM7KCkRr/rE9/Qpg6aAZGJwFDMVNA/GpGFF93hXpG5KkN" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.11.0/umd/popper.min.js" integrity="sha384-b/U6ypiBEHpOf/4+1nzFpr53nxSS+GLCkfwBdFNTxtclqqenISfwAzpKaMNFNmj4" crossorigin="anonymous"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/js/bootstrap.min.js" integrity="sha384-h0AbiXch4ZDo7tp9hKZ4TsHbi047NrKGLO3SEJAg45jXxnGIfYzk4Si90RDIqNm1" crossorigin="anonymous"></script>
   <script src="https://cdnjs.cloudflare.com/ajax/libs/limonte-sweetalert2/6.10.1/sweetalert2.all.min.js"></script>
   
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

        const $collapse = $link.closest('.collapse');
        if ($collapse.length) {
          $collapse.collapse('show');
        }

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
        const $flashAlert = $('#emp-flash-alert');
        if ($flashAlert.length) {
          setTimeout(function() {
            $flashAlert.alert('close');
          }, 3500);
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
