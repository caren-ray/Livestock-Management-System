<!DOCTYPE html>
<?php
// We don't need database connections here, only in the form action files.
?>
<html>
<head>
    <title>Livestock Management System</title>
	<link rel="icon" type="image/x-icon" href="favicon.ico"/>
    <link rel="stylesheet" href="brand.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link href="https://fonts.googleapis.com/css?family=IBM+Plex+Sans&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/4.0.0-beta/css/bootstrap.min.css" integrity="sha384-/Y6pD6FV/Vv2HJnA6t+vslU6fwYXjCFtcEpHbNJ0lyAFsXTsjBbfaDjzALeQsN6M" crossorigin="anonymous">

    <style >
        :root {
            --primary-dark-green: #1A2F25;
            --primary-accent-green: #A3D9A5;
            --background-dark-overlay: rgba(95, 111, 101, 0.75); /* Darker overlay for the new image */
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
            /* --- NEW: Specific background image from your screenshot --- */
            background-image: url('farm_connected_bg.png'); /* You'll need to save the image as farm_connected_bg.png */
            background-size: cover;
            background-position: center;
        }

        /* --- NEW: Dark overlay for the image --- */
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
        }

        .login-header {
            text-align: center;
            margin-bottom: 20px;
        }
        /* Tab Styling */
        .nav-tabs {
            border-bottom: 1px solid var(--primary-dark-green);
        }
        .nav-tabs .nav-link {
            border: none;
            color: var(--text-dark);
            opacity: 0.7;
            font-weight: 500;
        }
        .nav-tabs .nav-link.active {
            border-bottom: 3px solid var(--primary-dark-green);
            color: var(--text-dark);
            font-weight: 700;
            opacity: 1;
            background-color: transparent;
        }

        .register-heading {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 1.5rem;
            margin-top: 1rem;
            text-align: center;
        }

        .form-control {
            border-radius: 0.5rem;
            border: 1px solid #ccc;
        }
        .form-control:focus {
            box-shadow: 0 0 0 0.2rem rgba(163, 217, 165, 0.5);
            border-color: var(--primary-accent-green);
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
        }
        .btnRegister:hover {
            background-color: #2a4b3a;
        }
        
        /* Hide old layout elements */
        .navbar, .register-left {
            display: none;
        }
    </style>

    <script>
        var check = function() {
            if (document.getElementById('password').value == document.getElementById('cpassword').value) {
                document.getElementById('message').style.color = '#5dd05d';
                document.getElementById('message').innerHTML = 'Matched';
            } else {
                document.getElementById('message').style.color = '#f55252';
                document.getElementById('message').innerHTML = 'Not Matching';
            }
        }
        function alphaOnly(event) {
            var key = event.keyCode;
            return ((key >= 65 && key <= 90) || key == 8 || key == 32);
        };
        function checklen()
        {
            var pass1 = document.getElementById("password");  
            if(pass1.value.length<6){  
                alert("Password must be at least 6 characters long. Try again!");  
                return false;  
            }  
        }
    </script>
</head>

<body>
    <div class="login-container">
        <div class="login-header">
            <div class="brand-badge" aria-label="Livestock Management System">
                <img class="brand-badge__logo brand-badge__logo--full" src="brand-logo.png" alt="Livestock Management System logo">
            </div>
        </div>
        
        <ul class="nav nav-tabs nav-justified" id="myTab" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" id="user-tab" data-toggle="tab" href="#user" role="tab" aria-controls="user" aria-selected="true">User</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="profile-tab" data-toggle="tab" href="#profile" role="tab" aria-controls="profile" aria-selected="false">Employee</a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="admin-tab" data-toggle="tab" href="#admin" role="tab" aria-controls="admin" aria-selected="false">Admin</a>
            </li>
        </ul>
        
        <div class="tab-content" id="myTabContent">
            
            <div class="tab-pane fade show active" id="user" role="tabpanel" aria-labelledby="user-tab">
                <div id="user-login-view">
                    <h3 class="register-heading">Login as User</h3>
                    <form method="post" action="func.php">
                        <div class="row register-form justify-content-center">
                            <div class="col-md-10">
                                <div class="form-group">
                                    <label for="user-email">Email *</label>
                                    <input type="email" class="form-control" id="user-email" name="email" required/>
                                </div>
                                <div class="form-group">
                                    <label for="user-password">Password *</label>
                                    <input type="password" class="form-control" id="user-password" name="password2" required/>
                                </div>
                                <input type="submit" class="btnRegister" name="usersub" value="Login"/>
                                <div style="text-align: center; margin-top: 12px;">
                                    <a href="#" id="show-register-link">Don't have an account? Register</a>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div id="user-register-view" style="display: none;">
                    <h3 class="register-heading">Register as User</h3>
                    <form method="post" action="func2.php">
                        <div class="row register-form">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <input type="text" class="form-control"  placeholder="First Name *" name="fname"  onkeydown="return alphaOnly(event);" required/>
                                </div>
                                <div class="form-group">
                                    <input type="email" class="form-control" placeholder="Your Email *" name="email" required />
                                </div>
                                <div class="form-group">
                                    <input type="password" class="form-control" placeholder="Password *" id="password" name="password" onkeyup='check();' required/>
                                </div>
                                <div class="form-group">
                                    <div class="maxl">
                                        <label class="radio inline"> 
                                            <input type="radio" name="gender" value="Male" checked>
                                            <span> Male </span> 
                                        </label>
                                        <label class="radio inline"> 
                                            <input type="radio" name="gender" value="Female">
                                            <span>Female </span> 
                                        </label>
                                    </div>
                                    <a href="#" id="show-login-link">Already have an account? Login</a>
                                </div>
                            </div>
                            
                            <div class="col-md-6">
                                <div class="form-group">
                                    <input type="text" class="form-control" placeholder="Last Name *" name="lname" onkeydown="return alphaOnly(event);" required/>
                                </div>
                                <div class="form-group">
                                    <input type="tel" minlength="10" maxlength="10" pattern="[0-9]{10}" inputmode="numeric" name="contact" class="form-control" placeholder="Your Phone *" required />
                                </div>
                                <div class="form-group">
                                    <input type="text" class="form-control" placeholder="County *" name="county" onkeydown="return alphaOnly(event);" required/>
                                </div>
                                <div class="form-group">
                                    <input type="password" class="form-control"  id="cpassword" placeholder="Confirm Password *" name="cpassword"  onkeyup='check();' required/><span id='message'></span>
                                </div>
                                <input type="submit" class="btnRegister" name="usersub1" onclick="return checklen();" value="Register"/>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="tab-pane fade" id="profile" role="tabpanel" aria-labelledby="profile-tab">
                <h3 class="register-heading">Login as Employee</h3>
                <form method="post" action="func1.php">
                    <div class="row register-form justify-content-center">
                        <div class="col-md-10">
                            <div class="form-group">
                                <label for="username3">User Name *</label> <input type="text" class="form-control" id="username3" name="username3" required/>
                            </div>
                            <div class="form-group">
                                <label for="password3">Password *</label>
                                <input type="password" class="form-control" id="password3" name="password3" required/>
                            </div>
                            <input type="submit" class="btnRegister" name="empsub1" value="Login"/>
                        </div>
                    </div>
                </form>
            </div>

            <div class="tab-pane fade" id="admin" role="tabpanel" aria-labelledby="admin-tab">
                <h3 class="register-heading">Login as Admin</h3>
                <form method="post" action="func3.php">
                    <div class="row register-form justify-content-center">
                        <div class="col-md-10">
                            <div class="form-group">
                                <label for="username1">User Name *</label>
                                <input type="text" class="form-control" id="username1" name="username1" onkeydown="return alphaOnly(event);" required/>
                            </div>
                            <div class="form-group">
                                <label for="password2">Password *</label>
                                <input type="password" class="form-control" id="password2" name="password2" required/>
                            </div>
                            <input type="submit" class="btnRegister" name="adsub" value="Login"/>
                        </div>
                    </div>
                </form>
            </div>
            
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.3.1.slim.min.js" integrity="sha384-q8i/X+965DzO0rT7abK41JStQIAqVgRVzpbzo5smXKp4YfRvH+8abtTE1Pi6jizo" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.14.7/umd/popper.min.js" integrity="sha384-UO2eT0CpHqdSJQ6hJty5KVphtPhzWj9WO1clHTMGa3JDZwrnQq4sF86dIHNDz0W1" crossorigin="anonymous"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.3.1/js/bootstrap.min.js" integrity="sha384-JjSmVgyd0p3pXB1rRibZUAYoIIy6OrQ6VrjIEaFf/nJGzIxFDsf4x0xIM+B07jRM" crossorigin="anonymous"></script>
    <script>
        (function() {
            var loginView = document.getElementById('user-login-view');
            var registerView = document.getElementById('user-register-view');
            var showRegister = document.getElementById('show-register-link');
            var showLogin = document.getElementById('show-login-link');
            var userTab = document.getElementById('user-tab');

            function showLoginView() {
                if (loginView) loginView.style.display = 'block';
                if (registerView) registerView.style.display = 'none';
            }

            function showRegisterView() {
                if (loginView) loginView.style.display = 'none';
                if (registerView) registerView.style.display = 'block';
            }

            if (showRegister) {
                showRegister.addEventListener('click', function(e) {
                    e.preventDefault();
                    showRegisterView();
                });
            }

            if (showLogin) {
                showLogin.addEventListener('click', function(e) {
                    e.preventDefault();
                    showLoginView();
                });
            }

            if (userTab) {
                userTab.addEventListener('shown.bs.tab', function() {
                    showLoginView();
                });
            }
        })();
    </script>
</body>
</html>
