<?php
// logout.php
require __DIR__ . '/app/bootstrap.php';
pv_sign_out();
header('Location: ' . pv_url('login.php'));
