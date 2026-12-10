-- FitTrack - baza podataka za praćenje treninga
-- Pokrenuti u phpMyAdmin (XAMPP) -> kartica "SQL" ili "Import".
-- Korisnički računi (admin + korisnik) kreiraju se automatski pri prvom pozivu API-ja,
-- kako bi se zaporke hashirale PHP funkcijom password_hash().

CREATE DATABASE IF NOT EXISTS fittrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fittrack;

DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS workout_exercises;
DROP TABLE IF EXISTS workouts;
DROP TABLE IF EXISTS exercises;
DROP TABLE IF EXISTS users;

-- 1) Korisnici
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_name    VARCHAR(50)  NOT NULL,
    last_name     VARCHAR(50)  NOT NULL,
    email         VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('ADMIN','USER') NOT NULL DEFAULT 'USER',
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2) Vježbe (katalog - "proizvodi")
CREATE TABLE exercises (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(80) NOT NULL UNIQUE,
    category     ENUM('Snaga','Kardio','Fleksibilnost') NOT NULL,
    muscle_group VARCHAR(60) NOT NULL,
    description  TEXT NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3) Treninzi (evidencija treninga korisnika)
CREATE TABLE workouts (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    title        VARCHAR(100) NOT NULL,
    workout_date DATE NOT NULL,
    duration_min SMALLINT UNSIGNED NOT NULL,
    notes        TEXT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_workouts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4) Stavke treninga (koje vježbe, serije, ponavljanja, kilaža)
CREATE TABLE workout_exercises (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    workout_id  INT UNSIGNED NOT NULL,
    exercise_id INT UNSIGNED NOT NULL,
    sets        TINYINT UNSIGNED NOT NULL,
    reps        SMALLINT UNSIGNED NOT NULL,
    weight_kg   DECIMAL(6,2) NOT NULL DEFAULT 0,
    CONSTRAINT fk_we_workout  FOREIGN KEY (workout_id)  REFERENCES workouts(id)  ON DELETE CASCADE,
    CONSTRAINT fk_we_exercise FOREIGN KEY (exercise_id) REFERENCES exercises(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- 5) Dnevnik aktivnosti (log)
CREATE TABLE activity_log (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NULL,
    action     VARCHAR(50)  NOT NULL,
    details    VARCHAR(255) NULL,
    ip_address VARCHAR(45)  NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT INTO exercises (name, category, muscle_group, description) VALUES
('Čučanj sa šipkom', 'Snaga', 'Noge i gluteusi', 'Šipka na gornjem dijelu leđa, stopala u širini ramena. Spustite se dok bedra ne budu paralelna s podom, leđa ostaju ravna.'),
('Mrtvo dizanje', 'Snaga', 'Stražnja loža i leđa', 'Podignite šipku s poda ispruživanjem kukova i koljena. Šipka klizi uz noge, a leđa su cijelo vrijeme neutralna.'),
('Potisak s klupe', 'Snaga', 'Prsa i triceps', 'Ležeći na klupi spustite šipku do sredine prsa i potisnite je prema gore do ispruženih ruku.'),
('Vojnički potisak', 'Snaga', 'Ramena', 'Stojeći potisnite šipku s ramena iznad glave. Trbuh i gluteusi su napeti kako biste izbjegli izvijanje leđa.'),
('Zgibovi', 'Snaga', 'Leđa i biceps', 'Visite na šipci nathvatom i povucite se dok brada ne prijeđe razinu šipke, zatim se kontrolirano spustite.'),
('Veslanje sa šipkom', 'Snaga', 'Leđa', 'U pretklonu povucite šipku prema donjem dijelu trbuha, lopatice stisnite na vrhu pokreta.'),
('Iskoraci', 'Snaga', 'Noge i gluteusi', 'Iskoračite naprijed i spustite stražnje koljeno prema podu. Naizmjenično mijenjajte noge.'),
('Sklekovi', 'Snaga', 'Prsa i triceps', 'Tijelo u ravnoj liniji od glave do peta, spustite prsa do poda i odgurnite se natrag.'),
('Plank', 'Snaga', 'Trup', 'Oslonac na podlakticama i prstima stopala, tijelo ravno. Ponavljanja upisujte kao broj sekundi.'),
('Trčanje', 'Kardio', 'Cijelo tijelo', 'Kontinuirano trčanje umjerenim tempom na traci ili vani. Ponavljanja možete upisati kao broj minuta.'),
('Sobni bicikl', 'Kardio', 'Noge', 'Vožnja na stacionarnom biciklu s podesivim otporom. Odlično za zagrijavanje i izdržljivost.'),
('Vijača', 'Kardio', 'Cijelo tijelo', 'Preskakanje vijače u intervalima. Poboljšava koordinaciju i kondiciju.'),
('Veslački ergometar', 'Kardio', 'Cijelo tijelo', 'Veslanje na spravi: snaga dolazi iz nogu, zatim trupa pa ruku. Ponavljanja kao broj zaveslaja ili minuta.'),
('Istezanje stražnje lože', 'Fleksibilnost', 'Stražnja loža', 'U sjedu s ispruženim nogama polako se nagnite prema stopalima i zadržite položaj 20-30 sekundi.'),
('Pozdrav suncu (joga)', 'Fleksibilnost', 'Cijelo tijelo', 'Niz od 12 povezanih jogijskih položaja koji istežu i zagrijavaju cijelo tijelo.');
