<?php
$host='localhost';
$db='u309419665_betagrupocorpi';
$user='u309419665_jorge';
$pass='@STiC*2025';
$charset='utf8mb4';
$dsn="mysql:host=$host;dbname=$db;charset=$charset";
$options=[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
];
try{
    $pdo=new PDO($dsn,$user,$pass,$options);
}catch(\PDOException $e){
    die("<h1>❌ Error de Conexión a la Base de Datos</h1><p>No se pudo conectar a la base de datos. Código de error: ".$e->getCode()."</p>");
}
?>