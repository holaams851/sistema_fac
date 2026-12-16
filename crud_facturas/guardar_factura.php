<?php
include '../conexion.php'; 
include '../funciones.php'; 

$id_factura = ($_POST['id_factura'] ?? '');
$id_factura = sprintf("%04d", $id_factura); // Formatear a 4 dígitos con ceros a la izquierda
if($id_factura === '0000' || !is_numeric($id_factura) || (int)$id_factura <= 0 || (int)$id_factura > 9999) {
    header("Location: crear_factura.php?error=invalid_id");
    exit;
}
$id_cliente = (int)($_POST['id_cliente'] ?? 0);
$fecha = $conn->real_escape_string($_POST['fecha'] ?? '');
$total = isset($_POST['total']) ? (float)$_POST['total'] : 0.0;
$no_equipos = empty($_POST['equipos']['id']) || count(array_filter($_POST['equipos']['id'])) == 0;
$no_desc = empty($_POST['descripciones']['descripcion']) || count(array_filter($_POST['descripciones']['descripcion'])) == 0;

// 1. Manejo de errores de datos faltantes (Redirección)
if ($id_cliente <= 0 || empty($fecha)) {
    header("Location: crear_factura.php?error=datos_faltantes");
    exit;
}

// 2. Obtención del nombre del cliente
$result_nombre = $conn->query("SELECT nombre FROM Clientes WHERE id_cliente = $id_cliente");
if ($result_nombre && $result_nombre->num_rows > 0) {
    $nombre_cliente = $conn->real_escape_string($result_nombre->fetch_assoc()['nombre'] ?? 'Cliente Desconocido');
} else {
    $nombre_cliente = 'Cliente no encontrado';
}

// 3. Manejo de error de equipos faltantes
if ($no_equipos && $no_desc) {
    header("Location: crear_factura.php?error=no_equipos_desc");
    exit;
}

// 4. Insertar Factura (Cabecera)
try {
    $sql_factura = "INSERT INTO Facturas (id_factura, id_cliente, nombre, fecha) VALUES ('$id_factura', $id_cliente, '$nombre_cliente', '$fecha')";
    if (!$conn->query($sql_factura)) {
        // Si falla la inserción, redirigimos con error
        header("Location: crear_factura.php?error=db_factura");
        exit;
    }   
} catch (mysqli_sql_exception $e) {
    header("Location: crear_factura.php?error=db_factura");
    exit;
}


// 5. Insertar Detalle de Factura
// Equipos y servicios se leen por separado para que ninguno dependa del otro
$lineas = [];
foreach ($_POST['equipos']['id'] ?? [] as $i => $id) {
    if ((int)$id <= 0) continue;
    $lineas[] = [
        'id_equipo' => (int)$id,
        'nombre' => $conn->real_escape_string($_POST['equipos']['nombre'][$i] ?? ''),
        'cantidad' => (float)($_POST['equipos']['cantidad'][$i] ?? 0),
        'precio' => (float)($_POST['equipos']['precio'][$i] ?? 0),
        'subtotal' => (float)($_POST['equipos']['subtotal'][$i] ?? 0),
        'mano_de_obra' => 0.0,
        'descripcion' => '-',
    ];
}

$n = 0;
foreach ($_POST['descripciones']['descripcion'] ?? [] as $i => $texto) {
    $texto = trim($texto);
    $mano = (float)($_POST['descripciones']['mano_de_obra'][$i] ?? 0);
    if ($texto === '' && $mano == 0) continue;

    // Usa la línea de un equipo si queda alguna libre; si no, crea una propia
    if (!isset($lineas[$n])) {
        $lineas[$n] = ['id_equipo' => 'NULL', 'nombre' => '-', 'cantidad' => 0,
                       'precio' => 0, 'subtotal' => 0];
    }
    $lineas[$n]['mano_de_obra'] = $mano;
    $lineas[$n]['descripcion'] = $texto === '' ? 'Mano de obra' : $conn->real_escape_string($texto);
    $n++;
}

foreach ($lineas as $l) {
    $conn->query("INSERT INTO Detalle_Factura (id_factura, cantidad, precio_unitario, id_equipo, nombre_equipo, subtotal, mano_de_obra, descripcion)
                  VALUES ('$id_factura', '{$l['cantidad']}', '{$l['precio']}', {$l['id_equipo']}, '{$l['nombre']}', '{$l['subtotal']}', '{$l['mano_de_obra']}', '{$l['descripcion']}')");
}

$conn->query("UPDATE Detalle_Factura SET total = $total WHERE id_factura = '$id_factura'");
$conn->close();

// --- REDIRECCIÓN INMEDIATA AL DASHBOARD ---
header("Location: ../index.php?msg=factura_guardada");
exit;
?>