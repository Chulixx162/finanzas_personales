<?php
// controllers/dashboardController.php
// Adaptador hacia App\Controllers\DashboardController (PDO).

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../config/session.php';

use App\Controllers\DashboardController;

$idUsuario = requerir_login();

$dashboardController = new DashboardController();
$datosDashboard      = $dashboardController->index($idUsuario);

$hoy             = date('Y-m-d');
$inicioMes       = date('Y-m-01');
$finMes          = date('Y-m-01', strtotime('first day of next month'));
$inicioSeisMeses = date('Y-m-01', strtotime('-5 months', strtotime($inicioMes)));

$ingresos      = $datosDashboard['ingresos'];
$gastos        = $datosDashboard['gastos'];
$presupuesto   = $datosDashboard['presupuesto'];
$saldo         = $datosDashboard['saldo'];
$movimientos   = $datosDashboard['movimientos'];
$datosGraficos = $datosDashboard['datosGraficos'];
