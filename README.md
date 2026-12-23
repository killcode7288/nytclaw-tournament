# NYT CLAW — Esports Tournament Registration Site

A registration and leaderboard site for a Fortnite solo tournament run in Ghana. Players register and pay the entry fee by mobile money; admins verify payments, enter match results, and the leaderboard updates automatically.

This repo contains two versions of the same project:

| Folder | Stack | Notes |
|---|---|---|
| `php-site/` | PHP 7.4+, SQLite or MySQL | For standard cPanel hosting. Admin login, rate-limited password changes, points system, leaderboard. See `php-site/SETUP.txt`. |
| `cloudflare-worker/` | Cloudflare Workers, D1 (SQLite) | Serverless version: static pages served from `public/`, API in `src/index.js`. |

## Features
- Player registration with payment reference, pending until an admin approves it
- Admin dashboard: approve/reject players, enter placement and eliminations per match
- Automatic scoring and live leaderboard
- Security basics: hashed admin passwords, login rate limiting, protected data folder

Payment numbers and the setup code in this repo are placeholders. Set your own in `php-site/config.php` before deploying.
