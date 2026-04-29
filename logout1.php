<?php
session_start();
session_destroy();
?>
<!DOCTYPE html>
<html lang="en">
  <head>
    <title>Livestock Management - Logged Out</title>
	<link rel="icon" type="image/x-icon" href="favicon.ico"/>
    <link rel="stylesheet" href="brand.css">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css?family=IBM+Plex+Sans&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/css/bootstrap.min.css" integrity="sha384-/Y6pD6FV/Vv2HJnA6t+vslU6fwYXjCFtcEpHbNJ0lyAFsXTsjBbfaDjzALeQsN6M" crossorigin="anonymous">

    <style >
        :root {
            --primary-dark-green: #1A2F25;
            --primary-accent-green: #A3D9A5;
            --background-dark-overlay: rgba(95, 111, 101, 0.75); /* Darker overlay */
            --text-dark: #1A2F25;
            --text-light: #FFFFFF;
            --card-background: #EAF7EB;
        }

        body {
            font-family: 'IBM Plex Sans', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            overflow: hidden;
            position: relative;
            background-image: url('farm_connected_bg.png'); 
            background-size: cover;
            background-position: center;
        }

        /* Dark overlay */
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: var(--background-dark-overlay);
            z-index: 0;
        }

        .login-container {
            background-color: var(--card-background);
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.35);
            width: 100%;
            max-width: 500px;
            padding: 2.5rem;
            position: relative;
            z-index: 1;
            text-align: center; /* Center the text */
        }

        .login-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .logout-heading {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            margin-top: 1rem;
            text-align: center;
        }

        .btnRegister {
            background-color: var(--primary-dark-green);
            border: none;
            color: var(--text-light);
            font-weight: 600;
            padding: 0.75rem 1.5rem;
            border-radius: 0.5rem;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%; /* Make button full width */
            display: inline-block;
            text-align: center;
        }
        .btnRegister:hover {
            background-color: #2a4b3a;
            color: var(--text-light);
            text-decoration: none;
        }
        
    </style>

  </head>

  <body>
    <div class="login-container">
        <div class="login-header">
            <div class="brand-badge" aria-label="Livestock Management System">
                <img class="brand-badge__logo brand-badge__logo--full" src="brand-logo.png" alt="Livestock Management System logo">
            </div>
        </div>
        
        <h3 class="logout-heading">You have logged out.</h3>
        
        <div style="text-align: center; margin-top: 20px;">
            <a href="index.php" class="btnRegister">Back to Home Page</a>
        </div>
        
    </div>

    <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.7/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
  </body>
</html>
