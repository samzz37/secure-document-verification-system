<?php
session_start();
require_once 'db_connect.php';

$conn = db();
$msg = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = trim($_POST["name"]);
    $email = trim($_POST["email"]);
    $username = trim($_POST["username"]);
    $password = $_POST["password"]; // Plain text
    $confirm = $_POST["confirm"];
    $role = $_POST["role"];
    
    if ($password != $confirm) {
        $msg = "Passwords do not match";
    } else {
        // Check if username exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $msg = "Username already exists";
        } else {
            // Insert new user with plain text password
            $stmt = $conn->prepare("INSERT INTO users (name, email, username, password, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $name, $email, $username, $password, $role);
            
            if ($stmt->execute()) {
                $msg = "Registration successful";
                echo "<script>
                    setTimeout(function() {
                        window.location = 'login.php';
                    }, 1500);
                </script>";
            } else {
                $msg = "Registration failed: " . $conn->error;
            }
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Register</title>
    <style>
        body {
            margin: 0;
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, navy, royalblue, skyblue);
        }
        .box {
            width: 480px;
            padding: 40px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.25);
        }
        h2 {
            text-align: center;
            margin-bottom: 25px;
            color: navy;
        }
        input, select {
            width: 100%;
            padding: 12px;
            margin-bottom: 18px;
            font-size: 15px;
            border: 1px solid lightgray;
            border-radius: 6px;
            box-sizing: border-box;
        }
        input::placeholder {
            color: gray;
        }
        button {
            width: 100%;
            padding: 12px;
            font-size: 16px;
            background: maroon;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }
        button:hover {
            background: blue;
        }
        .msg {
            text-align: center;
            font-size: 14px;
            color: <?php echo strpos($msg, 'successful') !== false ? 'green' : 'red'; ?>;
            margin-bottom: 10px;
        }
        .small {
            text-align: center;
            font-size: 14px;
            margin-top: 10px;
        }
        .small a {
            color: royalblue;
            text-decoration: none;
        }
        .back {
            margin-top: 10px;
            background: dimgray;
        }
    </style>
</head>
<body>
    <div class="box">
        <h2>Register</h2>
        <?php if (!empty($msg)): ?>
            <p class="msg"><?php echo htmlspecialchars($msg); ?></p>
        <?php endif; ?>
        
        <form method="POST">
            <input type="text" name="name" placeholder="Full Name" required>
            <input type="email" name="email" placeholder="Email" required>
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <input type="password" name="confirm" placeholder="Confirm Password" required>
            <select name="role" required>
                <option value="">Select Role</option>
                <option value="admin">Admin</option>
                <option value="manager">Manager</option>
                <option value="staff">Staff</option>
            </select>
            <button type="submit">Register</button>
        </form>
        
        <div class="small">
            Already have an account? <a href="login.php">Login</a>
        </div>
        <button class="back" onclick="window.location='login.php'">Back to Login</button>
    </div>
</body>
</html>