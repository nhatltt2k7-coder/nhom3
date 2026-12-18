<?php
require __DIR__ . '/inc.php';
unset($_SESSION['tenant']);
redirect('login.php');
