<?php
session_start();

function current_lms_role() {
  $session_role = $_SESSION['user_role'] ?? '';

  if (($session_role === 'admin' && !empty($_SESSION['admin_username'])) || (!empty($_SESSION['username']) && empty($_SESSION['pid']) && empty($_SESSION['eid']))) {
    if (empty($_SESSION['admin_username']) && !empty($_SESSION['username'])) {
      $_SESSION['admin_username'] = $_SESSION['username'];
    }
    $_SESSION['user_role'] = 'admin';
    return 'admin';
  }

  if (($session_role === 'employee' && !empty($_SESSION['eid']) && !empty($_SESSION['empname'])) || (!empty($_SESSION['eid']) && !empty($_SESSION['empname']))) {
    $_SESSION['user_role'] = 'employee';
    return 'employee';
  }

  if (($session_role === 'user' && !empty($_SESSION['pid'])) || (!empty($_SESSION['pid']) && !empty($_SESSION['username']))) {
    $_SESSION['user_role'] = 'user';
    return 'user';
  }

  return '';
}

function require_report_roles(array $allowed_roles) {
  $role = current_lms_role();
  if ($role === '' || !in_array($role, $allowed_roles, true)) {
    header("Location:index.php");
    exit;
  }
}

