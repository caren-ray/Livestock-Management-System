<?php
session_start();
require_once __DIR__ . '/db.php';
if(isset($_POST['adsub'])){
	$username=trim($_POST['username1'] ?? '');
	$password=$_POST['password2'] ?? '';

  if ($username === '' || $password === '') {
    echo("<script>alert('Invalid Username or Password. Try Again!');
          window.location.href = 'index.php';</script>");
    exit;
  }

  $stmt = mysqli_prepare($con, "SELECT username, password FROM admintb WHERE username = ? LIMIT 1");
  mysqli_stmt_bind_param($stmt, "s", $username);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  $row = $result ? mysqli_fetch_assoc($result) : null;
  mysqli_stmt_close($stmt);

	if($row && lms_maybe_upgrade_admin_password($con, $row['username'], $row['password'] ?? '', $password))
	{
    unset($_SESSION['pid'], $_SESSION['fname'], $_SESSION['lname'], $_SESSION['email'], $_SESSION['contact'], $_SESSION['eid'], $_SESSION['empname']);
    session_regenerate_id(true);
    // Keep legacy key for compatibility, but enforce role-based auth everywhere.
		$_SESSION['username']=$row['username'];
    $_SESSION['admin_username']=$row['username'];
    $_SESSION['user_role']='admin';
		header("Location:admin-panel1.php");
    exit;
	}
	// header("Location:error2.php");
	echo("<script>alert('Invalid Username or Password. Try Again!');
	      window.location.href = 'index.php';</script>");
  exit;
}
