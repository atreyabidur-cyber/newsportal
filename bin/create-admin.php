<?php
require dirname(__DIR__).'/src/app.php';
if(PHP_SAPI!=='cli') exit("Run from cPanel Terminal only.\n");
$name=trim(readline('Admin name: ')); $email=trim(readline('Admin email: ')); $password=readline('Password (12+ characters): ');
if(strlen($password)<12) exit("Use at least 12 characters.\n");
db()->prepare("INSERT INTO admin_users(name,email,password_hash,role) VALUES(?,?,?,'owner')")->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);
echo "Owner account created.\n";
