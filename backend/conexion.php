<?php
$host = "localhost";
$usuario = "root";
$contrasena = "";
$bd = "gestion_turnos";

$conexion = new mysqli($host, $usuario, $contrasena, $bd);

if ($conexion->connect_error) {
    die("Error de conexión a la base de datos: " . $conexion->connect_error);
}

$conexion->set_charset("utf8mb4");
