<?php

$conn = new mysqli("localhost", "root", "", "hospital");

if($conn->connect_error){
    die(json_encode([
        "status" => "error",
        "message" => "Database Connection Failed!"
    ]));
}

?>