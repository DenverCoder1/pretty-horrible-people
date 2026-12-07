# Pretty Horrible People (PHP)

An in-memory, single-process multiplayer CAH-compatible game server with a native WebSocket protocol, PHP-FPM HTTP endpoints, JavaScript client, and MySQL card storage.

This is effectively a PHP port of all features of ajanata's [Pretend You're Xyzzy](https://github.com/ajanata/PretendYoureXyzzy) with more modern styling, internationalization support, and enhanced custom deck support, among other improvements.

<img width="1000" alt="image" src="https://github.com/user-attachments/assets/1e7ebaec-83fc-4fcd-a683-d608c6c7a6e3" />

<img width="1000" alt="image" src="https://github.com/user-attachments/assets/79f0eaf8-aff2-44cb-9702-33a3b971d676" />

## Notable features

- Support for CrCast and ManyDecks custom deck lookups
- Support for adding decks with custom JSON payloads
- Core decks can be imported into the database using the provided import script
- Preset decks can be configured as URLs in the environment or placed as JSON files in `decks/` and are fetched when requested
- Option to allow players to join during the game
- Clear instructions for players at all stages of the game
- Added internationalization support for multiple languages
- Added emoji reaction buttons in the chat (replaces /me emotes)

## Requirements

- PHP 8.4 minimum with curl, mbstring, pcntl, PDO MySQL, and posix
- Composer
- MySQL 8.4
- Apache 2.4 for production

## Local development

```bash
composer install
cp .env.example .env.local
cp .env.admin.example .env.admin
# Edit database credentials, set APP_ENV=development, APP_URL=http://localhost:8000,
# WS_URL=ws://localhost:8080/ws, and generate APP_SECRET and ADMIN_PASSWORD.
php bin/migrate.php
php bin/import-deck.php /path/to/deck.json --base
php bin/stats-worker.php &
php bin/server.php start
php -S localhost:8000 -t public public/router.php
```

Run tests with:

```bash
vendor/bin/phpunit
```

The daemon intentionally owns all live state in one process. Restarting it ends every session and game. See [the production deployment guide](docs/DEPLOYMENT.md).

To run the formatter, install prettier, @prettier/plugin-php with npm or yarn, and then use the command below.

```bash
npm run format
```

## Security boundary

Only `public/` is web-accessible. Apache proxies `/ws` to the loopback-only Workerman daemon, PHP-FPM serves the HTTP APIs, and the application database account is read-only. Secrets and administrative credentials stay outside `public/`.

## License

See [LICENSE](LICENSE).
