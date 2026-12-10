<?php

const EXERCISE_CATEGORIES = ['Snaga', 'Kardio', 'Fleksibilnost'];

function format_exercise(array $e): array
{
    return [
        'id' => (int)$e['id'],
        'name' => $e['name'],
        'category' => $e['category'],
        'muscleGroup' => $e['muscle_group'],
        'description' => $e['description'],
        'usageCount' => isset($e['usage_count']) ? (int)$e['usage_count'] : 0,
    ];
}

function exercises_list(): void
{
    require_login();
    $sql = 'SELECT e.*, (SELECT COUNT(*) FROM workout_exercises we WHERE we.exercise_id = e.id) AS usage_count
            FROM exercises e';
    $params = [];
    $cat = $_GET['category'] ?? '';
    if (in_array($cat, EXERCISE_CATEGORIES, true)) {
        $sql .= ' WHERE e.category = ?';
        $params[] = $cat;
    }
    $sql .= ' ORDER BY e.category, e.name';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    json_response(['exercises' => array_map('format_exercise', $stmt->fetchAll())]);
}

function exercises_get(int $id, int $status = 200): void
{
    require_login();
    $stmt = db()->prepare('SELECT * FROM exercises WHERE id = ?');
    $stmt->execute([$id]);
    $e = $stmt->fetch();
    if (!$e) error_response('Vježba nije pronađena.', 404);
    json_response(['exercise' => format_exercise($e)], $status);
}

function validate_exercise(array $b): array
{
    $name = trim($b['name'] ?? '');
    $cat = $b['category'] ?? '';
    $muscle = trim($b['muscleGroup'] ?? '');
    $desc = trim($b['description'] ?? '');
    if ($name === '' || mb_strlen($name) > 80) error_response('Naziv je obavezan (najviše 80 znakova).', 422);
    if (!in_array($cat, EXERCISE_CATEGORIES, true)) error_response('Odaberite ispravnu kategoriju.', 422);
    if ($muscle === '' || mb_strlen($muscle) > 60) error_response('Mišićna skupina je obavezna.', 422);
    if ($desc === '') error_response('Opis je obavezan.', 422);
    return [$name, $cat, $muscle, $desc];
}

function exercises_create(): void
{
    $uid = require_admin();
    [$name, $cat, $muscle, $desc] = validate_exercise(request_body());
    try {
        $stmt = db()->prepare('INSERT INTO exercises (name, category, muscle_group, description) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $cat, $muscle, $desc]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') error_response('Vježba s tim nazivom već postoji.', 409);
        throw $e;
    }
    $id = (int)db()->lastInsertId();
    log_action($uid, 'VJEZBA_DODANA', $name);
    exercises_get($id, 201);
}

function exercises_update(int $id): void
{
    $uid = require_admin();
    [$name, $cat, $muscle, $desc] = validate_exercise(request_body());
    try {
        $stmt = db()->prepare('UPDATE exercises SET name = ?, category = ?, muscle_group = ?, description = ? WHERE id = ?');
        $stmt->execute([$name, $cat, $muscle, $desc, $id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') error_response('Vježba s tim nazivom već postoji.', 409);
        throw $e;
    }
    log_action($uid, 'VJEZBA_UREDENA', "#$id $name");
    exercises_get($id);
}

function exercises_delete(int $id): void
{
    $uid = require_admin();
    try {
        $stmt = db()->prepare('DELETE FROM exercises WHERE id = ?');
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            error_response('Vježba se koristi u postojećim treninzima i ne može se obrisati.', 409);
        }
        throw $e;
    }
    if ($stmt->rowCount() === 0) error_response('Vježba nije pronađena.', 404);
    log_action($uid, 'VJEZBA_OBRISANA', "#$id");
    json_response(['message' => 'Vježba je obrisana.']);
}
