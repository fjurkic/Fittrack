<?php
/**
 * FitTrack REST API - jedinstvena ulazna točka.
 *
 * Poziv:  api/index.php?path=workouts/5   (radi uvijek)
 *    ili: api/workouts/5                  (uz Apache mod_rewrite i .htaccess)
 *
 * Krajnje točke:
 *   POST   auth/register | auth/login | auth/logout     GET auth/me
 *   GET    exercises[?category=]  | exercises/{id}
 *   POST   exercises  PUT exercises/{id}  DELETE exercises/{id}        (ADMIN)
 *   GET    workouts[?q=]  | workouts/{id}
 *   POST   workouts   PUT workouts/{id}   DELETE workouts/{id}
 *   GET    stats
 *   GET    users (ADMIN) | users/{id}   PUT users/{id}   DELETE users/{id} (ADMIN)
 *   GET    logs (ADMIN)
 */
require __DIR__ . '/config.php';
require __DIR__ . '/handlers/auth.php';
require __DIR__ . '/handlers/exercises.php';
require __DIR__ . '/handlers/workouts.php';
require __DIR__ . '/handlers/users.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = trim($_GET['path'] ?? ($_SERVER['PATH_INFO'] ?? ''), '/');
$parts = $path === '' ? [] : explode('/', $path);
$resource = $parts[0] ?? '';
$sub = $parts[1] ?? null;
$id = ($sub !== null && ctype_digit($sub)) ? (int)$sub : null;

try {
    switch ($resource) {
        case 'auth':
            if ($method === 'POST' && $sub === 'register') auth_register();
            if ($method === 'POST' && $sub === 'login') auth_login();
            if ($method === 'POST' && $sub === 'logout') auth_logout();
            if ($method === 'GET' && $sub === 'me') auth_me();
            break;

        case 'exercises':
            if ($method === 'GET' && $id === null) exercises_list();
            if ($method === 'GET' && $id !== null) exercises_get($id);
            if ($method === 'POST' && $sub === null) exercises_create();
            if ($method === 'PUT' && $id !== null) exercises_update($id);
            if ($method === 'DELETE' && $id !== null) exercises_delete($id);
            break;

        case 'workouts':
            if ($method === 'GET' && $id === null) workouts_list();
            if ($method === 'GET' && $id !== null) workouts_get($id);
            if ($method === 'POST' && $sub === null) workouts_create();
            if ($method === 'PUT' && $id !== null) workouts_update($id);
            if ($method === 'DELETE' && $id !== null) workouts_delete($id);
            break;

        case 'stats':
            if ($method === 'GET') workouts_stats();
            break;

        case 'users':
            if ($method === 'GET' && $id === null) users_list();
            if ($method === 'GET' && $id !== null) users_get($id);
            if ($method === 'PUT' && $id !== null) users_update($id);
            if ($method === 'DELETE' && $id !== null) users_delete($id);
            break;

        case 'logs':
            if ($method === 'GET') logs_list();
            break;
    }
    error_response('Krajnja točka ne postoji: ' . $method . ' /' . $path, 404);
} catch (PDOException $e) {
    error_response('Greška baze podataka. Provjerite je li MySQL pokrenut i baza uvezena (database.sql).', 500);
}
