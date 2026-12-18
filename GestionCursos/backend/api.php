<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'conexion.php';

// --- GESTIÓN DE TOKENS JWT ---
class JWT {
    private static $clave = "MiClaveSecreta_GestionCursos_2026";

    public static function crear($datos) {
        $header = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $datos['exp'] = time() + (60 * 60 * 4);
        $payload = self::b64(json_encode($datos));
        $firma = self::b64(hash_hmac('sha256', "$header.$payload", self::$clave, true));
        return "$header.$payload.$firma";
    }

    public static function validar() {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $auth = $headers['Authorization'] ?? $headers['authorization'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (!preg_match('/Bearer\s(\S+)/', $auth, $m)) {
            responder(401, ["error" => "Acceso denegado: falta el token"]);
        }

        $partes = explode('.', $m[1]);
        if (count($partes) !== 3) responder(401, ["error" => "Token inválido"]);

        [$h, $p, $f] = $partes;
        $firmaValida = self::b64(hash_hmac('sha256', "$h.$p", self::$clave, true));

        if (!hash_equals($firmaValida, $f)) responder(401, ["error" => "Firma inválida"]);

        $payload = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        if (($payload['exp'] ?? 0) < time()) responder(401, ["error" => "El token ha expirado"]);
    }

    private static function b64($str) {
        return rtrim(strtr(base64_encode($str), '+/', '-_'), '=');
    }
}

function responder($codigo, $data) {
    http_response_code($codigo);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$db = Conexion::conectar();
$recurso = $_GET['recurso'] ?? '';
$id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;
$metodo = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents("php://input"), true) ?? [];

// --- RUTA PÚBLICA: LOGIN ---
if ($recurso === 'login' && $metodo === 'POST') {
    if (($input['usuario'] ?? '') === 'admin' && ($input['clave'] ?? '') === '123456') {
        responder(200, ["token" => JWT::crear(["usuario" => "admin"])]);
    }
    responder(401, ["error" => "Usuario o contraseña incorrectos"]);
}

// --- RUTAS PROTEGIDAS CON JWT ---
JWT::validar();

switch ($recurso) {
    case 'cursos':
        if ($metodo === 'GET') {
            responder(200, $db->query("SELECT * FROM Cursos ORDER BY curso_id DESC")->fetchAll());
        }
        if ($metodo === 'POST') {
            if (empty($input['nombre']) || empty($input['fecha_inicio']) || empty($input['fecha_fin'])) {
                responder(400, ["error" => "Completa los campos obligatorios del curso"]);
            }
            $stmt = $db->prepare("INSERT INTO Cursos (nombre, descripcion, fecha_inicio, fecha_fin) VALUES (?, ?, ?, ?)");
            $stmt->execute([$input['nombre'], $input['descripcion'] ?? '', $input['fecha_inicio'], $input['fecha_fin']]);
            responder(201, ["mensaje" => "Curso creado"]);
        }
        if ($metodo === 'DELETE' && $id) {
            $db->prepare("DELETE FROM Cursos WHERE curso_id = ?")->execute([$id]);
            responder(200, ["mensaje" => "Curso eliminado"]);
        }
        break;

    case 'estudiantes':
        if ($metodo === 'GET') {
            responder(200, $db->query("SELECT * FROM Estudiantes ORDER BY estudiante_id DESC")->fetchAll());
        }
        if ($metodo === 'POST') {
            if (empty($input['nombre']) || empty($input['apellido']) || empty($input['email']) || empty($input['fecha_nacimiento'])) {
                responder(400, ["error" => "Todos los datos del estudiante son obligatorios"]);
            }
            try {
                $stmt = $db->prepare("INSERT INTO Estudiantes (nombre, apellido, email, fecha_nacimiento) VALUES (?, ?, ?, ?)");
                $stmt->execute([$input['nombre'], $input['apellido'], $input['email'], $input['fecha_nacimiento']]);
                responder(201, ["mensaje" => "Estudiante registrado"]);
            } catch (PDOException $e) {
                responder(409, ["error" => "El correo electrónico ya está registrado"]);
            }
        }
        if ($metodo === 'DELETE' && $id) {
            $db->prepare("DELETE FROM Estudiantes WHERE estudiante_id = ?")->execute([$id]);
            responder(200, ["mensaje" => "Estudiante eliminado"]);
        }
        break;

    case 'inscripciones':
        if ($metodo === 'GET') {
            $sql = "SELECT i.inscripcion_id, i.fecha_inscripcion, c.nombre AS curso, 
                           CONCAT(e.nombre, ' ', e.apellido) AS estudiante, e.email
                    FROM Inscripciones i
                    INNER JOIN Cursos c ON i.curso_id = c.curso_id
                    INNER JOIN Estudiantes e ON i.estudiante_id = e.estudiante_id
                    ORDER BY i.fecha_inscripcion DESC";
            responder(200, $db->query($sql)->fetchAll());
        }
        if ($metodo === 'POST') {
            if (empty($input['curso_id']) || empty($input['estudiante_id'])) {
                responder(400, ["error" => "Selecciona un curso y un estudiante"]);
            }
            try {
                $stmt = $db->prepare("INSERT INTO Inscripciones (curso_id, estudiante_id) VALUES (?, ?)");
                $stmt->execute([$input['curso_id'], $input['estudiante_id']]);
                responder(201, ["mensaje" => "Inscripción realizada"]);
            } catch (PDOException $e) {
                responder(409, ["error" => "El estudiante ya está inscrito en este curso"]);
            }
        }
        if ($metodo === 'DELETE' && $id) {
            $db->prepare("DELETE FROM Inscripciones WHERE inscripcion_id = ?")->execute([$id]);
            responder(200, ["mensaje" => "Inscripción cancelada"]);
        }
        break;

    default:
        responder(404, ["error" => "Endpoint no encontrado"]);
}

