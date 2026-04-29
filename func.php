<?php
session_start();
require_once __DIR__ . '/db.php';
if(isset($_POST['usersub'])){
	$email=trim($_POST['email'] ?? '');
	$password=$_POST['password2'] ?? '';

  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    echo("<script>alert('Invalid Username or Password. Try Again!');
          window.location.href = 'index.php';</script>");
    exit;
  }

  $stmt = mysqli_prepare($con, "SELECT pid, fname, lname, email, contact, password FROM userreg WHERE email=? LIMIT 1");
  mysqli_stmt_bind_param($stmt, "s", $email);
  mysqli_stmt_execute($stmt);
  $result = mysqli_stmt_get_result($stmt);
  $row = $result ? mysqli_fetch_assoc($result) : null;
  mysqli_stmt_close($stmt);

	if($row && lms_maybe_upgrade_user_password($con, (int)$row['pid'], $row['password'] ?? '', $password))
	{
    unset($_SESSION['eid'], $_SESSION['empname'], $_SESSION['admin_username']);
    session_regenerate_id(true);
    $_SESSION['pid'] = (int)$row['pid'];
    $_SESSION['username'] = $row['fname']." ".$row['lname'];
    $_SESSION['fname'] = $row['fname'];
    $_SESSION['lname'] = $row['lname'];
    $_SESSION['email'] = $row['email'];
    $_SESSION['contact'] = $row['contact'];
    $_SESSION['user_role'] = 'user';
		header("Location:user-panel.php");
    exit;
	}
  echo("<script>alert('Invalid Username or Password. Try Again!');
        window.location.href = 'index.php';</script>");
  exit;
}

?>
