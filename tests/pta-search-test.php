<?php
/* Simulate the admin desktop search for "pta" to confirm the new
   catalog entries surface. Run: C:\xampp\php\php.exe tests\pta-search-test.php */
session_start();
$_SESSION['ACCESSLEVEL'] = 'administrator';
$_SESSION['SYSTEMTYPE'] = 'normal_user';
$_SESSION['USERID'] = 'TESTADMIN';
$_GET['q'] = 'pta';
$_SERVER['PHP_SELF'] = 'admin-global-search.php';
$con = mysqli_connect("localhost","root","","2026semester1");
if(!$con){ echo "CONNECT FAIL\n"; exit(1); }
mysqli_set_charset($con,"utf8mb4");
mysqli_query($con,"SET SESSION sql_mode=''");
// user-management-utils is pulled in by the search file itself; it needs the DB handle.
include_once dirname(__DIR__)."/admin-global-search.php";
