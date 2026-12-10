<?php

function users_list(): void
{
    require_admin();
    $rows = db()->query('SELECT u.*, (SELECT COUNT(*) FROM workouts w WHERE w.user_id = u.id) AS workout_count
                         FROM users u ORDER BY u.created_at DESC')->fetchAll();
    $users = array_map(function ($u) {
        return public_user($u) + ['workoutCount' => (int)$u['workout_count']];
    }, $rows);
    json_response(['users' => $users]);
}

function users_get(int $id): void
{
    $uid = require_login();
    if ($id !== $uid && !is_admin()) error_response('Nemate ovlasti.', 403);
    $user = fetch_user($id);
    if (!$user) error_response('Korisnik nije pronađen.', 404);
    json_response(['user' => public_user($user)]);
}

/**
 * Korisnik može urediti svoje ime, prezime i zaporku.
 * Administrator može promijeniti ulogu drugog korisnika.
 */
function users_update(int $id): void
{
    $uid = require_login();
    $b = request_body();
    $user = fetch_user($id);
    if (!$user) error_response('Korisnik nije pronađen.', 404);

    if ($id !== $uid) {
        require_admin();
        $role = $b['role'] ?? '';
        if (!in_array($role, ['ADMIN', 'USER'], true)) error_response('Neispravna uloga.', 422);
        db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
        log_action($uid, 'ULOGA_PROMIJENJENA', "{$user['email']} -> $role");
        users_get($id);
    }

    // Uređivanje vlastitog profila
    $first = trim($b['firstName'] ?? '');
    $last = trim($b['lastName'] ?? '');
    if ($first === '' || $last === '' || mb_strlen($first) > 50 || mb_strlen($last) > 50) {
        error_response('Ime i prezime su obavezni (najviše 50 znakova).', 422);
    }
    db()->prepare('UPDATE users SET first_name = ?, last_name = ? WHERE id = ?')->execute([$first, $last, $id]);

    $newPass = (string)($b['newPassword'] ?? '');
    if ($newPass !== '') {
        if (!password_verify((string)($b['currentPassword'] ?? ''), $user['password_hash'])) {
            error_response('Trenutna zaporka nije ispravna.', 422);
        }
        if (strlen($newPass) < 8 || !preg_match('/\d/', $newPass) || !preg_match('/[A-Za-z]/', $newPass)) {
            error_response('Nova zaporka mora imati barem 8 znakova, uključujući slovo i broj.', 422);
        }
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
        log_action($uid, 'ZAPORKA_PROMIJENJENA', '');
    }
    log_action($uid, 'PROFIL_UREDEN', "$first $last");
    users_get($id);
}

function users_delete(int $id): void
{
    $uid = require_admin();
    if ($id === $uid) error_response('Ne možete obrisati vlastiti račun.', 422);
    $user = fetch_user($id);
    if (!$user) error_response('Korisnik nije pronađen.', 404);
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
    log_action($uid, 'KORISNIK_OBRISAN', $user['email']);
    json_response(['message' => 'Korisnik je obrisan.']);
}

function logs_list(): void
{
    require_admin();
    $limit = min(500, max(1, (int)($_GET['limit'] ?? 100)));
    $stmt = db()->prepare("SELECT l.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name, u.email
                           FROM activity_log l LEFT JOIN users u ON u.id = l.user_id
                           ORDER BY l.id DESC LIMIT $limit");
    $stmt->execute();
    $logs = array_map(fn($l) => [
        'id' => (int)$l['id'],
        'user' => $l['user_name'] ? "{$l['user_name']} ({$l['email']})" : '—',
        'action' => $l['action'],
        'details' => $l['details'],
        'ip' => $l['ip_address'],
        'createdAt' => $l['created_at'],
    ], $stmt->fetchAll());
    json_response(['logs' => $logs]);
}
