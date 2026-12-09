<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(getenv('APP_ENV')!=='local'){fwrite(STDERR,"Set APP_ENV=local before using this development-only script.\n");exit(1);}
$pdo=require __DIR__.'/../config/database.php';
$read=static function(string $label):string{if(function_exists('readline')){$value=readline($label);return trim((string)$value);}fwrite(STDOUT,$label);return trim((string)fgets(STDIN));};
$name=$read('Full name: ');$username=strtolower($read('Username: '));$email=strtolower($read('Email: '));$password=$read('Password (8+ characters): ');
if(mb_strlen($name)<2||!preg_match('/^[a-z0-9_]{3,32}$/',$username)||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<8){fwrite(STDERR,"Invalid input. No administrator was created.\n");exit(1);}
$check=$pdo->prepare('SELECT id FROM users WHERE username=? OR email=?');$check->execute([$username,$email]);if($check->fetch()){fwrite(STDERR,"That username or email is already registered.\n");exit(1);}
$s=$pdo->prepare("INSERT INTO users (full_name,username,email,password_hash,role) VALUES (?,?,?,?,'admin')");$s->execute([$name,$username,$email,password_hash($password,PASSWORD_DEFAULT)]);fwrite(STDOUT,"Administrator account created. Keep the credentials private.\n");
