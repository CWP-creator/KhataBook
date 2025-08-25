<?php
$servername = "localhost";
$username = "root";   // default XAMPP MySQL username
$password = "";       // default is empty
$dbname = "testdb";   // the DB you created

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>




