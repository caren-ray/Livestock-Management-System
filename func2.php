<?php
session_start();
require_once __DIR__ . '/db.php';
if(isset($_POST['usersub1'])){
	$fname=trim($_POST['fname'] ?? '');
  $lname=trim($_POST['lname'] ?? '');
  $gender=trim($_POST['gender'] ?? '');
  $email=trim($_POST['email'] ?? '');
  $contact=trim($_POST['contact'] ?? '');
  $county=trim($_POST['county'] ?? '');
	$password=$_POST['password'] ?? '';
  $cpassword=$_POST['cpassword'] ?? '';

  if ($password !== $cpassword) {
    echo("<script>alert('Passwords do not match. Please try again.');
          window.location.href = 'index.php';</script>");
    exit;
  }

  if (!preg_match('/^\d{10}$/', $contact)) {
    echo("<script>alert('Please provide a valid 10-digit phone number.');
          window.location.href = 'index.php';</script>");
    exit;
  }

  if ($fname === '' || $lname === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    echo("<script>alert('Please provide valid registration details.');
          window.location.href = 'index.php';</script>");
    exit;
  }
  if ($county === '' || !preg_match('/^[A-Za-z ]{2,50}$/', $county)) {
    echo("<script>alert('Please provide a valid county name.');
          window.location.href = 'index.php';</script>");
    exit;
  }

  $check_stmt = mysqli_prepare($con, "SELECT pid FROM userreg WHERE email = ? LIMIT 1");
  if (!$check_stmt) {
    echo("<script>alert('Unable to validate email right now. Please try again.');
          window.location.href = 'index.php';</script>");
    exit;
  }
  mysqli_stmt_bind_param($check_stmt, "s", $email);
  mysqli_stmt_execute($check_stmt);
  mysqli_stmt_store_result($check_stmt);
  $email_exists = mysqli_stmt_num_rows($check_stmt) > 0;
  mysqli_stmt_close($check_stmt);

  if ($email_exists) {
    echo("<script>alert('That email is already registered. Please login or use a different email.');
          window.location.href = 'index.php';</script>");
    exit;
  }

  $password_hash = lms_password_hash_value($password);
  $insert_stmt = mysqli_prepare($con, "INSERT INTO userreg(fname,lname,gender,email,contact,county,password,cpassword) VALUES (?,?,?,?,?,?,?,?)");
  if (!$insert_stmt) {
    echo("<script>alert('Unable to create account right now. Please try again.');
          window.location.href = 'index.php';</script>");
    exit;
  }
  mysqli_stmt_bind_param($insert_stmt, "ssssssss", $fname, $lname, $gender, $email, $contact, $county, $password_hash, $password_hash);
  $result = mysqli_stmt_execute($insert_stmt);
  $new_pid = (int)mysqli_insert_id($con);
  mysqli_stmt_close($insert_stmt);

  if($result){
    unset($_SESSION['eid'], $_SESSION['empname'], $_SESSION['admin_username']);
    session_regenerate_id(true);
    $_SESSION['pid'] = $new_pid;
    $_SESSION['username'] = $fname . " " . $lname;
    $_SESSION['fname'] = $fname;
    $_SESSION['lname'] = $lname;
    $_SESSION['gender'] = $gender;
    $_SESSION['contact'] = $contact;
    $_SESSION['county'] = $county;
    $_SESSION['email'] = $email;
    $_SESSION['user_role'] = 'user';
    header("Location:user-panel.php");
    exit;
  }

  echo("<script>alert('Registration failed. Please try again.');
        window.location.href = 'index.php';</script>");
  exit;
}

?>
