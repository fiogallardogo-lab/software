<?php
// ticket.php - Vista de Recibo Público (CORREGIDO)

// DATOS DE CONEXIÓN
$host = "localhost";
$db_name = "dulcebom_db";  
$username = "root";     
$password = "";            

try {
    $conn = new PDO("mysql:host=$host;dbname=$db_name", $username, $password);
    $conn->exec("set names utf8");
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) { 
    die("Error de conexión a Base de Datos"); 
}

$id = isset($_GET['id']) ? $_GET['id'] : 0;

// Buscar datos del recibo
$stmt = $conn->prepare("SELECT r.*, c.nombre, c.telefono, c.direccion 
                        FROM recibos r 
                        JOIN clientes c ON r.id_cliente = c.id_cliente 
                        WHERE r.id_recibo = ?");
$stmt->execute([$id]);
$recibo = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$recibo) { 
    die("Recibo no encontrado"); 
}

// Generar el enlace QR automáticamente basado en la URL actual
$protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
$dominio = $_SERVER['HTTP_HOST'];
$script = $_SERVER['PHP_SELF'];
$enlaceReal = "$protocol://$dominio$script?id=$id";

// Limpiamos la variable para pasársela a Javascript
$qrParaJS = $enlaceReal;
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibo #<?php echo $recibo['id_recibo']; ?> - Dulce Bom</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

    <style>
        body { 
            background-color: #f4f7f6; 
            font-family: 'Segoe UI', sans-serif; 
            display: flex; 
            justify-content: center; 
            padding: 20px; 
            min-height: 100vh;
            align-items: center;
        }
        
        .recibo-container {
            background: white; 
            border: 2px dashed #198754; 
            padding: 40px; 
            width: 100%; 
            max-width: 500px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.1); 
            border-radius: 10px;
            position: relative; 
        }
        
        .recibo-header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #eee;
            padding-bottom: 20px;
            margin-top: 10px;
        }
        
        .recibo-title { 
            color: #0b4d2a; 
            font-weight: 900; 
            font-size: 1.8rem; 
            margin: 0; 
            letter-spacing: 2px;
        }
        
        .recibo-subtitle {
            color: #777;
            font-size: 0.9rem;
            text-transform: uppercase;
            margin-top: 5px;
        }
        
        .section-title { 
            font-size: 0.8rem; 
            color: #999; 
            font-weight: bold; 
            text-transform: uppercase; 
            margin-bottom: 5px;
        }
        
        .recibo-data { 
            font-size: 1.1rem; 
            color: #333; 
            font-weight: 500; 
            border-bottom: 1px solid #f5f5f5; 
            margin-bottom: 15px; 
            padding-bottom: 5px;
        }
        
        .total-section {
            background-color: #f9f9f9;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
        }
        
        .total-row { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 10px;
        }
        
        .final-total { 
            font-size: 1.5rem; 
            font-weight: 900; 
            color: #0b4d2a; 
        }
        
        .mensaje-personalizado {
            font-style: italic;
            text-align: center;
            color: #666;
            margin: 20px 0;
            padding: 15px;
            background: #f0fdf4;
            border-radius: 8px;
            border-left: 4px solid #198754;
        }
        
        /* QR FLOTANTE */
        #qrcode {
            position: absolute;
            top: 25px;
            right: 25px;
            width: 80px; 
            height: 80px;
            z-index: 9999;
            background: white;
            padding: 5px;
            border-radius: 5px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        #qrcode img { 
            width: 100%; 
            height: auto; 
        }
        
        .btn-print {
            margin-top: 20px;
        }

        @media print {
            body { 
                background-color: white; 
                padding: 0;
            }
            .recibo-container { 
                box-shadow: none; 
                border: 2px solid #000; 
                max-width: 100%;
            }
            .btn-print { 
                display: none; 
            }
        }
    </style>
</head>
<body>

    <div class="recibo-container">
        
        <div id="qrcode"></div>

        <div class="recibo-header">
            <h1 class="recibo-title">DULCE BOM</h1>
            <div class="recibo-subtitle">Recibo de Venta Electrónico</div>
            <div class="small text-muted mt-2">
                <i class="bi bi-calendar3"></i> <?php echo $recibo['fecha_emision']; ?>
            </div>
            <div class="small text-muted">
                <i class="bi bi-receipt"></i> Recibo #<?php echo $recibo['id_recibo']; ?>
            </div>
        </div>

        <div class="section-title"><i class="bi bi-person-circle"></i> CLIENTE</div>
        <div class="recibo-data"><?php echo $recibo['nombre']; ?></div>

        <div class="row">
            <div class="col-6">
                <div class="section-title"><i class="bi bi-telephone"></i> CONTACTO</div>
                <div class="recibo-data small"><?php echo $recibo['telefono']; ?></div>
            </div>
            <div class="col-6">
                <div class="section-title"><i class="bi bi-geo-alt"></i> DIRECCIÓN</div>
                <div class="recibo-data small"><?php echo $recibo['direccion']; ?></div>
            </div>
        </div>

        <div class="section-title"><i class="bi bi-cake2"></i> PRODUCTO</div>
        <div class="recibo-data"><?php echo $recibo['modelo_torta']; ?></div>

        <div class="total-section">
            <div class="total-row text-muted">
                <span>Subtotal</span>
                <span>S/ <?php echo number_format($recibo['monto_total'] + $recibo['descuento'], 2); ?></span>
            </div>
            <?php if($recibo['descuento'] > 0): ?>
            <div class="total-row text-danger">
                <span><i class="bi bi-tag"></i> Descuento</span>
                <span>- S/ <?php echo number_format($recibo['descuento'], 2); ?></span>
            </div>
            <?php endif; ?>
            <hr>
            <div class="total-row">
                <span class="fs-5 fw-bold">TOTAL PAGADO</span>
                <span class="final-total">S/ <?php echo number_format($recibo['monto_total'], 2); ?></span>
            </div>
        </div>

        <?php if(!empty($recibo['mensaje_personalizado'])): ?>
        <div class="mensaje-personalizado">
            <i class="bi bi-chat-quote"></i> "<?php echo $recibo['mensaje_personalizado']; ?>"
        </div>
        <?php endif; ?>

        <div class="text-center">
            <button onclick="window.print()" class="btn btn-success btn-lg btn-print shadow">
                <i class="bi bi-printer-fill me-2"></i> Descargar / Imprimir
            </button>
            <div class="small text-muted mt-3">
                <i class="bi bi-shield-check"></i> Recibo verificado y seguro
            </div>
        </div>
    </div>

    <script>
        // Obtenemos el ENLACE generado por PHP
        var linkQR = "<?php echo $qrParaJS; ?>";
        
        var container = document.getElementById("qrcode");
        
        if(container && linkQR) {
            container.innerHTML = ""; 
            new QRCode(container, {
                text: linkQR,
                width: 80,
                height: 80,
                colorDark : "#0b4d2a",
                colorLight : "#ffffff",
                correctLevel : QRCode.CorrectLevel.M
            });
        }
    </script>
</body>
</html>