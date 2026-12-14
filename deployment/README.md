# Digital News Association deployment

Include `apache-dna.conf.example` in the existing DNA HTTPS virtual host after replacing the example path with the complete release's absolute path. Keep the PHP handler and TLS configuration for that virtual host. Validate the merged configuration with `apachectl -t` before starting a staging instance. On shared hosting, set the domain document root to `laravel/public` and confirm that the provider enables PHP and honors the existing `laravel/public/.htaccess`. On managed Nginx, ask the provider to use the equivalent Laravel front-controller routing and JavaScript MIME mapping for `.mjs`.

Deploy the parent project tree with `index.html`, the other existing templates, `assets/`, `backend/`, the root language modules, and `laravel/` in their existing relative locations. Laravel reads those templates and assets from the parent directory. Keep the release root and private Laravel configuration outside the public document root. Use the existing Composer lockfile and provision PHP extensions and writable Laravel runtime directories. Set the production HTTPS URL, secure session cookies, and production debug settings through private environment configuration.

Remove the static homepage fallback and extension stripping from the DNA virtual host or CDN rules where they intercept application URLs. Preserve query strings and forward unknown paths to Laravel. Bypass shared caching for admin and API requests and for locale-dependent HTML unless the cache honors the application's cookie and language variation. Verify MIME types through the public hostname after invalidating stale responses.

## Article image uploads

Laravel converts uploaded article images to WebP. Enable GD with WebP support in the PHP runtime serving Laravel. On XAMPP for Windows, open the active php.ini (C:/xampp82/php/php.ini for the local setup), change ;extension=gd to extension=gd, and restart Apache or the PHP development server, depending on which serves the site. Run C:/xampp82/php/php.exe --ri gd to verify that GD and WebP support are both enabled for the XAMPP PHP executable.

After restarting, verify uploads by saving an article with a JPEG, PNG, or WebP image.

## Local development

From the complete project root, start Laravel on an unused loopback port. For XAMPP on Windows, use the existing PHP configuration and the same public entry point as production.

```powershell
& C:/xampp82/php/php.exe -S 127.0.0.1:8002 -t laravel/public laravel/public/index.php
```

Open that origin for the homepage and News. Confirm `/api/news-catalog` returns JSON. A static listener can return HTTP 200 with homepage HTML for that URL, so check the content type too. If News times out on the Laravel listener, check whether the database configured for DNA is reachable before changing application settings. A disposable empty staging database can verify routing and the empty state. Use an approved staging copy of existing data for article and category checks.

## Staging acceptance checks

- Confirm Home serves the original content through Laravel. Compare the header, navigation, imagery, and content at desktop and mobile widths.
- Check `/languages.mjs` and `/site-language.mjs` for HTTP 200 with a JavaScript content type. Verify all ten choices, English defaults, persistence, and Urdu right-to-left rendering.
- Check `/api/news`, `/api/news-catalog`, `/api/news-categories`, and `/api/site-translations?page=index&language=hi` for HTTP 200 JSON. Check that the article data, featured data, and categories match approved staging data. Use an empty staging schema to verify the public empty state.
- Verify `/news`, `/members`, and `/contact` render their intended pages. Check both public navigation and the existing URL aliases.
- Verify `/admin/login` renders, guest access to `/admin` redirects to sign-in, and protected admin APIs deny guest access. Have the account owner verify sign-in and the configured CAPTCHA or arithmetic challenge in staging.
- Verify the production database prerequisites through read-only checks before requesting approval for any database migration or production change.
