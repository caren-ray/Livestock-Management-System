<?php
if (defined('LMS_DB_BOOTSTRAPPED')) {
  return;
}
define('LMS_DB_BOOTSTRAPPED', true);

$lms_db_host = getenv('LMS_DB_HOST') ?: 'localhost';
$lms_db_user = getenv('LMS_DB_USER') ?: 'root';
$lms_db_pass = getenv('LMS_DB_PASS');
if ($lms_db_pass === false) {
  $lms_db_pass = '';
}
$lms_db_name = getenv('LMS_DB_NAME') ?: 'fms';

$con = mysqli_connect($lms_db_host, $lms_db_user, $lms_db_pass, $lms_db_name);
if (!$con) {
  die("Database connection failed.");
}
mysqli_set_charset($con, "utf8mb4");

function lms_password_is_hash($stored_password) {
  if (!is_string($stored_password) || $stored_password === '') {
    return false;
  }

  $info = password_get_info($stored_password);
  return !empty($info['algo']);
}

function lms_password_hash_value($plain_password) {
  return password_hash($plain_password, PASSWORD_DEFAULT);
}

function lms_password_verify_value($plain_password, $stored_password) {
  if (!is_string($stored_password) || $stored_password === '') {
    return false;
  }

  if (lms_password_is_hash($stored_password)) {
    return password_verify($plain_password, $stored_password);
  }

  return hash_equals($stored_password, $plain_password);
}

function lms_password_needs_refresh($stored_password) {
  return lms_password_is_hash($stored_password) && password_needs_rehash($stored_password, PASSWORD_DEFAULT);
}

function lms_update_password_record($con, $sql, $types, ...$params) {
  $stmt = mysqli_prepare($con, $sql);
  if (!$stmt) {
    return false;
  }

  mysqli_stmt_bind_param($stmt, $types, ...$params);
  $ok = mysqli_stmt_execute($stmt);
  mysqli_stmt_close($stmt);
  return $ok;
}

function lms_format_currency($amount, $decimals = 2) {
  return 'KSh ' . number_format((float)$amount, (int)$decimals);
}

function lms_maybe_upgrade_user_password($con, $pid, $stored_password, $plain_password) {
  if (!lms_password_verify_value($plain_password, $stored_password)) {
    return false;
  }

  if (!lms_password_is_hash($stored_password) || lms_password_needs_refresh($stored_password)) {
    $new_hash = lms_password_hash_value($plain_password);
    lms_update_password_record(
      $con,
      "UPDATE userreg SET password = ?, cpassword = ? WHERE pid = ?",
      "ssi",
      $new_hash,
      $new_hash,
      $pid
    );
  }

  return true;
}

function lms_maybe_upgrade_employee_password($con, $eid, $stored_password, $plain_password) {
  if (!lms_password_verify_value($plain_password, $stored_password)) {
    return false;
  }

  if (!lms_password_is_hash($stored_password) || lms_password_needs_refresh($stored_password)) {
    $new_hash = lms_password_hash_value($plain_password);
    lms_update_password_record(
      $con,
      "UPDATE emptb SET password = ? WHERE eid = ?",
      "si",
      $new_hash,
      $eid
    );
  }

  return true;
}

function lms_maybe_upgrade_admin_password($con, $username, $stored_password, $plain_password) {
  if (!lms_password_verify_value($plain_password, $stored_password)) {
    return false;
  }

  if (!lms_password_is_hash($stored_password) || lms_password_needs_refresh($stored_password)) {
    $new_hash = lms_password_hash_value($plain_password);
    lms_update_password_record(
      $con,
      "UPDATE admintb SET password = ? WHERE username = ? LIMIT 1",
      "ss",
      $new_hash,
      $username
    );
  }

  return true;
}

function lms_get_column_length($con, $table_name, $column_name) {
  $stmt = mysqli_prepare(
    $con,
    "SELECT CHARACTER_MAXIMUM_LENGTH
     FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?
     LIMIT 1"
  );
  if (!$stmt) {
    return 0;
  }

  mysqli_stmt_bind_param($stmt, "ss", $table_name, $column_name);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  $row = $result ? mysqli_fetch_row($result) : null;
  mysqli_stmt_close($stmt);

  return isset($row[0]) ? (int)$row[0] : 0;
}

function lms_column_exists($con, $table_name, $column_name) {
  $stmt = mysqli_prepare(
    $con,
    "SELECT 1
     FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = ?
       AND COLUMN_NAME = ?
     LIMIT 1"
  );
  if (!$stmt) {
    return false;
  }

  mysqli_stmt_bind_param($stmt, "ss", $table_name, $column_name);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  $exists = $result && mysqli_num_rows($result) > 0;
  mysqli_stmt_close($stmt);

  return $exists;
}

function lms_ensure_password_columns($con) {
  static $done = false;
  if ($done) {
    return;
  }
  $done = true;

  $targets = [
    ['admintb', 'password'],
    ['emptb', 'password'],
    ['userreg', 'password'],
    ['userreg', 'cpassword'],
  ];

  foreach ($targets as $target) {
    $table_name = $target[0];
    $column_name = $target[1];
    $current_length = lms_get_column_length($con, $table_name, $column_name);
    if ($current_length > 0 && $current_length < 255) {
      mysqli_query($con, "ALTER TABLE `$table_name` MODIFY `$column_name` VARCHAR(255) NOT NULL");
    }
  }
}

function lms_ensure_domain_columns($con) {
  static $done = false;
  if ($done) {
    return;
  }
  $done = true;

  $targets = [
    ['emptb', 'role', "ALTER TABLE `emptb` ADD COLUMN `role` VARCHAR(80) NOT NULL DEFAULT '' AFTER `phone`"],
    ['userreg', 'county', "ALTER TABLE `userreg` ADD COLUMN `county` VARCHAR(50) NOT NULL DEFAULT '' AFTER `contact`"],
    ['animals', 'purpose', "ALTER TABLE `animals` ADD COLUMN `purpose` VARCHAR(20) DEFAULT NULL AFTER `breed`"],
    ['animals', 'origin_county', "ALTER TABLE `animals` ADD COLUMN `origin_county` VARCHAR(50) DEFAULT NULL AFTER `purpose`"],
    ['animals', 'acquisition_date', "ALTER TABLE `animals` ADD COLUMN `acquisition_date` DATE DEFAULT NULL AFTER `date_of_birth`"],
    ['sales_records', 'buyer_phone', "ALTER TABLE `sales_records` ADD COLUMN `buyer_phone` VARCHAR(15) DEFAULT NULL AFTER `buyer_name`"],
  ];

  foreach ($targets as $target) {
    $table_name = $target[0];
    $column_name = $target[1];
    $sql = $target[2];
    if (!lms_column_exists($con, $table_name, $column_name)) {
      mysqli_query($con, $sql);
    }
  }
}

lms_ensure_password_columns($con);
lms_ensure_domain_columns($con);
