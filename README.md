# edu-cate-ees

**Open-source security awareness, policy acknowledgment and training-evidence platform for ISO/IEC 27001 and NIS2.**

[Ελληνικά](README.el.md) · [Company pack guide](docs/PACK_GUIDE.md) · [Contributing](CONTRIBUTING.md) · [Security](SECURITY.md)

Employees go through three short steps: acknowledge the company's policies, read bite-sized training cards, and pass a short knowledge check. When they pass, they download a certificate. Every step is timestamped, tied to an IP address and written to an append-only audit log, so you have the evidence auditors ask for (ISO/IEC 27001 clauses 7.2 and 7.3 and control A.6.3; NIS2 Article 20(2) and Article 21).

Everything company-specific (name, logo, colours, policies, modules, questions, groups, people) lives in a **company pack**: a folder of simple YAML files. The engine stays generic, so any organisation can run it.

## Features

- **Three-step employee journey.** Policies (expandable key rules, link to the full document, signed declaration) → slide-card modules → randomised quiz, with every answer explained as soon as it is handed in, and unlimited retries → PDF certificate.
- **Supervised kiosk mode** for production and warehouse staff without email. A supervisor unlocks a shared tablet with a PIN. Each worker finds their name and enters their own employee code, then reads the rules, answers the questions and signs off. The tablet stays locked to the kiosk until the PIN is entered again.
- **Admin and HR dashboard.** KPIs, progress per training group with org-chart colours, a filterable roster and reminders.
- **Excel roster import** with a dry-run preview. It reads the department colour from each cell's fill and maps tracks from a "training type" column. Re-importing never loses progress.
- **Audit exports.** A three-sheet compliance workbook, a printable A4 attendance sheet with a signature column, and the full audit log.
- **Live sessions.** Record classroom or Teams sessions and who attended (digital, kiosk or paper sheet).
- **Training cycles (campaigns).** Start a new cycle each year; history is kept. A new policy version triggers re-acknowledgment of that policy only.
- **In-browser content editor** for policies, modules, questions and the toolkit, with export back to a pack.
- **ISMS Toolkit.** Procedures, forms and guides (with when to use them, who fills them in, a worked example and related documents) for supervisors, HR, admins and anyone granted access. People download a fresh dated copy of each template and submit completed forms to the security officer, with the file attached by email when server sending is on. Every download and submission is audited.
- **Microsoft Entra ID (Azure AD) single sign-on**, plus optional email and password sign-in, and a nightly **directory sync** (new people to an approval list, leavers deactivated).
- **Alerts in your intranet Hub** (optional): people with training left are reminded in [mon-o-lith](https://github.com/SilenceWF/mon-o-lith), and the reminder goes away when they finish. Only an email address, a title, the end of the cycle and a link are sent. See [docs/HUB.md](docs/HUB.md).
- **Greek, English and Vietnamese** interface; packs can provide content in any of them (`locales` in `pack.yaml`). The kiosk lets each worker pick their language, and the next person starts in the default one.
- **Intranet-ready.** No CDNs, with all fonts, icons and scripts bundled. Runs on SQLite or MySQL 8.
- **Tamper-evident audit log.** Each entry is hash-chained to the previous one, and database triggers block updates and deletes.

## Quick start (local, about 2 minutes)

Requirements: PHP 8.3+ with `intl`, `zip`, `xml`, `xmlreader`, `gd`, `mbstring`, `pdo_sqlite` (or `pdo_mysql`); Composer; Node 20+. On Ubuntu: `sudo apt install php8.3-{intl,zip,xml,gd,mbstring,sqlite3,mysql}`. **Admin → Settings → System check** lists anything missing.

```bash
git clone https://github.com/SilenceWF/edu-cate-ees.git && cd edu-cate-ees
```

```bash
composer install && npm install && npm run build
```

```bash
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate
```

```bash
php artisan pack:install packs/demo
```

```bash
php artisan serve
```

Open http://localhost:8000 and sign in with one of the demo accounts (password `password`):

| Role | Email |
| --- | --- |
| Administrator | `admin@helios-foods.example` |
| HR / auditor | `hr@helios-foods.example` |
| Supervisor (can open the kiosk, PIN `2468`) | `supervisor@helios-foods.example` |
| Employee | `employee@helios-foods.example` |

The demo company and every person in it are fictional.

## Run with Docker (app + MySQL + Nginx)

```bash
cp .env.example .env
```

Edit `.env`: set `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, and set `APP_KEY` to the output of `docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32));"`. Then:

```bash
docker compose up -d --build
```

```bash
docker compose exec app php artisan pack:install packs/demo
```

The app is now on port `8080` (change `HTTP_PORT` in `.env`). Put your own pack in `packs/` (mounted read-only into the container) or upload it as a `.zip` in **Admin → Settings**.

### Running behind nginx

nginx accepts only 1 MB uploads by default, which is too small for a pack with documents (you get «413 Request Entity Too Large»). In the site's `server { … }` block add `client_max_body_size 64m;`, then `sudo nginx -t && sudo systemctl reload nginx`. In PHP-FPM set `upload_max_filesize = 50M` and `post_max_size = 55M` (e.g. `/etc/php/8.3/fpm/conf.d/99-edu-cate-ees.ini`) and reload `php8.3-fpm`. You can always install a pack from the server instead: `sudo -u www-data php artisan pack:install <file.zip>`.

## Set it up for your company

1. Copy `packs/_skeleton` to `packs/<your-company>` and fill it in. [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md) explains every file.
2. Check it: `php artisan pack:install packs/<your-company> --validate-only`.
3. Install it: `php artisan pack:install packs/<your-company>`. On a fresh install you can also upload the zipped folder on the first-run setup screen.
4. Import your people from Excel (**Admin → Excel import**) or list them in the pack's `people.csv`.

Keep your pack in a **private** repository: `packs/*` is git-ignored here, apart from the skeleton and the demo.

## Microsoft Entra ID sign-in

1. In the Entra admin centre, go to **App registrations → New registration**.
2. Add a redirect URI of type *Web*: `https://<your-host>/auth/microsoft/callback`.
3. Under **Certificates & secrets**, create a client secret.
4. Under **API permissions**, keep `User.Read` (delegated).
5. Put the values in `.env`:

```dotenv
MICROSOFT_CLIENT_ID=<Application (client) ID>
MICROSOFT_CLIENT_SECRET=<secret value>
MICROSOFT_TENANT_ID=<Directory (tenant) ID>
```

People sign in only if their email is on the roster. Once SSO works, set `ENABLE_LOCAL_AUTH=false`.

## Email through Microsoft 365 (Graph)

The platform can send reminders from a Microsoft 365 mailbox through Microsoft Graph, using the same Entra app as sign-in.

1. IT gives the app permission to send from **one** mailbox only, with Exchange Online *RBAC for Applications*. A shared mailbox such as `training@company.com` is best.

    ```powershell
    New-ServicePrincipal -AppId <Client ID> -ObjectId <Enterprise Application object ID> -DisplayName "edu-cate-ees"
    New-ManagementScope -Name "edu-cate-ees mailbox" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'training@company.com'"
    New-ManagementRoleAssignment -App <Client ID> -Role "Application Mail.Send" -CustomResourceScope "edu-cate-ees mailbox"
    ```

    Do **not** grant `Mail.Send` as an application permission in Entra: that allows sending as anyone in the organisation.

2. In `.env` set `MAIL_MAILER=graph`, `MAIL_FROM_ADDRESS=training@company.com` and the real `MICROSOFT_TENANT_ID` (not `common`), then run `php artisan config:clear`.
3. Go to **Admin → Settings → Sending email**, send a test email, then turn sending on. Until then, reminders keep opening the admin's own mail client.

To change the sender later, IT updates the scope filter and you update `MAIL_FROM_ADDRESS`.

## Automatic sync with Microsoft 365

Every night the platform can read the Microsoft 365 directory and keep the roster in step:

- **New people** (enabled accounts with a licence, members only) go to a waiting list: **Admin → dashboard → "N new from Microsoft 365"**. Pick a group and department, then press **Add**; press **Ignore** for accounts that need no training. Nobody is added on their own.
- **Leavers** (account deleted, disabled or without a licence) are deactivated. Their records stay. If IT re-enables the account, the next sync re-activates them. People deactivated by hand, kiosk staff without email and administrators are never touched.
- **Safety brake:** if a run would deactivate more than 10 people (or 15% of linked people), it deactivates nobody and asks the admin to confirm.
- **Exclusions:** patterns such as `abxvan*` in **Admin → Settings → Microsoft 365 sync**.

Setup:

1. IT adds the Microsoft Graph **application** permission `User.Read.All` to the same Entra app and presses **Grant admin consent**. `MICROSOFT_TENANT_ID` must be the real tenant ID.
2. In **Admin → Settings → Microsoft 365 sync**, press **Test (no changes)**, check the report, then tick **Sync enabled** and save.
3. Schedule it on the server, daily (for example at 02:15):
    - Linux / Docker: a cron entry `* * * * * cd /path/to/app && php artisan schedule:run`, or `15 2 * * * cd /path/to/app && php artisan entra:sync`.
    - Windows (e.g. Laragon): Task Scheduler → **Create Task** → run whether the user is logged on or not → trigger *Daily 02:15* → action *Start a program*: program `C:\laragon\bin\php\<version>\php.exe`, arguments `artisan entra:sync`, start in the application folder.

`php artisan entra:sync --dry-run` shows what would change without changing anything.

## Where is my data? Backups

| What | Where |
| --- | --- |
| All records (people, acknowledgments, quiz attempts, sessions, audit log, settings) | The database in `.env`. With `DB_CONNECTION=sqlite` it is one file: `database/database.sqlite` by default, or whatever path `DB_DATABASE` gives (a bare name such as `educateees` means a file with that name in the project folder). With MySQL it is the configured database. **Admin → Settings → System check** shows the exact one in use. |
| Uploaded files (logo, policy PDFs, toolkit templates) | `storage/app/pack/` |
| Submitted toolkit forms (evidence) | `storage/app/toolkit-submissions/` |
| Application log (errors) | `storage/logs/laravel.log` |

**Moving an existing SQLite file** (e.g. an older install created `educateees` in the project folder): this is optional. Stop the site, move the file to `database/database.sqlite`, remove the `DB_DATABASE` line from `.env` (or point it at the new path), then run `php artisan config:clear`.

Back up the database (or the `.sqlite` file) **and** `storage/app/` together. Copy the SQLite file while the site is idle, or use `sqlite3 database/database.sqlite ".backup backup.sqlite"`.

Make changes through the admin screens or `php artisan tinker` rather than by editing the database directly. Opening the SQLite file read-only with a tool such as *DB Browser for SQLite* is fine. Keep in mind:

- `audit_logs` cannot be changed or deleted, by design (database triggers block it), and `php artisan audit:verify` detects tampering.
- Acknowledgments, completions and quiz attempts are audit evidence. Editing them by hand undermines that evidence; correct mistakes with a new record instead.

## Useful commands

| Command | What it does |
| --- | --- |
| `php artisan pack:install <folder or zip>` | Install or update a company pack (idempotent) |
| `php artisan pack:install <path> --validate-only` | Check a pack and list every problem |
| `php artisan toolkit:import [pack folder]` | Import or refresh the toolkit from `toolkit.yaml` and the documents in the pack's `toolkit/` folder (default: the installed pack) |
| `php artisan pack:export` | Write the current content (as edited in the UI) to a pack zip |
| `php artisan user:password <email>` | Set a local-login password |
| `php artisan entra:sync [--dry-run]` | Sync the roster with Microsoft 365 |
| `php artisan audit:verify` | Verify the audit log hash chain |
| `php artisan test` | Run the test suite |

## Tech

Laravel 13, PHP 8.3, Blade with Alpine.js, Tailwind CSS 4 via Vite, Dompdf, PhpSpreadsheet and Laravel Socialite.

## License

[Apache License 2.0](LICENSE). See [NOTICE](NOTICE) for third-party components.
