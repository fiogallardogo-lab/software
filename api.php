<?php
// api.php - Backend Completo Dulce Bom (CORREGIDO Y MEJORADO)
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

// Configuración de errores para evitar que rompan el JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);

// CAMBIA ESTO CON LOS DATOS DE TU HOSTING
$host = "localhost";
$db_name = "dulcebom_db";  
$username = "root";     
$password = "";            

try {
    $conn = new PDO("mysql:host=" . $host . ";dbname=" . $db_name, $username, $password);
    $conn->exec("set names utf8");
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $exception) {
    echo json_encode(["status" => "error", "message" => "Error de conexión BD: " . $exception->getMessage()]);
    exit();
}

// Recibir datos JSON
$input = file_get_contents("php://input");
$data = json_decode($input);
$action = isset($_GET['action']) ? $_GET['action'] : '';

function registrarAuditoria($conn, $usuario, $accion, $detalle) {
    try {
        $stmt = $conn->prepare("INSERT INTO auditoria (usuario, accion, detalle) VALUES (?, ?, ?)");
        $stmt->execute([$usuario, $accion, $detalle]);
    } catch (Exception $e) {
        // Ignorar error de auditoría para no bloquear el proceso principal
    }
}

// Router de acciones
switch($action) {
    
    // --- USUARIOS Y AUTENTICACIÓN ---
    case 'login':
        try {
            $stmt = $conn->prepare("SELECT * FROM usuarios WHERE correo = ?");
            $stmt->execute([$data->correo]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if($user && password_verify($data->password, $user['password'])) {
                // Resetear contador de intentos fallidos
                $resetStmt = $conn->prepare("UPDATE usuarios SET intentos_fallidos = 0 WHERE id_usuario = ?");
                $resetStmt->execute([$user['id_usuario']]);
                
                registrarAuditoria($conn, $user['nombre'], 'LOGIN', 'Ingreso al sistema');
                echo json_encode(["status" => "success", "user" => $user]);
            } else {
                // Incrementar intentos fallidos
                if($user) {
                    $intentos = $user['intentos_fallidos'] + 1;
                    $updateStmt = $conn->prepare("UPDATE usuarios SET intentos_fallidos = ? WHERE id_usuario = ?");
                    $updateStmt->execute([$intentos, $user['id_usuario']]);
                    
                    if($intentos >= 3) {
                        echo json_encode(["status" => "error", "message" => "Cuenta bloqueada por múltiples intentos fallidos. Recupera tu contraseña."]);
                        exit();
                    }
                }
                echo json_encode(["status" => "error", "message" => "Credenciales incorrectas"]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error: " . $e->getMessage()]);
        }
        break;

    case 'register':
        try {
            // Verificar si el correo existe
            $check = $conn->prepare("SELECT id_usuario FROM usuarios WHERE correo = ?");
            $check->execute([$data->correo]);
            if($check->rowCount() > 0){
                echo json_encode(["status" => "error", "message" => "El correo ya está registrado."]);
            } else {
                // Encriptar contraseña
                $hashedPassword = password_hash($data->password, PASSWORD_DEFAULT);
                
                $sql = "INSERT INTO usuarios (nombre, correo, password, intentos_fallidos) VALUES (?, ?, ?, 0)";
                $stmt = $conn->prepare($sql);
                if($stmt->execute([$data->nombre, $data->correo, $hashedPassword])) {
                    registrarAuditoria($conn, $data->nombre, 'REGISTRO', 'Nuevo usuario registrado');
                    echo json_encode(["status" => "success"]);
                } else {
                    echo json_encode(["status" => "error", "message" => "No se pudo registrar."]);
                }
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    case 'recover_password':
        try {
            $check = $conn->prepare("SELECT id_usuario, nombre FROM usuarios WHERE correo = ?");
            $check->execute([$data->correo]);
            $user = $check->fetch(PDO::FETCH_ASSOC);
            
            if($user) {
                // Encriptar nueva contraseña
                $hashedPassword = password_hash($data->password, PASSWORD_DEFAULT);
                
                $sql = "UPDATE usuarios SET password = ?, intentos_fallidos = 0 WHERE correo = ?";
                $stmt = $conn->prepare($sql);
                if($stmt->execute([$hashedPassword, $data->correo])) {
                    registrarAuditoria($conn, $user['nombre'], 'RECUPERACION', 'Cambio de contraseña');
                    echo json_encode(["status" => "success"]);
                } else {
                    echo json_encode(["status" => "error", "message" => "Error al actualizar."]);
                }
            } else {
                echo json_encode(["status" => "error", "message" => "El correo no existe."]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    // --- DASHBOARD Y DATOS GENERALES ---
    case 'get_dashboard_stats':
        $stmt1 = $conn->query("SELECT SUM(monto_total) as total FROM recibos");
        $ingresos = $stmt1->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        $stmt2 = $conn->query("SELECT COUNT(*) as total FROM recibos");
        $pedidos = $stmt2->fetch(PDO::FETCH_ASSOC)['total'];

        $stmt3 = $conn->query("SELECT c.nombre, COUNT(r.id_recibo) as pedidos, SUM(r.monto_total) as total_comprado FROM clientes c LEFT JOIN recibos r ON c.id_cliente = r.id_cliente GROUP BY c.id_cliente ORDER BY total_comprado DESC LIMIT 5");
        $top = $stmt3->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode(["ingresos" => number_format($ingresos, 2), "pendientes" => $pedidos, "top_clientes" => $top]);
        break;

    case 'get_clientes':
        $stmt = $conn->prepare("SELECT * FROM clientes ORDER BY id_cliente DESC");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        break;

    case 'create_cliente':
        try {
            $check = $conn->prepare("SELECT id_cliente FROM clientes WHERE correo = ?");
            $check->execute([$data->correo]);
            if($check->rowCount() > 0) {
                echo json_encode(["status" => "error", "message" => "El correo del cliente ya existe."]);
            } else {
                $sql = "INSERT INTO clientes (nombre, correo, telefono, direccion) VALUES (?, ?, ?, ?)";
                $stmt = $conn->prepare($sql);
                if($stmt->execute([$data->nombre, $data->correo, $data->telefono, $data->direccion])) {
                    registrarAuditoria($conn, $data->usuario_actual, 'CREAR_CLIENTE', "Nuevo cliente: " . $data->nombre);
                    echo json_encode(["status" => "success"]);
                } else {
                    echo json_encode(["status" => "error", "message" => "Error al crear cliente."]);
                }
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    case 'get_cliente_single':
        $stmt = $conn->prepare("SELECT * FROM clientes WHERE id_cliente = ?");
        $stmt->execute([$_GET['id']]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        break;

    case 'update_cliente':
        try {
            $sql = "UPDATE clientes SET nombre=?, correo=?, telefono=?, direccion=? WHERE id_cliente=?";
            $stmt = $conn->prepare($sql);
            if($stmt->execute([$data->nombre, $data->correo, $data->telefono, $data->direccion, $data->id])) {
                registrarAuditoria($conn, $data->usuario_actual, 'EDITAR_CLIENTE', "Editó cliente: " . $data->nombre);
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error", "message" => "No se pudo actualizar."]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    case 'get_mensajes':
        $stmt = $conn->prepare("SELECT * FROM mensajes");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        break;

    // --- GESTIÓN DE MENSAJES PERSONALIZADOS (NUEVO) ---
    case 'create_mensaje':
        try {
            $sql = "INSERT INTO mensajes (texto) VALUES (?)";
            $stmt = $conn->prepare($sql);
            if($stmt->execute([$data->texto])) {
                registrarAuditoria($conn, $data->usuario_actual, 'CREAR_MENSAJE', "Nuevo mensaje: " . substr($data->texto, 0, 50));
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Error al crear mensaje."]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    case 'delete_mensaje':
        try {
            $stmt = $conn->prepare("DELETE FROM mensajes WHERE id_mensaje = ?");
            if($stmt->execute([$data->id])) {
                registrarAuditoria($conn, $data->usuario_actual, 'ELIMINAR_MENSAJE', "Eliminó mensaje #" . $data->id);
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Error al eliminar."]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        break;

    // --- VENTAS Y RECIBOS ---
    case 'get_pedidos':
        $sql = "SELECT r.id_recibo, r.fecha_emision, c.nombre, r.modelo_torta, r.monto_total 
                FROM recibos r JOIN clientes c ON r.id_cliente = c.id_cliente 
                ORDER BY r.id_recibo DESC LIMIT 50";
        $stmt = $conn->prepare($sql);
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        break;

    case 'get_pedido_single':
        $stmt = $conn->prepare("SELECT r.*, c.nombre as cliente_nombre FROM recibos r JOIN clientes c ON r.id_cliente = c.id_cliente WHERE id_recibo = ?");
        $stmt->execute([$_GET['id']]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        break;

    case 'guardar_recibo':
        $sql = "INSERT INTO recibos (id_cliente, modelo_torta, monto_total, descuento, mensaje_personalizado, codigo_qr) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if($stmt->execute([$data->id_cliente, $data->modelo, $data->total, $data->descuento, $data->mensaje, $data->qr])) {
            $newId = $conn->lastInsertId();
            registrarAuditoria($conn, $data->usuario_actual, 'CREAR_PEDIDO', "Nuevo pedido #$newId");
            echo json_encode(["status" => "success", "id" => $newId]);
        } else {
            echo json_encode(["status" => "error"]);
        }
        break;

    case 'update_recibo':
        $sql = "UPDATE recibos SET id_cliente=?, modelo_torta=?, monto_total=?, descuento=?, mensaje_personalizado=?, codigo_qr=? WHERE id_recibo=?";
        $stmt = $conn->prepare($sql);
        if($stmt->execute([$data->id_cliente, $data->modelo, $data->total, $data->descuento, $data->mensaje, $data->qr, $data->id_recibo])) {
            registrarAuditoria($conn, $data->usuario_actual, 'EDITAR_PEDIDO', "Modificó pedido #" . $data->id_recibo);
            echo json_encode(["status" => "success"]);
        } else {
            echo json_encode(["status" => "error"]);
        }
        break;

    case 'update_qr':
        try {
            $sql = "UPDATE recibos SET codigo_qr = ? WHERE id_recibo = ?";
            $stmt = $conn->prepare($sql);
            if($stmt->execute([$data->qr, $data->id_recibo])) {
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error"]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    case 'delete_pedido':
        try {
            // Primero obtener información del pedido para auditoría
            $stmtInfo = $conn->prepare("SELECT id_recibo, modelo_torta FROM recibos WHERE id_recibo = ?");
            $stmtInfo->execute([$data->id]);
            $pedidoInfo = $stmtInfo->fetch(PDO::FETCH_ASSOC);
            
            $stmt = $conn->prepare("DELETE FROM recibos WHERE id_recibo = ?");
            if($stmt->execute([$data->id])) {
                registrarAuditoria($conn, $data->usuario, 'ELIMINAR_PEDIDO', "Eliminó pedido #" . $data->id . " - " . ($pedidoInfo['modelo_torta'] ?? 'N/A'));
                echo json_encode(["status" => "success"]);
            } else {
                echo json_encode(["status" => "error"]);
            }
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        break;

    // --- REPORTES (NUEVO) ---
    case 'get_reportes':
        try {
            $fechaInicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : '';
            $fechaFin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : '';
            
            if($fechaInicio && $fechaFin) {
                $sql = "SELECT r.id_recibo, r.fecha_emision, c.nombre, c.telefono, r.modelo_torta, r.monto_total, r.descuento 
                        FROM recibos r 
                        JOIN clientes c ON r.id_cliente = c.id_cliente 
                        WHERE DATE(r.fecha_emision) BETWEEN ? AND ?
                        ORDER BY r.fecha_emision DESC";
                $stmt = $conn->prepare($sql);
                $stmt->execute([$fechaInicio, $fechaFin]);
            } else {
                $sql = "SELECT r.id_recibo, r.fecha_emision, c.nombre, c.telefono, r.modelo_torta, r.monto_total, r.descuento 
                        FROM recibos r 
                        JOIN clientes c ON r.id_cliente = c.id_cliente 
                        ORDER BY r.fecha_emision DESC LIMIT 100";
                $stmt = $conn->prepare($sql);
                $stmt->execute();
            }
            
            $reportes = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Calcular totales
            $totalVentas = 0;
            $totalDescuentos = 0;
            foreach($reportes as $r) {
                $totalVentas += $r['monto_total'];
                $totalDescuentos += $r['descuento'];
            }
            
            echo json_encode([
                "status" => "success",
                "reportes" => $reportes,
                "total_ventas" => number_format($totalVentas, 2),
                "total_descuentos" => number_format($totalDescuentos, 2),
                "cantidad" => count($reportes)
            ]);
        } catch(Exception $e) {
            echo json_encode(["status" => "error", "message" => "Error: " . $e->getMessage()]);
        }
        break;

    // --- AUDITORÍA ---
    case 'get_auditoria':
        $stmt = $conn->prepare("SELECT * FROM auditoria ORDER BY fecha DESC LIMIT 50");
        $stmt->execute();
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Acción no válida o no especificada"]);
        break;
}
?>