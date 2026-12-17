
<?php

session_start();

// Remove all session data
$_SESSION = [];

// Destroy the session
session_destroy();

// Return to home page
header("Location: index.php");
exit;

?>
