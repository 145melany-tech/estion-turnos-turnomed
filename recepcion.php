<?php
require_once __DIR__ . "/backend/conexion.php";

$mensaje = "";
$error = "";

$especialidadesRes = $conexion->query("SELECT id_especialidad, nombre FROM ESPECIALIDAD ORDER BY id_especialidad ASC");
$listaEspecialidades = [];
while ($esp = $especialidadesRes->fetch_assoc()) {
    $listaEspecialidades[] = $esp;
}

$id_especialidad_filtro = isset($_REQUEST["id_especialidad"]) ? (int)$_REQUEST["id_especialidad"] : 0;
if ($id_especialidad_filtro <= 0 && !empty($listaEspecialidades)) {
    $id_especialidad_filtro = (int)$listaEspecialidades[0]["id_especialidad"];
}

$nombreEspecialidadActual = "Medicina General";
foreach ($listaEspecialidades as $esp) {
    if ((int)$esp["id_especialidad"] === $id_especialidad_filtro) {
        $nombreEspecialidadActual = $esp["nombre"];
        break;
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = $_POST["accion"] ?? "";

    if ($accion === "llamar_siguiente" && $id_especialidad_filtro > 0) {
        // Verifica si ya hay un turno en atención (LLAMANDO) en esta especialidad
        $stmtActual = $conexion->prepare("
            SELECT id_turno, numero_turno
            FROM TURNO
            WHERE id_especialidad = ? AND fecha = CURDATE() AND estado = 'LLAMANDO'
            LIMIT 1
        ");
        $stmtActual->bind_param("i", $id_especialidad_filtro);
        $stmtActual->execute();
        $hayEnAtencion = $stmtActual->get_result()->fetch_assoc();

        if ($hayEnAtencion) {
            $error = "Finaliza la atención actual (" . htmlspecialchars($hayEnAtencion["numero_turno"]) . ") antes de llamar al siguiente.";
        } else {
            $stmtSig = $conexion->prepare("
                SELECT id_turno, numero_turno
                FROM TURNO
                WHERE id_especialidad = ? AND fecha = CURDATE() AND estado = 'EN_ESPERA'
                ORDER BY id_turno ASC
                LIMIT 1
            ");
            $stmtSig->bind_param("i", $id_especialidad_filtro);
            $stmtSig->execute();
            $resSig = $stmtSig->get_result();

            if ($turnoSig = $resSig->fetch_assoc()) {
                $idTurnoSig = (int)$turnoSig["id_turno"];
                $stmtAct = $conexion->prepare("UPDATE TURNO SET estado = 'LLAMANDO' WHERE id_turno = ?");
                $stmtAct->bind_param("i", $idTurnoSig);
                $stmtAct->execute();
                $mensaje = "Turno " . htmlspecialchars($turnoSig["numero_turno"]) . " ahora está en atención.";
            } else {
                $error = "No hay pacientes en espera en esta fila hoy.";
            }
        }
    } elseif ($accion === "marcar_atendido" && $id_especialidad_filtro > 0) {
        $stmtAt = $conexion->prepare("
            UPDATE TURNO
            SET estado = 'ATENDIDO'
            WHERE id_especialidad = ? AND fecha = CURDATE() AND estado = 'LLAMANDO'
        ");
        $stmtAt->bind_param("i", $id_especialidad_filtro);
        $stmtAt->execute();

        if ($stmtAt->affected_rows > 0) {
            $mensaje = "Atención finalizada y marcada como atendida.";
        } else {
            $error = "No hay ningún turno en atención en este momento.";
        }
    }
}

$stmtLista = $conexion->prepare("
    SELECT t.id_turno, t.numero_turno, t.estado, p.nombre AS paciente, e.nombre AS especialidad
    FROM TURNO t
    INNER JOIN PACIENTE p ON t.id_paciente = p.id_paciente
    INNER JOIN ESPECIALIDAD e ON t.id_especialidad = e.id_especialidad
    WHERE t.id_especialidad = ? AND t.fecha = CURDATE() AND t.estado IN ('LLAMANDO', 'EN_ESPERA')
    ORDER BY CASE WHEN t.estado = 'LLAMANDO' THEN 0 ELSE 1 END, t.id_turno ASC
");
$stmtLista->bind_param("i", $id_especialidad_filtro);
$stmtLista->execute();
$resLista = $stmtLista->get_result();

$filas = [];
$turnoEnAtencion = "—";
$tieneTurnoActivo = false;
$pendientesCount = 0;

while ($row = $resLista->fetch_assoc()) {
    $filas[] = $row;
    if ($row["estado"] === "LLAMANDO") {
        $turnoEnAtencion = $row["numero_turno"];
        $tieneTurnoActivo = true;
    } elseif ($row["estado"] === "EN_ESPERA") {
        $pendientesCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>TURNOMED · Recepción</title>
  <link rel="stylesheet" href="css/estilos.css">
</head>
<body>
  <div class="app-frame">
    <header class="topbar">
      <a class="brand" href="tomar_turno.php">
        <span class="brand-plus">+</span>
        <div>
          <div>TURNOMED</div>
          <div style="font-size: 0.72rem; font-weight: 500; color: var(--text-muted);">Tu salud, sin complicaciones</div>
        </div>
      </a>

      <nav class="nav-pills">
        <a class="nav-link" href="tomar_turno.php">Solicitar turno</a>
        <a class="nav-link" href="espera.php">Mi turno</a>
      </nav>

      <a class="btn-dark-pill" href="espera.php">Vista del paciente</a>
    </header>

    <main class="content">
      <div class="recepcion-head">
        <div>
          <h1 class="page-title" style="margin-bottom: 2px;">Recepción</h1>
          <p class="page-subtitle" style="margin-bottom: 0;">Organiza la fila y acompaña a cada paciente.</p>
        </div>
        <span class="presencial-pill">● Atención presencial</span>
      </div>

      <section class="queue-summary-bar">
        <div class="queue-col">
          <div class="queue-kicker">Turno en atención</div>
          <div class="queue-big"><?php echo htmlspecialchars($turnoEnAtencion); ?></div>
        </div>

        <div class="queue-col">
          <div class="queue-kicker">Personas pendientes</div>
          <div class="queue-big"><?php echo $pendientesCount; ?></div>
        </div>

        <div class="queue-col">
          <div class="queue-esp-title"><?php echo htmlspecialchars($nombreEspecialidadActual); ?></div>
          <div class="queue-esp-sub">Fila de atención</div>
        </div>
      </section>

      <div class="filter-bar">
        <form method="GET" style="display:flex; align-items:center; gap:8px;">
          <label for="id_especialidad" style="font-size:0.88rem; font-weight:600; color:var(--text-muted);">Especialidad:</label>
          <select name="id_especialidad" id="id_especialidad" onchange="this.form.submit()">
            <?php foreach ($listaEspecialidades as $esp): ?>
              <option value="<?php echo (int)$esp["id_especialidad"]; ?>" <?php echo ((int)$esp["id_especialidad"] === $id_especialidad_filtro) ? "selected" : ""; ?>>
                <?php echo htmlspecialchars($esp["nombre"]); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <?php if ($mensaje): ?>
        <div class="alert alert-success"><?php echo $mensaje; ?></div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <div class="turnos-table-wrap">
        <table class="turnos-table">
          <thead>
            <tr>
              <th>Turno</th>
              <th>Paciente</th>
              <th>Especialidad</th>
              <th>Estado</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($filas)): ?>
              <?php foreach ($filas as $f):
                $esAtencion = ($f["estado"] === "LLAMANDO");
              ?>
                <tr>
                  <td>
                    <a class="turno-code-link" href="espera.php?turno=<?php echo urlencode($f["numero_turno"]); ?>">
                      <?php echo htmlspecialchars($f["numero_turno"]); ?>
                    </a>
                  </td>
                  <td><strong><?php echo htmlspecialchars($f["paciente"]); ?></strong></td>
                  <td style="color: var(--text-muted);"><?php echo htmlspecialchars($f["especialidad"]); ?></td>
                  <td>
                    <span class="badge-estado <?php echo $esAtencion ? 'badge-atencion' : 'badge-espera'; ?>">
                      <?php echo $esAtencion ? 'En atención' : 'En espera'; ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="4" style="text-align:center; color:var(--text-muted);">No hay turnos pendientes ni en atención para esta especialidad hoy.</td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <div class="recepcion-actions">
        <span class="back-hint">Finaliza la atención actual antes de llamar al siguiente.</span>

        <div class="action-buttons">
          <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="llamar_siguiente">
            <input type="hidden" name="id_especialidad" value="<?php echo (int)$id_especialidad_filtro; ?>">
            <button type="submit" class="btn-siguiente <?php echo !$tieneTurnoActivo ? 'habilitado' : ''; ?>">
              Llamar siguiente →
            </button>
          </form>

          <form method="POST" style="display:inline;">
            <input type="hidden" name="accion" value="marcar_atendido">
            <input type="hidden" name="id_especialidad" value="<?php echo (int)$id_especialidad_filtro; ?>">
            <button type="submit" class="btn-atendido" <?php echo !$tieneTurnoActivo ? 'disabled' : ''; ?>>
              ✓ Marcar como atendido
            </button>
          </form>
        </div>
      </div>

      <div class="footer-note">
        <span>TURNOMED · Gestión de atención</span>
        <span>Uso exclusivo del personal</span>
      </div>
    </main>
  </div>
</body>
</html>