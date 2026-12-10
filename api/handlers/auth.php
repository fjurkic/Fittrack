<?php

function auth_register(): void
{
    $b = request_body();
    $first = trim($b['firstName'] ?? '');
    $last = trim($b['lastName'] ?? '');
    $email = strtolower(trim($b['email'] ?? ''));
    $pass = (string)($b['password'] ?? '');

    if ($first === '' || $last === '' || mb_strlen($first) > 50 || mb_strlen($last) > 50) {
        error_response('Ime i prezime su obavezni (najviše 50 znakova).', 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        error_response('Unesite ispravnu e-mail adresu.', 422);
    }
    if (strlen($pass) < 8 || !preg_match('/\d/', $pass) || !preg_match('/[A-Za-z]/', $pass)) {
        error_response('Zaporka mora imati barem 8 znakova, uključujući slovo i broj.', 422);
    }

    $check = db()->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$email]);
    if ($check->fetch()) {
        error_response('Korisnik s tom e-mail adresom već postoji.', 409);
    }

    // Registracijom se uvijek dobiva uloga USER; ADMIN dodjeljuje administrator.
    $stmt = db()->prepare('INSERT INTO users (first_name, last_name, email, password_hash, role) VALUES (?, ?, ?, ?, \'USER\')');
    $stmt->execute([$first, $last, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    $id = (int)db()->lastInsertId();

    $user = fetch_user($id);
    start_user_session($user);
    log_action($id, 'REGISTRACIJA', "Novi korisnik: $email");
    json_response(['user' => public_user($user)], 201);
}

function auth_login(): void
{
    $b = request_body();
    $email = strtolower(trim($b['email'] ?? ''));
    $pass = (string)($b['password'] ?? '');

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($pass, $user['password_hash'])) {
        log_action($user ? (int)$user['id'] : null, 'NEUSPJELA_PRIJAVA', "E-mail: $email");
        error_response('Pogrešan e-mail ili zaporka.', 401);
    }

    start_user_session($user);
    log_action((int)$user['id'], 'PRIJAVA', 'Uspješna prijava');
    json_response(['user' => public_user($user)]);
}

function auth_logout(): void
{
    $id = current_user_id();
    if ($id !== null) {
        log_action($id, 'ODJAVA', 'Korisnik se odjavio');
    }
    $_SESSION = [];
    session_destroy();
    json_response(['message' => 'Odjavljeni ste.']);
}

function auth_me(): void
{
    $id = current_user_id();
    if ($id === null) {
        json_response(['user' => null]);
    }
    $user = fetch_user($id);
    if (!$user) {
        $_SESSION = [];
        json_response(['user' => null]);
    }
    $_SESSION['role'] = $user['role']; // uloga se mogla promijeniti
    json_response(['user' => public_user($user)]);
}

function start_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['role'] = $user['role'];
}

function fetch_user(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}
