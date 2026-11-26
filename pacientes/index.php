<?php
// ============================================================================
// Listado, búsqueda y eliminación (solo Médico) de Pacientes
// Ruta: C:\xampp\htdocs\expediente\pacientes\index.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$mensaje = '';
$error   = '';

// Procesar eliminación si un médico envía el formulario POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    requerir_rol(['medico']);
    verificar_csrf();

    $id_eliminar = (int) ($_POST['id'] ?? 0);
    if ($id_eliminar > 0) {
        // Buscar si tiene foto para borrar el archivo físico del servidor
        $stmt_foto = $pdo->prepare('SELECT foto_ruta FROM pacientes WHERE id = :id');
        $stmt_foto->execute([':id' => $id_eliminar]);
        $fila = $stmt_foto->fetch();

        if ($fila && !empty($fila['foto_ruta'])) {
            $ruta_fisica = __DIR__ . '/../uploads/fotos/' . basename($fila['foto_ruta']);
            if (is_file($ruta_fisica)) {
                unlink($ruta_fisica);
            }
        }

        $stmt_del = $pdo->prepare('DELETE FROM pacientes WHERE id = :id');
        $stmt_del->execute([':id' => $id_eliminar]);
        $mensaje = 'Paciente eliminado correctamente del sistema.';
    }
}

// Búsqueda por nombre o por ID único de NFC
$busqueda = trim($_GET['q'] ?? '');

if ($busqueda !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, nfc_uid, nombre, foto_ruta, edad, sexo, tipo_sangre, alergias
         FROM pacientes
         WHERE nombre LIKE :q1 OR nfc_uid LIKE :q2
         ORDER BY id DESC'
    );
    $like = '%' . $busqueda . '%';
    $stmt->execute([':q1' => $like, ':q2' => $like]);
} else {
    $stmt = $pdo->query(
        'SELECT id, nfc_uid, nombre, foto_ruta, edad, sexo, tipo_sangre, alergias
         FROM pacientes
         ORDER BY id DESC'
    );
}

$pacientes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pacientes - Expediente Médico NFC</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">+ Expediente Médico NFC</a>
        <div class="navbar-menu">
            <a href="/expediente/dashboard.php">Inicio</a>
            <a href="/expediente/pacientes/index.php">Pacientes</a>
            <a href="/expediente/pacientes/cargar_folotoy.php">Cargar FoloToy (USB)</a>
            <div class="usuario-info">
                <span><?= esc($_SESSION['usuario_nombre']) ?></span>
                <span class="badge <?= es_medico() ? 'badge-medico' : 'badge-recepcionista' ?>">
                    <?= esc($_SESSION['usuario_rol']) ?>
                </span>
                <a href="/expediente/logout.php" style="color: #fca5a5;">Salir</a>
            </div>
        </div>
    </nav>

    <div class="contenedor">
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                <div>
                    <h2 style="margin-bottom: 4px;">Padrón de Pacientes</h2>
                    <p style="margin: 0; color: var(--color-texto-suave); font-size: 0.9rem;">
                        Gestiona fichas médicas de emergencia y etiquetas NFC asociadas.
                    </p>
                </div>
                <a href="/expediente/pacientes/crear.php" class="btn btn-exito">+ Nuevo Paciente</a>
            </div>

            <?php if ($mensaje !== ''): ?>
                <div class="alerta alerta-exito"><?= esc($mensaje) ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error"><?= esc($error) ?></div>
            <?php endif; ?>

            <!-- Buscador -->
            <form method="GET" action="/expediente/pacientes/index.php" style="display: flex; gap: 10px; margin-bottom: 18px; flex-wrap: wrap;">
                <input type="text" name="q" class="form-control" style="max-width: 380px;"
                       placeholder="Buscar por nombre o UID de NFC..." value="<?= esc($busqueda) ?>">
                <button type="submit" class="btn btn-primario">Buscar</button>
                <?php if ($busqueda !== ''): ?>
                    <a href="/expediente/pacientes/index.php" class="btn btn-secundario">Limpiar</a>
                <?php endif; ?>
            </form>

            <?php if (count($pacientes) === 0): ?>
                <div class="alerta alerta-advertencia">
                    No se encontraron pacientes registrados. Haz clic en <strong>+ Nuevo Paciente</strong> para crear el primero.
                </div>
            <?php else: ?>
                <div class="tabla-responsiva">
                    <table>
                        <thead>
                            <tr>
                                <th>Foto</th>
                                <th>Paciente</th>
                                <th>ID NFC</th>
                                <th>Sangre</th>
                                <th>Alergias Críticas</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pacientes as $p): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($p['foto_ruta'])): ?>
                                            <img src="/expediente/uploads/fotos/<?= esc(basename($p['foto_ruta'])) ?>"
                                                 alt="Foto" style="width: 44px; height: 44px; object-fit: cover; border-radius: 50%; border: 1px solid var(--color-borde);">
                                        <?php else: ?>
                                            <div style="width: 44px; height: 44px; border-radius: 50%; background: #e2e8f0; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #475569;">
                                                <?= esc(mb_strtoupper(mb_substr($p['nombre'], 0, 1))) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?= esc($p['nombre']) ?></strong><br>
                                        <span style="font-size: 0.85rem; color: var(--color-texto-suave);">
                                            <?= (int) $p['edad'] ?> años · Sexo: <?= esc($p['sexo']) ?>
                                        </span>
                                    </td>
                                    <td><code><?= esc($p['nfc_uid']) ?></code></td>
                                    <td><span class="badge badge-sangre"><?= esc($p['tipo_sangre']) ?></span></td>
                                    <td>
                                        <?php if (!empty($p['alergias'])): ?>
                                            <span style="color: var(--color-peligro); font-weight: 600;">
                                                <?= esc($p['alergias']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: var(--color-texto-suave);">Ninguna registrada</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                            <a href="/expediente/pacientes/ver.php?id=<?= (int) $p['id'] ?>" class="btn btn-primario" style="padding: 6px 10px; font-size: 0.85rem;">
                                                Expediente
                                            </a>
                                            <a href="/expediente/pacientes/editar.php?id=<?= (int) $p['id'] ?>" class="btn btn-secundario" style="padding: 6px 10px; font-size: 0.85rem;">
                                                Editar
                                            </a>
                                            <a href="/expediente/pacientes/cargar_folotoy.php?id=<?= (int) $p['id'] ?>" class="btn btn-exito" style="padding: 6px 10px; font-size: 0.85rem;">
                                                USB FoloToy
                                            </a>
                                            <?php if (es_medico()): ?>
                                                <form method="POST" action="/expediente/pacientes/index.php" style="display: inline;"
                                                      onsubmit="return confirm('¿Seguro que deseas eliminar este paciente y todo su historial?');">
                                                    <?= campo_csrf() ?>
                                                    <input type="hidden" name="accion" value="eliminar">
                                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                    <button type="submit" class="btn btn-peligro" style="padding: 6px 10px; font-size: 0.85rem;">
                                                        Eliminar
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>