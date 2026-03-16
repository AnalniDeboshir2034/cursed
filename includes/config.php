<?php

$host = 'localhost';
$user = 'root';
$pass = '';
$db_name = 'catalog';


$mysqli = new mysqli($host, $user, $pass, $db_name);


if ($mysqli->connect_error) {
    die("❌ Ошибка подключения к БД: " . $mysqli->connect_error . 
        "<br>Проверь:<br>" .
        "Хост: $host<br>" .
        "БД: $db_name<br>" .
        "Пользователь: $user");
}


$mysqli->set_charset("utf8mb4");

$pdo = null;
?>