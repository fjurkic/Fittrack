<?php

/** Dohvaća stavke (vježbe) za zadane treninge, grupirane po ID-u treninga. */
function fetch_workout_items(array $workoutIds): array
{
    if (!$workoutIds) return [];
    $in = implode(',', array_fill(0, count($workoutIds), '?'));
    $stmt = db()->prepare("SELECT we.*, e.name, e.category
                           FROM workout_exercises we JOIN exercises e ON e.id = we.exercise_id
                           WHERE we.workout_id IN ($in) ORDER BY we.id");
    $stmt->execute($workoutIds);
    $grouped = [];
    foreach ($stmt->fetchAll() as $r) {
        $grouped[(int)$r['workout_id']][] = [
            'exerciseId' => (int)$r['exercise_id'],
            'name' => $r['name'],
            'category' => $r['category'],
            'sets' => (int)$r['sets'],
            'reps' => (int)$r['reps'],
            'weightKg' => (float)$r['weight_kg'],
        ];
    }
    return $grouped;
}

function format_workouts(array $rows): array
{
    $items = fetch_workout_items(array_map(fn($r) => (int)$r['id'], $rows));
    return array_map(function ($w) use ($items) {
        $list = $items[(int)$w['id']] ?? [];
        $volume = array_sum(array_map(fn($i) => $i['sets'] * $i['reps'] * $i['weightKg'], $list));
        return [
            'id' => (int)$w['id'],
            'userId' => (int)$w['user_id'],
            'userName' => $w['user_name'] ?? null,
            'title' => $w['title'],
            'date' => $w['workout_date'],
            'durationMin' => (int)$w['duration_min'],
            'notes' => $w['notes'],
            'items' => $list,
            'totalVolume' => round($volume, 1),
            'createdAt' => $w['created_at'],
        ];
    }, $rows);
}

/** Vraća trening ako postoji i korisnik ima pravo pristupa (vlasnik ili ADMIN). */
function find_workout_for_user(int $id, int $uid): array
{
    $stmt = db()->prepare("SELECT w.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name
                           FROM workouts w JOIN users u ON u.id = w.user_id WHERE w.id = ?");
    $stmt->execute([$id]);
    $w = $stmt->fetch();
    if (!$w) error_response('Trening nije pronađen.', 404);
    if ((int)$w['user_id'] !== $uid && !is_admin()) error_response('Nemate pristup ovom treningu.', 403);
    return $w;
}

function workouts_list(): void
{
    $uid = require_login();
    $sql = "SELECT w.*, CONCAT(u.first_name, ' ', u.last_name) AS user_name
            FROM workouts w JOIN users u ON u.id = w.user_id WHERE 1=1";
    $params = [];
    // Administrator s ?all=1 vidi treninge svih korisnika
    if (!(is_admin() && ($_GET['all'] ?? '') === '1')) {
        $sql .= ' AND w.user_id = ?';
        $params[] = $uid;
    }
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $sql .= ' AND (w.title LIKE ? OR w.notes LIKE ?)';
        $params[] = "%$q%";
        $params[] = "%$q%";
    }
    $sql .= ' ORDER BY w.workout_date DESC, w.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    json_response(['workouts' => format_workouts($stmt->fetchAll())]);
}

function workouts_get(int $id, int $status = 200): void
{
    $uid = require_login();
    $w = find_workout_for_user($id, $uid);
    json_response(['workout' => format_workouts([$w])[0]], $status);
}

function validate_workout(array $b): array
{
    $title = trim($b['title'] ?? '');
    $date = $b['date'] ?? '';
    $dur = filter_var($b['durationMin'] ?? null, FILTER_VALIDATE_INT);
    $notes = trim($b['notes'] ?? '');
    $items = $b['items'] ?? [];

    if ($title === '' || mb_strlen($title) > 100) error_response('Naziv treninga je obavezan (najviše 100 znakova).', 422);
    $d = DateTime::createFromFormat('Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) error_response('Unesite ispravan datum.', 422);
    if ($date > date('Y-m-d', strtotime('+1 day'))) error_response('Datum treninga ne može biti u budućnosti.', 422);
    if ($dur === false || $dur < 1 || $dur > 600) error_response('Trajanje mora biti između 1 i 600 minuta.', 422);
    if (!is_array($items) || count($items) === 0) error_response('Dodajte barem jednu vježbu u trening.', 422);

    $valid = db()->query('SELECT id FROM exercises')->fetchAll(PDO::FETCH_COLUMN);
    $clean = [];
    foreach ($items as $i => $it) {
        $n = $i + 1;
        $exId = filter_var($it['exerciseId'] ?? null, FILTER_VALIDATE_INT);
        $sets = filter_var($it['sets'] ?? null, FILTER_VALIDATE_INT);
        $reps = filter_var($it['reps'] ?? null, FILTER_VALIDATE_INT);
        $kg = filter_var($it['weightKg'] ?? 0, FILTER_VALIDATE_FLOAT);
        if ($exId === false || !in_array($exId, array_map('intval', $valid), true)) error_response("Vježba #$n: odaberite vježbu.", 422);
        if ($sets === false || $sets < 1 || $sets > 50) error_response("Vježba #$n: broj serija mora biti 1-50.", 422);
        if ($reps === false || $reps < 1 || $reps > 1000) error_response("Vježba #$n: broj ponavljanja mora biti 1-1000.", 422);
        if ($kg === false || $kg < 0 || $kg > 1000) error_response("Vježba #$n: kilaža mora biti 0-1000 kg.", 422);
        $clean[] = [$exId, $sets, $reps, $kg];
    }
    return [$title, $date, $dur, $notes === '' ? null : $notes, $clean];
}

function save_workout_items(int $workoutId, array $items): void
{
    db()->prepare('DELETE FROM workout_exercises WHERE workout_id = ?')->execute([$workoutId]);
    $ins = db()->prepare('INSERT INTO workout_exercises (workout_id, exercise_id, sets, reps, weight_kg) VALUES (?, ?, ?, ?, ?)');
    foreach ($items as [$exId, $sets, $reps, $kg]) {
        $ins->execute([$workoutId, $exId, $sets, $reps, $kg]);
    }
}

function workouts_create(): void
{
    $uid = require_login();
    [$title, $date, $dur, $notes, $items] = validate_workout(request_body());
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO workouts (user_id, title, workout_date, duration_min, notes) VALUES (?, ?, ?, ?, ?)')
        ->execute([$uid, $title, $date, $dur, $notes]);
    $id = (int)$pdo->lastInsertId();
    save_workout_items($id, $items);
    $pdo->commit();
    log_action($uid, 'TRENING_DODAN', "#$id $title");
    workouts_get($id, 201);
}

function workouts_update(int $id): void
{
    $uid = require_login();
    find_workout_for_user($id, $uid);
    [$title, $date, $dur, $notes, $items] = validate_workout(request_body());
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE workouts SET title = ?, workout_date = ?, duration_min = ?, notes = ? WHERE id = ?')
        ->execute([$title, $date, $dur, $notes, $id]);
    save_workout_items($id, $items);
    $pdo->commit();
    log_action($uid, 'TRENING_UREDEN', "#$id $title");
    workouts_get($id);
}

function workouts_delete(int $id): void
{
    $uid = require_login();
    $w = find_workout_for_user($id, $uid);
    db()->prepare('DELETE FROM workouts WHERE id = ?')->execute([$id]);
    log_action($uid, 'TRENING_OBRISAN', "#$id {$w['title']}");
    json_response(['message' => 'Trening je obrisan.']);
}

function workouts_stats(): void
{
    $uid = require_login();
    $pdo = db();

    $s = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(SUM(duration_min), 0) AS minutes,
                               SUM(workout_date >= CURDATE() - INTERVAL 6 DAY) AS last7
                        FROM workouts WHERE user_id = ?');
    $s->execute([$uid]);
    $base = $s->fetch();

    $s = $pdo->prepare('SELECT COALESCE(SUM(we.sets * we.reps * we.weight_kg), 0)
                        FROM workout_exercises we JOIN workouts w ON w.id = we.workout_id WHERE w.user_id = ?');
    $s->execute([$uid]);
    $volume = (float)$s->fetchColumn();

    $s = $pdo->prepare('SELECT e.name, COUNT(*) AS cnt FROM workout_exercises we
                        JOIN workouts w ON w.id = we.workout_id JOIN exercises e ON e.id = we.exercise_id
                        WHERE w.user_id = ? GROUP BY e.id, e.name ORDER BY cnt DESC, e.name LIMIT 5');
    $s->execute([$uid]);
    $top = array_map(fn($r) => ['name' => $r['name'], 'count' => (int)$r['cnt']], $s->fetchAll());

    $s = $pdo->prepare('SELECT e.category, COUNT(*) AS cnt FROM workout_exercises we
                        JOIN workouts w ON w.id = we.workout_id JOIN exercises e ON e.id = we.exercise_id
                        WHERE w.user_id = ? GROUP BY e.category');
    $s->execute([$uid]);
    $byCat = ['Snaga' => 0, 'Kardio' => 0, 'Fleksibilnost' => 0];
    foreach ($s->fetchAll() as $r) $byCat[$r['category']] = (int)$r['cnt'];

    // Broj treninga po tjednima (zadnjih 6 tjedana)
    $s = $pdo->prepare('SELECT workout_date FROM workouts WHERE user_id = ? AND workout_date >= CURDATE() - INTERVAL 41 DAY');
    $s->execute([$uid]);
    $weeks = [];
    $monday = new DateTime('monday this week');
    for ($i = 5; $i >= 0; $i--) {
        $start = (clone $monday)->modify("-$i week");
        $weeks[$start->format('Y-m-d')] = ['label' => $start->format('d.m.'), 'count' => 0];
    }
    foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $date) {
        $wk = (new DateTime($date))->modify('monday this week')->format('Y-m-d');
        if (isset($weeks[$wk])) $weeks[$wk]['count']++;
    }

    json_response(['stats' => [
        'totalWorkouts' => (int)$base['cnt'],
        'totalMinutes' => (int)$base['minutes'],
        'last7Days' => (int)$base['last7'],
        'totalVolume' => round($volume, 1),
        'topExercises' => $top,
        'byCategory' => $byCat,
        'weekly' => array_values($weeks),
    ]]);
}
