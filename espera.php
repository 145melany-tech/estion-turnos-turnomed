<?php
require_once __DIR__ . "/backend/conexion.php";

$buscar = trim($_GET["turno"] ?? "");
$turnoActual = null;

if ($buscar !== "") {
    $stmt = $conexion->prepare("
        SELECT t.id_turno, t.id_especialidad, t.numero_turno, t.estado, e.nombre AS especialidad, p.nombre AS paciente
        FROM TURNO t
        INNER JOIN ESPECIALIDAD e ON t.id_especialidad = e.id_especialidad
        INNER JOIN PACIENTE p ON t.id_paciente = p.id_paciente
        WHERE t.fecha = CURDATE()
          AND (t.numero_turno = ? OR p.cedula = ?)
        ORDER BY t.id_turno DESC
        LIMIT 1
    ");
    $stmt->bind_param("ss", $buscar, $buscar);
    $stmt->execute();
    $turnoActual = $stmt->get_result()->fetch_assoc();
} else {
    $res = $conexion->query("
        SELECT t.id_turno, t.id_especialidad, t.numero_turno, t.estado, e.nombre AS especialidad, p.nombre AS paciente
        FROM TURNO t
        INNER JOIN ESPECIALIDAD e ON t.id_especialidad = e.id_especialidad
        INNER JOIN PACIENTE p ON t.id_paciente = p.id_paciente
        WHERE t.fecha = CURDATE()
          AND t.estado IN ('LLAMANDO', 'EN_ESPERA')
        ORDER BY t.id_turno DESC
        LIMIT 1
    ");
    if ($res) {
        $turnoActual = $res->fetch_assoc();
    }
}

$personasFaltan = 0;
$minutosEstimados = 0;
$enAtencion = false;

if ($turnoActual) {
    $idTurno = (int)$turnoActual["id_turno"];
    $idEsp = (int)$turnoActual["id_especialidad"];
    $enAtencion = ($turnoActual["estado"] === "LLAMANDO" || $turnoActual["estado"] === "ATENDIDO");

    if (!$enAtencion) {
        $stmtAntes = $conexion->prepare("
            SELECT COUNT(*) AS faltan
            FROM TURNO
            WHERE fecha = CURDATE()
              AND id_especialidad = ?
              AND estado IN ('LLAMANDO', 'EN_ESPERA')
              AND id_turno < ?
        ");
        $stmtAntes->bind_param("ii", $idEsp, $idTurno);
        $stmtAntes->execute();
        $personasFaltan = (int)$stmtAntes->get_result()->fetch_assoc()["faltan"];
        $minutosEstimados = $personasFaltan * 3;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta http-equiv="refresh" content="8">
  <title>TURNOMED · Mi turno</title>
  <link rel="stylesheet" href="css/estilos.css">
</head>
<body>
  <div class="app-frame">
    <header class="topbar">
      <a class="brand" href="tomar_turno.php">
        <span class="brand-plus">+</span>
        <span>TURNOMED</span>
      </a>

      <nav class="nav-pills">
        <a class="nav-link" href="tomar_turno.php">Solicitar turno</a>
        <a class="nav-link active" href="espera.php">Mi turno</a>
      </nav>

      <a class="btn-outline-pill" href="recepcion.php">Acceso de recepción</a>
    </header>

    <main class="content">
      <form class="search-turno-bar" method="GET">
        <input type="text" name="turno" value="<?php echo htmlspecialchars($buscar); ?>" placeholder="Buscar por N.º turno o cédula">
        <button type="submit" class="btn-secondary-sm">Consultar mi turno</button>
      </form>

      <?php if ($turnoActual): ?>
        <div class="status-pill">✓ Turno confirmado · <?php echo htmlspecialchars($turnoActual["especialidad"]); ?></div>
        <h1 class="page-title">Mi turno</h1>
        <p class="page-subtitle">
          <?php echo $enAtencion ? "¡Es tu turno! Acércate al consultorio." : "Toma asiento. Estamos preparando tu atención."; ?>
        </p>

        <div class="turno-layout">
          <div class="ticket-dark">
            <div class="ticket-kicker">Tu número de turno</div>
            <div class="ticket-number"><?php echo htmlspecialchars($turnoActual["numero_turno"]); ?></div>
            <div class="ticket-divider">Te llamaremos por este número</div>
          </div>

          <div class="metrics-col">
            <div class="metrics-row">
              <div class="metric-card">
                <div class="metric-label">👥 Personas que faltan</div>
                <div class="metric-value"><?php echo $personasFaltan; ?></div>
                <div class="metric-sub">personas en espera</div>
              </div>

              <div class="metric-card">
                <div class="metric-label">🕒 Espera estimada</div>
                <div class="metric-value"><?php echo $minutosEstimados; ?> min</div>
                <div class="metric-sub">Tiempo aproximado</div>
              </div>
            </div>

            <div class="progress-card">
              <div class="progress-title">Estado de tu turno</div>
              <div class="stepper">
                <div class="stepper-fill" style="width: <?php echo $enAtencion ? '92%' : '50%'; ?>;"></div>
                <span class="step-dot done">✓</span>
                <span class="step-dot <?php echo $enAtencion ? 'done' : 'current'; ?>">
                  <?php echo $enAtencion ? '✓' : ''; ?>
                </span>
                <span class="step-dot <?php echo $enAtencion ? 'current' : ''; ?>"></span>
              </div>
              <div class="stepper-labels">
                <span>Confirmado</span>
                <span class="<?php echo !$enAtencion ? 'active-label' : ''; ?>">En espera</span>
                <span class="<?php echo $enAtencion ? 'active-label' : ''; ?>">Atención</span>
              </div>
            </div>
          </div>
        </div>
      <?php else: ?>
        <div class="alert alert-error">No se encontró un turno activo para hoy. Puedes generar uno nuevo desde Solicitar turno.</div>
      <?php endif; ?>

      <div class="back-row">
        <a href="tomar_turno.php" class="btn-back">← Volver al inicio</a>
        <span class="back-hint">Tu turno seguirá vigente aunque vuelvas al inicio.</span>
      </div>

      <p class="metric-sub" style="margin-bottom: 14px;">Estamos aquí para acompañarte. Si necesitas ayuda, acércate a recepción.</p>

      <div class="footer-note">
        <span>¿Necesitas ayuda? Acércate a recepción.</span>
        <span>Estamos aquí para ayudarte</span>
      </div>
    </main>
  </div>
</body>
</html>