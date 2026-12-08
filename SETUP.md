# GameCreators setup

## Requirements

- Apache with PHP 8.1 or later
- MySQL 8.0+ or a compatible MariaDB server
- PHP `pdo_mysql` enabled
- PHP sessions enabled

Serve the project parent folder (`D:\Web Dev\Site Project`) as the web root so the existing sibling game pages are reachable; open `/GameCreators/`. For local testing, run `php -S 127.0.0.1:8000 -t "D:\Web Dev\Site Project"` from PowerShell and open `http://127.0.0.1:8000/GameCreators/`. Do not open the pages with a `file://` URL.

## Database

1. Import [`api/schema.sql`](api/schema.sql) in phpMyAdmin or with the MySQL command line.
2. Edit [`api/config.local.php`](api/config.local.php) and enter the database host, username, and password. The password stays in this ignored local config file; do not commit or share it.
3. Visit `index.html`, then open `games.php` to browse published listings.
4. If the database already contains the `gc_catalog_seed` listings, run [`api/remove_catalog_seed_games.sql`](api/remove_catalog_seed_games.sql) once to delete them and their game-related data.
5. Register your own account, then grant it administrator access from a trusted SQL console:

   ```sql
   USE gamecreators;
   UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
   ```

   Sign out and back in after changing the role so the session refreshes.

If the database was already initialized before the community forum was added, run `api/schema.sql` again. Its `CREATE TABLE IF NOT EXISTS` statements add the forum tables without replacing existing account or game data.

The local API config is excluded by `.gitignore`, and Apache is instructed to deny direct access to it and the schema file.
For a public deployment, use a dedicated MySQL account restricted to the `gamecreators` database instead of the default local `root` account.

## Pages

- `games.php` — search/filter the published game catalog
- `game.php?id=...` — game details, ratings, reviews, discussion, favorites, and reports
- `creator.php?username=...` — public creator profile and games
- `register.php`, `login.php` — account access
- `dashboard.php` — edit the creator bio, manage submissions, favorites, and follows
- `submit.php` — submit or edit a listing for moderation
- `community.php`, `thread.php?id=...` — browse discussions, create topics, and reply using GameCreators accounts
- `admin.php` — approve/reject or hide listings, moderate comments/reviews, and resolve reports

Game packages are not uploaded to this server. Listings may point to an existing local HTML file under the web root or to an HTTPS game page.

## API

All endpoints use `api/index.php?action=...` and return JSON. Read actions include `games`, `game`, `creator`, `dashboard`, `admin`, `forum-threads`, and `forum-thread`; write actions include `register`, `login`, `logout`, `game-save`, `profile-save`, `review`, `comment`, `favorite`, `follow`, `report`, `admin-game`, `admin-content`, `admin-report`, `forum-thread-create`, `forum-reply`, `forum-moderate`, and `forum-lock`.

Write requests must be same-origin JSON `POST` requests with the `X-CSRF-Token` value rendered in the page's `csrf-token` meta tag. Database errors are written to the PHP server error log; API responses do not disclose credentials or SQL details.
