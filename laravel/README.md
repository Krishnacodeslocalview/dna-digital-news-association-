# DNA Laravel migration

Laravel 12 serves the existing DNA pages and dashboard from the same origin. The repository's public HTML and assets remain the source of the website. The existing Node application is kept during validation and until a database operator authorizes cutover.

## PHP and Composer

From the repository root in PowerShell:

```powershell
& C:/xampp82/php/php.exe -v
& C:/xampp82/php/php.exe C:/composer/composer.phar --version
& C:/xampp82/php/php.exe C:/composer/composer.phar --working-dir=laravel install --no-interaction
```

Use a PHP 8.2 runtime with current security patches. The application's PHP extensions include PDO MySQL, fileinfo, mbstring, DOM, OpenSSL and GD with WebP for image uploads. Enable GD in the PHP configuration used by Apache. The local command below enables GD for that invocation.

Copy `laravel/.env.example` to `laravel/.env` only if it does not already exist. Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` to the existing DNA database. The working local instance uses `127.0.0.1:33437/dna_news_db`. Run `php artisan key:generate` in `laravel` if `APP_KEY` is blank. Keep the database password, application key and optional `DNA_TRANSLATION_API_KEY` in that private file.

## Admin sign-in verification

Set `ADMIN_LOGIN_CAPTCHA=arithmetic` to use a server-verified addition question without Google keys. Set `ADMIN_LOGIN_CAPTCHA=google` to require Google reCAPTCHA v2.

Create a Google reCAPTCHA v2 checkbox key pair for the host that serves the admin login. For local development, register localhost and 127.0.0.1 on a separate development key where supported. Enter the hostnames without a port or scheme. If Google declines the IP address, use http://localhost:8000/admin/login. Register the actual production hostname on the production key. Set both values in the private Laravel environment file.

```dotenv
RECAPTCHA_SITE_KEY=
RECAPTCHA_SECRET_KEY=
```

The site key is rendered on the sign-in page. Laravel keeps the secret key on the server and sends it to Google's site verification endpoint. Missing keys or an unavailable verification service block sign-in. If Laravel configuration is cached, rebuild the cache after setting the keys.

## Phase 2 news and contact workflow

- Browse featured and latest articles at `/news`. Search and category filters are server-rendered. Article pages have canonical URLs, related news and share links.
- Use the existing dashboard editor to create or edit an article and upload, replace or remove its image. Open **Categories and scheduling** at `/admin/news` to manage categories, feature an article or set its publication time in India Standard Time. A scheduled article becomes public when its publication time arrives. This uses the current publication timestamp and requires no scheduler process.
- In the dashboard article editor, select a language, open **Review Translation**, correct the result, and choose **Approve Translation**. Public article pages use approved text and fall back to English. Legacy translation rows remain unapproved until reviewed. Google Cloud Translation is optional for manual review and approval.
- Visitors submit messages at `/contact`. Administrators read them at `/admin/contact`. Messages are stored in the database.

### Validate on a staging database

The five feature migrations add categories and featured status, approval timestamps, the contact inbox, article reviews, and public page translations. Review them on a disposable MariaDB restore before scheduling production deployment. The existing operator script intentionally applies only the first single-administrator migration. The feature migrations require their own reviewed deployment with a scoped operator account.

From the parent DNA project root, run the isolated SQLite and provider-fixture tests:

```powershell
& C:/xampp82/php/php.exe -d extension=gd laravel/tests/news.php
& C:/xampp82/php/php.exe laravel/tests/translation.php
& C:/xampp82/php/php.exe laravel/artisan route:list --except-vendor
```

The news tests also support `--mariadb-fixture` for a fresh disposable MariaDB 10.4 instance with a loopback port above 40000 and a fresh data-directory name starting with `dna-mariadb-test-`. Pass the fixture port, data directory and password through the private `DNA_TEST_MARIADB_PORT`, `DNA_TEST_MARIADB_DATA` and `DNA_TEST_MARIADB_PASSWORD` environment variables. The fixture mode checks the server port and data directory before importing the baseline schema.

## Phase 3 language and review workflow

The desktop and mobile language selectors update the rendered page and save the language in a site cookie for subsequent visits. A `?language=ur` link can also select Urdu directly. Shared labels come from the bundled language files. Page-specific copy on Home, About, Board and Members uses the last approved translation. Remaining strings use the English source and a localized fallback notice. Membership questions embedded from Google Forms are controlled by the form owner.

Open `/admin/translations` to filter reviews by status, language or title. Editors can generate a draft, compare both texts, save a correction for review, approve it or reject it. Pending changes and machine results stay private. News pages show only approvals for the current English revision. The source text and approved history are retained across article revisions.

The additive `000005` migration initializes review status from existing translations and records which English revision was approved. Run and verify this migration against a disposable MariaDB restore before obtaining approval for any live deployment. Existing tests exercise all ten languages, template navigation, cookie persistence and Urdu direction.

## Phase 4 page review and browser checks

Use `/admin/translations/pages` to select a page and language, compare the English source with the translation, and save or approve the text. The page displays the count of approved strings. Drafts and rejected corrections stay private. An optional Google Cloud draft uses private credentials and requires approval before publication. English source edits invalidate the affected strings by source hash.

The additive `000006` migration stores drafts and approvals separately. Review and deploy it with the other pending feature migrations after testing an isolated database. Production copy needs reviewer approval for each page and language.

Run the browser matrix from the parent project root with Node.js 24, Microsoft Edge, and XAMPP PHP with SQLite and GD:

```powershell
node .\laravel\tests\browser.mjs
```

Set `DNA_BROWSER_PHP` or `DNA_BROWSER_EDGE` for a different executable path. The suite opens Edge headlessly on a loopback Laravel fixture, starts from a fresh SQLite file, and prints the location of its screenshots and JSON report. The directory also holds the synthetic database and disposable browser profile. The test disables third-party network requests and leaves the live database and credentials untouched.

## Phase 5 database verification

The Laravel runtime is configured for MySQL protocol over TCP at `127.0.0.1:33437/dna_news_db`. Phase 5 received SQLSTATE `HY000`, driver code `2002`, before authentication, and the local port did not answer. A retry outside the sandbox returned the same result. Live version, row counts, schema, migration ledger and administrator access are unverified. XAMPP contains MariaDB 10.4.32, which identifies the installed binary. The recorded historical preflight identified the database service as MariaDB 10.4.

### Read-only inventory

Run this from the parent project root after the intended listener is available:

```powershell
& C:/xampp82/php/php.exe laravel/operator/inspect-dna.php
```

The inspector checks Laravel's resolved target before connecting, verifies server identity, and reads metadata and aggregate counts inside a read-only transaction. It reports the version, session time zone, table and column definitions, keys, migration ledger, roles, bcrypt shape, publication status, category assignments and image signatures. It omits database credentials, account identifiers, password hashes, contact text, article bodies and image bytes. A successful bcrypt shape check establishes format compatibility. A live sign-in requires the account owner to enter the existing password through the official login page during separately approved verification.

The SHA-256 of the historical dump matches the value recorded in the preflight. Its four baseline tables and the repository mappings are:

| Baseline table | Primary key and relationships | Laravel usage |
| --- | --- | --- |
| `users` | Unsigned integer `id`, unique `email` and a role index | `User` uses the `users` convention. The login reads the existing bcrypt hash, `role` and `auth_version`. Admin access also expects one administrator and the generated slot from 000001. Login does not rehash the password. |
| `admin_profiles` | Unsigned integer `id`, unique `user_id` to `users.id` with cascade on delete | Query builder lookups use `user_id`. `profile_photo` is a database BLOB exposed at `/media/authors/{userId}`. |
| `news` | Unsigned integer `id`, `author_id` to `users.id` with restrict on delete, publication and author/publication indexes | `News` maps directly to `news`. Published reads use status plus `published_at`; future publication is represented by the timestamp. `image` is a BLOB exposed at `/media/news/{id}`. |
| `news_translations` | Unsigned integer `id`, unique `(news_id, language_code)`, `news_id` to `news.id` with cascade on delete | Query builder reads approvals tied to the article revision. Existing records from the baseline have no approval timestamp until the feature migrations and editorial review. |

The restored historical copy contained one administrator with a bcrypt-format hash and zero rows in `admin_profiles`, `news` and `news_translations`. It had no categories, contact tables or migrations ledger. Their current production existence is unknown. The parent HTML templates each list 21 member entries, and the Home board section contains six cards and a president banner. All seven board photo references resolved to files. The membership application is embedded from Google Forms and has no table in the baseline. News and profile media use BLOBs with WebP served by Laravel. Board photos, logos and other public media are file assets. Inspect actual image signatures and reconcile filesystem assets separately from the SQL dump.

### Historical compatibility rehearsal

The guarded fixture in `tests/database-compatibility.php` restored the checksum-verified historical schema and rows into isolated MariaDB 10.4.32. It imported only the verified dump's CREATE TABLE and INSERT statements, skipping its DROP and lock statements. Laravel's forward migrator recorded all six migrations. Every original column value matched afterward, including the administrator's existing password hash. Read-only checks then exercised the Eloquent administrator and article models, category joins, contact retrieval, database-backed WebP media, and separate stored page drafts and approvals using synthetic content. A synthetic verifier test covered both PHP-generated bcrypt and the Express-style bcrypt prefix. The rehearsal did not attempt sign-in with the historical administrator account.

For a repeat rehearsal, use a fresh disposable MariaDB server subject to the fixture rules above, set `DNA_TEST_HISTORICAL_DUMP` to the private checksum-verified backup path, and run `& C:/xampp82/php/php.exe -d extension=gd laravel/tests/database-compatibility.php`. The test refuses the live port and verifies the actual disposable data directory before issuing SQL.

### Migration safety review

These are the repository migrations. Current live pending status requires a successful read of the live migration ledger.

| Migration | Schema and data changes | Preflight conflicts and rollback |
| --- | --- | --- |
| `000001_enforce_single_admin` | Adds stored generated `users.dna_admin_slot` and unique `dna_only_one_admin`. The generated value is 1 for admins and NULL for other users. | Requires the four baseline tables. Rejects multiple administrators, while zero admins still permits DDL and leaves Laravel login unavailable. Require exactly one and verify the expression and indexed column if an object already exists. The migration verifies the index name, so preflight must check its actual definition. No password update. The down method refuses reversal. |
| `000002_add_news_categories_and_featured` | Creates `news_categories` with unsigned integer primary key and unique name and slug. Adds nullable unsigned `news.category_id`, an indexed FK to `news_categories.id` with `ON DELETE SET NULL`, and boolean `is_featured` default false. Existing articles start uncategorized and unfeatured when columns are new. | Confirm existing column types, unsigned keys, compatible engines and collation, no unmatched category IDs, and the named FK's actual definition. MariaDB can commit each DDL step separately. Down refuses reversal to retain classifications. |
| `000003_add_news_translation_approval` | Adds nullable `news_translations.approved_at`. No index or FK is added. | Verify any existing column is a compatible nullable timestamp and review the intended meaning of populated values. Its down method drops approval metadata. Later revisions rely on that column. Keep the schema during an application rollback. |
| `000004_create_contact_messages` | Creates `dna_contact_messages` with unsigned bigint ID, name, email, text message and creation time. The primary key is its index. No FKs. | An existing same-name table is skipped, so compare its entire shape before deploy. Inbox writes require this schema. Down refuses to discard messages. Treat backups as containing personal data. |
| `000005_create_news_translation_reviews` | Adds nullable unsigned `news_translations.source_revision`. Backfills it on previously approved translations when NULL. Creates `news_translation_reviews` with unsigned bigint ID, unique `(news_id, language_code, source_revision)`, an index on status and language, and cascading FK to `news.id`. Copies supported non-English legacy translations into the queue. | Requires completion of 000003 and a compatible `news.revision`. Check orphan and duplicate records, collation, and the meaning of existing approvals before backfill. The insert skips matching keys and leaves existing reviews intact. Pause writers to avoid changes across the backfill. Down preserves approvals and review history by refusing reversal. |
| `000006_create_page_translations` | Creates `dna_page_translations` with unsigned bigint ID, page and language, nullable MEDIUMTEXT `draft` and `approved` JSON maps, status, and timestamps. Unique `(page, language)`. No FKs or data backfill. | A same-name table causes Laravel to skip creation. Compare primary key, composite index, field types, nullability, collation and JSON stored as text. Draft and approval are separate snapshots keyed by English source hashes. The migration leaves all existing tables unchanged and publishes no texts. Down refuses to delete translations. |

Laravel's migrator creates its own `migrations` ledger when needed. An empty ledger can coexist with partially applied MariaDB DDL. Compare physical schema and recorded names after interrupted deployment before considering a retry.

### Backup, restoration and rollback plan

- **Before an approved cutover.** Confirm the exact host, port and schema with the inspector. Pause deployment and schema changes while taking the dump. Use a scoped existing account and a private, uniquely named absolute output path outside the project and web root. For InnoDB, use the XAMPP `mysqldump.exe` client with `--host=127.0.0.1 --port=33437 --protocol=tcp --user=<operator>`, a bare `--password` prompt, `--single-transaction --quick --hex-blob --skip-add-drop-table --skip-add-locks --no-tablespaces --routines --events --triggers`, `--result-file=<private-path>` and only the `dna_news_db` schema. Verify the dump exit code and size, record its SHA-256, and retain a protected copy. Record the matching release and securely back up the deployment configuration and file assets separately.
- **Restore rehearsal.** Provision a fresh, isolated MariaDB instance on a different loopback port with a verified datadir. Create an empty DNA schema using the original character set and collation, inspect the dump for schema switches and destructive statements, disable scheduled events during the rehearsal, and import into the explicit isolated target. Stop on any error. Compare counts, FK definitions, migration ledger, exact password hash equality privately, and image counts and signatures. Exercise Laravel retrieval and synthetic or authorized authentication on the staged copy. A production restore requires separate authorization and a plan to retain writes made after the backup.
- **Laravel rollback.** Revert the application release or traffic route first while retaining the additive schema. Preserve existing private configuration and the `APP_KEY`, and verify the previous release against a restored copy before switching. Several down methods deliberately refuse reversal and 000003 would discard approval state. Follow a separate recovery plan if the database must be restored or schema changes reversed.
- **Express rollback.** Retain the existing source, assets, dependencies, and private environment. The legacy service uses `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, and `JWT_SECRET`, and the configured `HOST`, `PORT`, `PUBLIC_ORIGIN` and cookie settings. It uses JWT authentication instead of Laravel sessions, so administrators must authenticate again. Its translation API can expose cached unapproved or outdated text and create new translations, and edits can delete shared translation rows. A safe preverified fallback must keep legacy public translation and write endpoints out of public traffic, preserve Laravel-only tables, and retain a single writer for news. Legacy routes do not provide the Laravel contact inbox, categories, or page review workflow. Validate the exact traffic and feature restrictions on staging before a rollback.
- **Required Laravel configuration.** Keep the existing private connection settings and `APP_KEY`. Confirm `APP_URL`, file session and cache permissions, HTTPS secure cookies, UTF-8 storage, UTC for publication timestamp interpretation, PDO MySQL, and GD with WebP. The optional `DNA_TRANSLATION_API_KEY` belongs only in private configuration. Use separate scoped deployment privileges and runtime data privileges. Do not use the password bootstrap or recovery commands during verification.

## Database migration and cutover

1. Back up `dna_news_db` with the existing rows and image BLOBs. Verify the backup can be restored.
2. Check the existing administrator count. The migration stops if more than one administrator exists. Resolve that case with the account owner before making account changes.
3. After explicit approval, apply the reviewed migrations with a scoped database operator account. Follow the approval-gated procedure below for the generated administrator slot and its unique index. Use a separately reviewed step for migrations 000002 through 000006. It retains all user rows, password hashes, articles, translations and image BLOBs. The existing schema is represented by the Eloquent models and the original baseline in `backend/database.sql`. For a recovery or test restore, import the backup before running the Laravel migration.
4. Verify the authorized administrator can sign in with their existing credentials and confirm News, publishing and uploads. Retire the Express process only after those live checks pass. Do not point either application at an ERP database.

### Operator review for the existing instance

Target only `dna_news_db` at `127.0.0.1:33437` (MariaDB 10.4). The 8 December 2026 preflight found the four expected InnoDB tables, their publication and translation indexes, all three foreign keys within the DNA schema, and one administrator with a bcrypt-format hash. That preflight found no migrations ledger or administrator slot and recorded data-only application privileges. Confirm these findings against the current server before deployment.

The historical preflight backup is stored privately outside the repository. It was written at 15:43:04 IST on 8 December 2026 and restored into a disposable schema for the verified Laravel browser tests. Its SHA-256 is `DB9806FB6ABF1426BFA7C4C9F668A3F7DB13988C9B24CD6FF99A4FFD8745C286`. Before the approved operation, take and verify a new uniquely named backup using the operator account and retain this earlier copy.

Laravel first creates its `migrations` ledger if needed. The single-administrator migration checks for the four existing tables and rejects multiple administrators. It changes only the users table:

```sql
ALTER TABLE users
  ADD COLUMN dna_admin_slot TINYINT
    AS (CASE WHEN role = 'admin' THEN 1 ELSE NULL END) STORED,
  ADD UNIQUE INDEX dna_only_one_admin (dna_admin_slot);
```

The operator needs `SELECT` for schema checks and the administrator count, `CREATE` for the ledger, `INSERT` for recording the migration, and `ALTER` on `users`. MariaDB supports adding the index in this `ALTER TABLE` without a separate `INDEX` grant. Review for open transactions before running the DDL because it takes a metadata lock. The migration does not write any existing user data or require credentials to be changed.

Run this read-only check from the repository root to see whether Laravel's configured instance is ready for administrator login:

```powershell
& C:/xampp82/php/php.exe laravel/artisan dna:cutover-status
```

Run the approval-gated workflow from the repository root in a dedicated interactive PowerShell window:

```powershell
& .\laravel\operator\migrate-dna.ps1
```

The script hides both credential inputs, verifies the existing operator connection against the exact live target, and takes a fresh SQL backup under `%LOCALAPPDATA%\DNA-migration-backups`. It restores the backup in a disposable MariaDB process on loopback port `33435`, then compares every row in the four DNA tables. Keep port `33435` free. The account must be able to dump the DNA tables and any triggers, routines, and events the dump requests. The password is supplied privately to child processes and cleared from the script environment afterward.

Review the displayed SQL. Enter exactly `APPLY DNA MIGRATION` to proceed, or any other response to cancel. The application performs a second target and data check before invoking only `2026_12_08_000001_enforce_single_admin.php`. After execution it compares the database against the backup, verifies the schema and ledger, and reports status using the regular Laravel configuration.

Have the operator verify the generated column, its unique index, the migration ledger, and that the original row counts and foreign keys match the immediate pre-migration snapshot. Have the existing administrator sign in at `http://localhost:8000/admin/login` using their current password. Capture the live verification results and obtain website-owner approval before switching traffic. The live database contained no articles at preflight, so verify public publishing with an approved test article.

If any step fails, leave Express running at `http://localhost:3000/` and retain the Laravel and database logs. Check both the ledger and the actual column/index before rerunning because MariaDB DDL can commit separately from migration bookkeeping. The migration's rollback method deliberately retains the single-admin constraint. Assess the backup and obtain approval before restoring data or reversing schema changes.

## Startup

From the repository root:

```powershell
& C:/xampp82/php/php.exe -d extension=gd -d upload_max_filesize=6M -d post_max_size=8M -S 127.0.0.1:8000 -t laravel/public laravel/public/index.php
```

- Public site: http://localhost:8000/
- Private administrator sign-in: http://localhost:8000/admin/login
- Administrator dashboard: http://localhost:8000/admin

For XAMPP Apache, use a virtual host with **laravel/public** as its document root and enable the front-controller rewrite from `public/.htaccess`. Point `APP_URL` to the actual HTTPS origin and enable secure session cookies for HTTPS deployments. Apache must use a Laravel-compatible PHP runtime and `AllowOverride FileInfo Options` (or equivalent virtual-host rewrite rules).

To stage the site on XAMPP without changing the Express listener, use an unused loopback port in a separate Apache configuration or an approved staging virtual host. Replace the example path with the absolute path to this project's `laravel/public` directory:

```apache
Listen 127.0.0.1:8002
<VirtualHost 127.0.0.1:8002>
    ServerName localhost
    DocumentRoot "C:/path/to/project/laravel/public"
    <Directory "C:/path/to/project/laravel/public">
        Options -Indexes
        AllowOverride FileInfo Options
        Require local
        DirectoryIndex index.php
    </Directory>
</VirtualHost>
```

Run `C:/xampp82/apache/bin/httpd.exe -t` against the proposed Apache configuration before activating it. Enable PHP GD in Apache's PHP configuration and set `upload_max_filesize` to at least `6M` and `post_max_size` to at least `8M` for the application's 5 MB image limit. The staging port serves Laravel directly through PHP and does not use Express as a proxy. Keep the existing production listener unchanged until the live migration, administrator login and owner approval are confirmed.

Admin browser requests use Laravel sessions and CSRF protection. The Laravel application has no registration or role-grant endpoint. An authorized server operator can run `php artisan dna:recover-admin` from `laravel` for the existing account. Password input is hidden and recovery invalidates prior sessions. Existing external JWT consumers must be checked before cutover; current site and dashboard clients use browser sessions.

## Translation and files

Article translations use the existing `news_translations` table and Google Cloud Translation Basic. The provider key is optional for reading cached or manually reviewed translations. Public page and dashboard text use static-template translation bundles cached by template revision and language. The browser keeps the original available and uses right-to-left layout for Urdu. New images are validated, decoded, normalized to WebP and stored alongside existing image BLOBs.

- `app/Models` maps users and news records.
- `app/Http` contains request validation, controllers and the administrator middleware.
- `app/Services` handles image normalization, article format and translation.
- `routes` defines public and admin endpoints and the recovery command.
- `database/migrations` adds the single-administrator database constraint.
- `public/index.php` is the Laravel web entry point.

