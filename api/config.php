<?php
// Postavke baze podataka (zadane XAMPP postavke)
const DB_HOST = 'localhost';
const DB_NAME = 'fittrack';
const DB_USER = 'root';
const DB_PASS = '';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

header('Content-Type: application/json; charset=utf-8');

/** Vraća PDO konekciju (jedna po zahtjevu). */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        seed_default_data($pdo);
    }
    return $pdo;
}

/** Pri prvom pokretanju kreira dva korisnička profila (ADMIN i USER) i primjer treninga. */
function seed_default_data(PDO $pdo): void
{
    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
        return;
    }
    $ins = $pdo->prepare('INSERT INTO users (first_name, last_name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $ins->execute(['Marko', 'Horvat', 'admin@fittrack.hr', password_hash('Admin123!', PASSWORD_DEFAULT), 'ADMIN']);
    $ins->execute(['Ivana', 'Kovač', 'korisnik@fittrack.hr', password_hash('Korisnik123!', PASSWORD_DEFAULT), 'USER']);
    $userId = (int)$pdo->lastInsertId();

    $ex = $pdo->query('SELECT id, name FROM exercises')->fetchAll(PDO::FETCH_KEY_PAIR);
    $byName = array_flip($ex);
    $samples = [
        ['Trening nogu', date('Y-m-d', strtotime('-5 days')), 60, 'Osjećaj odličan, sljedeći put +5 kg na čučnju.',
            [['Čučanj sa šipkom', 4, 8, 60], ['Iskoraci', 3, 12, 16], ['Istezanje stražnje lože', 2, 30, 0]]],
        ['Gornji dio tijela', date('Y-m-d', strtotime('-3 days')), 50, 'Zgibovi idu sve bolje.',
            [['Potisak s klupe', 4, 10, 35], ['Zgibovi', 3, 6, 0], ['Vojnički potisak', 3, 10, 20]]],
        ['Kardio i trup', date('Y-m-d', strtotime('-1 day')), 40, null,
            [['Trčanje', 1, 25, 0], ['Plank', 3, 45, 0], ['Vijača', 3, 100, 0]]],
    ];
    $insW = $pdo->prepare('INSERT INTO workouts (user_id, title, workout_date, duration_min, notes) VALUES (?, ?, ?, ?, ?)');
    $insI = $pdo->prepare('INSERT INTO workout_exercises (workout_id, exercise_id, sets, reps, weight_kg) VALUES (?, ?, ?, ?, ?)');
    foreach ($samples as [$title, $date, $dur, $notes, $items]) {
        $insW->execute([$userId, $title, $date, $dur, $notes]);
        $wid = (int)$pdo->lastInsertId();
        foreach ($items as [$name, $s, $r, $w]) {
            if (isset($byName[$name])) {
                $insI->execute([$wid, $byName[$name], $s, $r, $w]);
            }
        }
    }
}

/** Šalje JSON odgovor i prekida izvođenje. */
function json_response($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function error_response(string $message, int $status = 400): void
{
    json_response(['error' => $message], $status);
}

/** Čita JSON tijelo zahtjeva. */
function request_body(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}

function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'ADMIN';
}

function require_login(): int
{
    $id = current_user_id();
    if ($id === null) {
        error_response('Morate biti prijavljeni.', 401);
    }
    return $id;
}

function require_admin(): int
{
    $id = require_login();
    if (!is_admin()) {
        error_response('Nemate ovlasti za ovu radnju.', 403);
    }
    return $id;
}

/** Zapis u dnevnik aktivnosti. */
function log_action(?int $userId, string $action, string $details = ''): void
{
    $stmt = db()->prepare('INSERT INTO activity_log (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
    $stmt->execute([$userId, $action, mb_substr($details, 0, 255), $_SERVER['REMOTE_ADDR'] ?? null]);
}

/** Korisnik bez zaporke/hasha - jedino što smije otići klijentu. */
function public_user(array $u): array
{
    return [
        'id' => (int)$u['id'],
        'firstName' => $u['first_name'],
        'lastName' => $u['last_name'],
        'email' => $u['email'],
        'role' => $u['role'],
        'createdAt' => $u['created_at'],
    ];
}
