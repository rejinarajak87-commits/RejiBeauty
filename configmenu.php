<?php
$host = "localhost";
$user = "root";
$pass = "";
$db = "salon_booking";
$conn2 =  mysqli_connect($host, $user, $pass,$db);

if(!$conn2){
    die("Database connection failed: ". mysqli_connect_error());
}
?>