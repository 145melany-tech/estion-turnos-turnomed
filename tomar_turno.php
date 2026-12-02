<?php
require_once __DIR__ . "/backend/conexion.php";

$mensaje = "";
$error = "";

$especialidadesRes = $conexion->query("SELECT id_especialidad, nombre FROM ESPECIALIDAD ORDER BY id_especialidad ASC");
$listaEspecialidades = [];
while ($esp = $especialidadesRes->fetch_assoc()) {
    $listaEspecialidades[] = $esp;
}

$seleccionada = isset($_POST["id_especialidad"]) ? (int)$_POST["id_especialidad"] : 0;
if ($seleccionada <= 0 && !empty($listaEspecialidades)) {
    $seleccionada = (int)$listaEspecialidades[0]["id_especialidad"];
}

$descripciones = [
    "Medicina General" => "Cuidado integral para tu salud",
    "Pediatría"        => "Atención para niñas y niños",
    "Odontología"      => "Cuidado de tu salud bucal",
];

$iconos = [
    "Medicina General" => "🩺",
    "Pediatría"        => "🧸",
    "Odontología"      => "🦷",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $cedula = trim($_POST["cedula"] ?? "");
    $nombre = trim($_POST["nombre"] ?? "");
    $telefono = trim($_POST["telefono"] ?? "");
    $id_especialidad = (int)($_POST["id_especialidad"] ?? 0);

    if ($cedula === "" || $nombre === "" || $id_especialidad <= 0) {
        $error = "Completa cédula, nombre y especialidad.";
    } else {
        $stmt = $conexion->prepare("SELECT id_paciente FROM PACIENTE WHERE cedula = ?");
        $stmt->bind_param("s", $cedula);
        $stmt->execute();
        $resPac = $stmt->get_result();

        if ($filaPac = $resPac->fetch_assoc()) {
            $id_paciente = (int)$filaPac["id_paciente"];
        } else {
            $stmtInsPac = $conexion->prepare("INSERT INTO PACIENTE (nombre, cedula, telefono) VALUES (?, ?, ?)");
            $stmtInsPac->bind_param("sss", $nombre, $cedula, $telefono);
            $stmtInsPac->execute();
            $id_paciente = (int)$conexion->insert_id;
        }

        $stmtEsp = $conexion->prepare("SELECT nombre FROM ESPECIALIDAD WHERE id_especialidad = ?");
        $stmtEsp->bind_param("i", $id_especialidad);
        $stmtEsp->execute();
        $nombreEsp = $stmtEsp->get_result()->fetch_assoc()["nombre"] ?? "GN";
        $prefijo = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $nombreEsp), 0, 2));
        if (strlen($prefijo) < 2) {
            $prefijo = "GN";
        }

        $stmtCount = $conexion->prepare("SELECT COUNT(*) AS total FROM TURNO WHERE id_especialidad = ? AND fecha = CURDATE()");
        $stmtCount->bind_param("i", $id_especialidad);
        $stmtCount->execute();
        $totalHoy = (int)$stmtCount->get_result()->fetch_assoc()["total"];
        $numero_turno = sprintf("%s-%03d", $prefijo, $totalHoy + 1);

        $stmtTurno = $conexion->prepare("
            INSERT INTO TURNO (id_paciente, id_especialidad, numero_turno, fecha, hora, estado)
            VALUES (?, ?, ?, CURDATE(), CURTIME(), 'EN_ESPERA')
        ");
        $stmtTurno->bind_param("iis", $id_paciente, $id_especialidad, $numero_turno);

        if ($stmtTurno->execute()) {
            $mensaje = "Turno asignado: " . htmlspecialchars($numero_turno) . " para " . htmlspecialchars($nombre);
        } else {
            $error = "No se pudo registrar el turno.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>TURNOMED · Solicitar turno</title>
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
        <a class="nav-link active" href="tomar_turno.php">Solicitar turno</a>
        <a class="nav-link" href="espera.php">Mi turno</a>
      </nav>

      <a class="btn-outline-pill" href="recepcion.php">Acceso de recepción</a>
    </header>

    <main class="content">
      <section class="hero-banner">
        <div>
          <div class="hero-kicker">Bienvenido a Turnomed</div>
          <h1 class="hero-title">Tu salud merece<br>una espera más simple.</h1>
          <p class="hero-subtitle">Pide tu turno en pocos pasos.<br>Nosotros te acompañamos.</p>
        </div>
        <div class="hero-badge">
          Atención ordenada<br>en tiempo real
        </div>
      </section>

      <?php if ($mensaje): ?>
        <div class="alert alert-success"><?php echo $mensaje; ?></div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
      <?php endif; ?>

      <form method="POST" id="formTurno">
        <div class="section-header">
          <h2 class="section-title">¿Qué atención necesitas?</h2>
          <span class="step-indicator">Paso 1 de 2 · Elige tu especialidad</span>
        </div>

        <div class="especialidades-grid">
          <?php foreach ($listaEspecialidades as $esp):
            $idEsp = (int)$esp["id_especialidad"];
            $nomEsp = $esp["nombre"];
            $estaMarcada = ($idEsp === $seleccionada);
            $desc = $descripciones[$nomEsp] ?? "Atención médica programada";
            $icono = $iconos[$nomEsp] ?? "🏥";
          ?>
            <label class="esp-card <?php echo $estaMarcada ? 'selected' : ''; ?>">
              <input
                type="radio"
                name="id_especialidad"
                value="<?php echo $idEsp; ?>"
                <?php echo $estaMarcada ? 'checked' : ''; ?>
                required
              >
              <div class="esp-top">
                <span class="esp-icon"><?php echo $icono; ?></span>
                <span class="radio-dot"></span>
              </div>
              <div class="esp-name"><?php echo htmlspecialchars($nomEsp); ?></div>
              <div class="esp-desc"><?php echo htmlspecialchars($desc); ?></div>
            </label>
          <?php endforeach; ?>
        </div>

        <div class="paciente-box">
          <span class="step-indicator">Paso 2 de 2 · Datos del paciente</span>
          <div class="paciente-grid">
            <div class="field-group">
              <label for="cedula">Cédula</label>
              <input type="text" id="cedula" name="cedula" maxlength="10" required placeholder="Ej. 1712345678">
            </div>

            <div class="field-group">
              <label for="nombre">Nombre completo</label>
              <input type="text" id="nombre" name="nombre" maxlength="100" required placeholder="Nombre y apellido">
            </div>

            <div class="field-group">
              <label for="telefono">Teléfono</label>
              <input type="text" id="telefono" name="telefono" maxlength="15" placeholder="Ej. 0991112233">
            </div>
          </div>
        </div>

        <div class="actions-center">
          <button type="submit" class="btn-primary">Obtener mi turno →</button>
        </div>
      </form>

      <div class="footer-note">
        <span>¿Necesitas ayuda? Acércate a recepción.</span>
        <span>Estamos aquí para ayudarte</span>
      </div>
    </main>
  </div>

  <script>
    const cards = document.querySelectorAll(".esp-card");
    cards.forEach((card) => {
      card.addEventListener("click", () => {
        cards.forEach((c) => c.classList.remove("selected"));
        card.classList.add("selected");
        const radio = card.querySelector('input[type="radio"]');
        if (radio) radio.checked = true;
      });
    });
  </script>
</body>
</html>