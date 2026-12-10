# FitTrack – web aplikacija za praćenje treninga

Projekt iz kolegija Web programiranje. Tehnologije: **PHP (vlastiti REST API) · MySQL · Bootstrap 5 · JavaScript (fetch/AJAX) · JSON**.

## Pokretanje (XAMPP)

1. Kopirajte mapu `fittrack` u `C:\xampp\htdocs\`.
2. U XAMPP Control Panelu pokrenite **Apache** i **MySQL**.
3. Otvorite http://localhost/phpmyadmin → kartica **Import** → odaberite `database.sql` → **Import**.
   (Kreira se baza `fittrack` s tablicama i katalogom vježbi.)
4. Otvorite http://localhost/fittrack/

Pri prvom pozivu API-ja automatski se kreiraju dva korisnička profila (zaporke se hashiraju s `password_hash`)
i nekoliko primjera treninga:

| Uloga | E-mail | Zaporka |
|---|---|---|
| Administrator | admin@fittrack.hr | Admin123! |
| Korisnik | korisnik@fittrack.hr | Korisnik123! |

Ako MySQL ima drugog korisnika/zaporku, promijenite ih u `api/config.php`.

## Struktura

```
fittrack/
├── index.html              # jednostranična aplikacija (Bootstrap navigacija, obrasci, modali)
├── css/style.css
├── js/app.js               # klijentska logika, AJAX pozivi, dinamičko iscrtavanje
├── api/
│   ├── index.php           # router REST API-ja
│   ├── config.php          # konekcija na bazu (PDO), sesije, pomoćne funkcije
│   ├── .htaccess           # lijepi URL-ovi /api/users/1 (mod_rewrite)
│   └── handlers/           # auth, exercises, workouts, users (+ logs)
└── database.sql            # shema baze + početni podaci
```

## Baza podataka (5 tablica)

- `users` – korisnici (uloga ADMIN / USER, hashirana zaporka)
- `exercises` – katalog vježbi (ekvivalent "proizvoda")
- `workouts` – treninzi korisnika
- `workout_exercises` – vježbe unutar treninga (serije, ponavljanja, kilaža)
- `activity_log` – dnevnik aktivnosti (prijave, neuspjele prijave, dodavanja, brisanja...)

## API krajnje točke (JSON)

Poziv: `api/index.php?path=<ruta>` ili (uz mod_rewrite) `api/<ruta>`.

| Metoda | Ruta | Opis | Pristup |
|---|---|---|---|
| POST | auth/register | registracija | svi |
| POST | auth/login | prijava | svi |
| POST | auth/logout | odjava | prijavljeni |
| GET | auth/me | trenutni korisnik | svi |
| GET | exercises, exercises/{id} | popis / jedna vježba (`?category=`) | prijavljeni |
| POST, PUT, DELETE | exercises, exercises/{id} | CRUD vježbi | ADMIN |
| GET | workouts, workouts/{id} | moji treninzi (`?q=` pretraga, `?all=1` za admina) | prijavljeni |
| POST, PUT, DELETE | workouts, workouts/{id} | CRUD treninga | vlasnik / ADMIN |
| GET | stats | statistika korisnika | prijavljeni |
| GET | users, users/{id} | korisnici | ADMIN / sam korisnik |
| PUT | users/{id} | uređivanje profila ili promjena uloge (admin) | prijavljeni |
| DELETE | users/{id} | brisanje korisnika | ADMIN |
| GET | logs | dnevnik aktivnosti | ADMIN |

Primjer (curl):

```
curl -c c.txt -X POST "http://localhost/fittrack/api/auth/login" -H "Content-Type: application/json" -d "{\"email\":\"korisnik@fittrack.hr\",\"password\":\"Korisnik123!\"}"
curl -b c.txt "http://localhost/fittrack/api/workouts"
```

Zaporka ni njen hash nikad se ne vraćaju u odgovoru (funkcija `public_user()`).

## Ispunjeni zahtjevi

- **Smisleni sadržaj** – stvarni opisi vježbi, savjeti, statistika; bez Lorem ipsum.
- **Responzivni dizajn** – Bootstrap grid, sklopiva navigacija (hamburger) na mobitelu, responzivne tablice.
- **Prijava i registracija** – dva profila: ADMIN i USER (admin vidi izbornik Administracija).
- **Dinamični sadržaj** – JavaScript `fetch` (AJAX), JSON, sadržaj se mijenja bez ponovnog učitavanja (SPA s hash navigacijom).
- **Baza s ≥ 3 tablice** – korisnici, vježbe (proizvodi), dnevnik aktivnosti (+ treninzi).
- **Vlastiti poslužiteljski API u PHP-u** – potpuni CRUD nad treninzima, vježbama i korisnicima.
