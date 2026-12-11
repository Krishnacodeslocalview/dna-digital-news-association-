[CmdletBinding()]
param([string] $XamppRoot = 'C:\xampp82', [switch] $DiagnoseOnly)

$ErrorActionPreference = 'Stop'
$php = Join-Path $XamppRoot 'php/php.exe'
$dump = Join-Path $XamppRoot 'mysql/bin/mysqldump.exe'
$mysql = Join-Path $XamppRoot 'mysql/bin/mysql.exe'
$install = Join-Path $XamppRoot 'mysql/bin/mysql_install_db.exe'
$daemon = Join-Path $XamppRoot 'mysql/bin/mysqld.exe'
$mysqlAdmin = Join-Path $XamppRoot 'mysql/bin/mysqladmin.exe'
$helper = Join-Path $PSScriptRoot 'operator-check.php'
$laravel = Split-Path -Parent $PSScriptRoot
$migrationHashes = [ordered]@{
    '2026_12_08_000001_enforce_single_admin.php' = '93e3211ad581eb7b68347c03f9d602e8e429318115c4ceeeaea18ced5f46dcdf'
    '2026_12_08_000002_add_news_categories_and_featured.php' = '6ed586b6ef0b023368c5fbc52435a42b890b68c48bdb432ba6ea67048651b5e9'
    '2026_12_08_000003_add_news_translation_approval.php' = '461286881be9df9fe3f2192c19729599483152967c18dc07360ca36608f35793'
    '2026_12_08_000004_create_contact_messages.php' = '865359ef3055b437f9ba97cc75afb530343c32e34c4b550e767049f7b3830757'
    '2026_12_08_000005_create_news_translation_reviews.php' = '5a9e415201f334ecfe64e30a12dfe928b27b0a0dffcff0b99950844fe7419bd5'
    '2026_12_08_000006_create_page_translations.php' = '994ad50cf7baf53d48f7262b691dc1a70e31a13b4648d8074f9875a4a88ffdda'
}
$migrationDirectory = 'database/migrations'
$restorePort = 33435
$runtimeSettings = @('DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_URL','DB_SOCKET','MYSQL_PWD','DNA_OPERATOR_USERNAME','DNA_OPERATOR_PASSWORD','DNA_RESTORE_PASSWORD','DNA_RESTORE_DATADIR','DNA_MIGRATION_APPROVAL','DNA_MIGRATION_FILES','DNA_PRESERVATION_BASELINE')
$originalSettings = @{}
foreach ($key in $runtimeSettings) {
    $originalSettings[$key] = [Environment]::GetEnvironmentVariable($key,'Process')
}
$folder = $null
$restoreProcess = $null
$restoreSecured = $false
$restoreDirectory = $null
$clientOptions = $null
$priorPreference = $ErrorActionPreference

function Invoke-OperatorCheck([string] $Action) {
    $output = & $php $helper $Action
    if ($LASTEXITCODE -ne 0) { throw "Verification failed for $Action. No unreviewed changes were attempted." }
    return ($output -join [Environment]::NewLine | ConvertFrom-Json)
}

function Get-SnapshotJson($Snapshot) {
    return ($Snapshot | ConvertTo-Json -Depth 8 -Compress)
}

function Get-HttpResult([string] $Url) {
    $request = [System.Net.HttpWebRequest]::Create($Url)
    $request.AllowAutoRedirect = $false
    $request.Timeout = 20000
    $response = $null
    try {
        try {
            $response = $request.GetResponse()
        } catch [System.Net.WebException] {
            $response = $_.Exception.Response
            if (!$response) { throw }
        }
        $reader = [System.IO.StreamReader]::new($response.GetResponseStream())
        try {
            $content = $reader.ReadToEnd()
        } finally {
            $reader.Dispose()
        }
        return [PSCustomObject]@{
            Status = [int]$response.StatusCode
            Location = $response.Headers.Get('Location')
            Content = $content
        }
    } finally {
        if ($response) { $response.Close() }
    }
}

try {
    $requiredFiles = if ($DiagnoseOnly) { @($php,$helper) } else { @($php,$dump,$mysql,$install,$daemon,$mysqlAdmin,$helper) }
    foreach ($binary in $requiredFiles) {
        if (!(Test-Path -LiteralPath $binary -PathType Leaf)) { throw "Required XAMPP tool or helper is missing: $binary" }
    }
    Push-Location -LiteralPath $laravel
    if (!$DiagnoseOnly) {
        foreach ($file in $migrationHashes.Keys) {
            $path = Join-Path $laravel (Join-Path $migrationDirectory $file)
            if (!(Test-Path -LiteralPath $path -PathType Leaf) -or
                (Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -ne $migrationHashes[$file]) {
                throw "A reviewed migration file is missing or changed: $file. Nothing was executed."
            }
        }
    }

    Write-Host 'Use an existing authorized MySQL operator account for 127.0.0.1:33437/dna_news_db.'
    $operatorUsername = Read-Host 'Database operator username' -AsSecureString
    $operatorPassword = Read-Host 'Database operator password' -AsSecureString
    $env:DNA_OPERATOR_USERNAME = ([PSCredential]::new('operator', $operatorUsername)).GetNetworkCredential().Password
    $env:DNA_OPERATOR_PASSWORD = ([PSCredential]::new('operator', $operatorPassword)).GetNetworkCredential().Password
    if (!$env:DNA_OPERATOR_USERNAME -or $env:DNA_OPERATOR_USERNAME -ieq 'dna_preview') {
        throw 'Use the authorized database operator account. The application account is ineligible.'
    }
    if ($env:DNA_OPERATOR_USERNAME -match '[\x00-\x1f\x7f]') {
        throw 'The operator username contains unsupported control characters.'
    }

    $before = Invoke-OperatorCheck 'live-check'
    Write-Host "Verified live connection: $($before.host):$($before.port)/$($before.schema)"
    Write-Host ''
    Write-Host 'Read-only existing schema and migration ledger:'
    Write-Host ($before.database_schema | ConvertTo-Json -Depth 12)
    if ($before.database_schema.issues.Count) {
        Write-Host 'Schema compatibility issues:'
        $before.database_schema.issues | ForEach-Object { Write-Host "  $_" }
        if (!$DiagnoseOnly) { throw 'Existing migration schema is partial or incompatible. No backup or migration was attempted.' }
    }
    $appliedRequirements = @{
        '2026_12_08_000001_enforce_single_admin' = @('users.dna_admin_slot', 'users.dna_admin_slot_stored_generated', 'users.dna_only_one_admin_unique_index')
        '2026_12_08_000002_add_news_categories_and_featured' = @('news_categories', 'news_categories.columns', 'news_categories.name_unique_index', 'news_categories.slug_unique_index', 'news.category_id', 'news.is_featured', 'news.category_foreign_key')
        '2026_12_08_000003_add_news_translation_approval' = @('news_translations.approved_at')
        '2026_12_08_000004_create_contact_messages' = @('dna_contact_messages', 'dna_contact_messages.columns')
        '2026_12_08_000005_create_news_translation_reviews' = @('news_translations.source_revision', 'news_translation_reviews', 'news_translation_reviews.columns', 'news_translation_reviews.unique_index')
        '2026_12_08_000006_create_page_translations' = @('dna_page_translations', 'dna_page_translations.columns', 'dna_page_translations.unique_index')
    }
    $schemaChecks = $before.database_schema.checks
    $appliedSchemaProblems = @()
    foreach ($name in $before.migration.applied) {
        foreach ($checkName in $appliedRequirements[$name]) {
            $check = $schemaChecks.PSObject.Properties[$checkName]
            if (!$check -or !$check.Value) { $appliedSchemaProblems += "$name is recorded as applied but $checkName is missing." }
        }
    }
    if ($appliedSchemaProblems.Count) {
        $appliedSchemaProblems | ForEach-Object { Write-Host "  $_" }
        if (!$DiagnoseOnly) { throw 'The migration ledger and live schema disagree. No backup or migration was attempted.' }
    }
    Write-Host ''
    Write-Host "Migration ledger present: $($before.migration.ledger)"
    if ($before.migration.ledger) {
        Write-Host 'Applied DNA migrations:'
        if ($before.migration.applied.Count) { $before.migration.applied | ForEach-Object { Write-Host "  $_" } }
        else { Write-Host '  none' }
    } else {
        Write-Host 'No Laravel migration ledger exists; each of the six DNA migrations is pending by ledger state.'
    }
    $pendingNames = @($before.migration.pending)
    $migrationPurposes = @{
        '2026_12_08_000001_enforce_single_admin' = 'Create the migration ledger and enforce one administrator with a generated slot and unique index.'
        '2026_12_08_000002_add_news_categories_and_featured' = 'Create News categories and add category assignment, foreign key, and featured flag.'
        '2026_12_08_000003_add_news_translation_approval' = 'Add approval timestamps to existing News translations.'
        '2026_12_08_000004_create_contact_messages' = 'Create the contact-message inbox table.'
        '2026_12_08_000005_create_news_translation_reviews' = 'Add translation source revisions and create/backfill the translation review queue.'
        '2026_12_08_000006_create_page_translations' = 'Create draft/approved translations for public pages.'
    }
    Write-Host ''
    Write-Host 'Exact migration files and purposes planned, in execution order:'
    if (!$pendingNames.Count) {
        Write-Host '  none'
    } else {
        foreach ($name in $pendingNames) {
            Write-Host "  $migrationDirectory/$name.php"
            Write-Host "    $($migrationPurposes[$name])"
        }
    }
    if ($DiagnoseOnly) {
        Write-Host 'Database connection and read-only verification succeeded. No backup or migration ran.'
        return
    }
    if (!$pendingNames.Count) {
        Write-Host 'No DNA migrations are pending. No backup or migration ran.'
        return
    }

    $connections = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties()
    if ($connections.GetActiveTcpListeners().Port -contains $restorePort) {
        throw 'Disposable restore port 33435 is already in use. No processes were stopped.'
    }

    $folder = Join-Path $env:LOCALAPPDATA ('DNA-migration-backups/' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $folder | Out-Null
    $backup = Join-Path $folder 'dna_news_db.sql'
    $clientOptions = Join-Path $folder 'operator-client.ini'
    $quotedUser = $env:DNA_OPERATOR_USERNAME.Replace('\','\\').Replace('"','\"')
    [IO.File]::WriteAllText($clientOptions, "[client]" + [Environment]::NewLine + 'user="' + $quotedUser + '"', [Text.UTF8Encoding]::new($false))
    $env:MYSQL_PWD = $env:DNA_OPERATOR_PASSWORD
    $ErrorActionPreference = 'Continue'
    $dumpMessages = & $dump "--defaults-file=$clientOptions" --protocol=TCP --host=127.0.0.1 --port=33437 --single-transaction --skip-lock-tables --hex-blob --routines --events --triggers "--result-file=$backup" dna_news_db 2>&1
    $dumpCode = $LASTEXITCODE
    $ErrorActionPreference = $priorPreference
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    Remove-Item -LiteralPath $clientOptions -ErrorAction SilentlyContinue
    if ($dumpCode -ne 0 -or $dumpMessages -or !(Test-Path -LiteralPath $backup)) {
        throw 'Fresh backup failed or emitted a warning. The operator needs sufficient privileges to dump the schema, records, triggers, routines and events. No migration ran.'
    }
    $backupHash = (Get-FileHash -LiteralPath $backup -Algorithm SHA256).Hash

    $restoreDirectory = Join-Path $folder 'disposable-restore'
    $env:DNA_RESTORE_DATADIR = $restoreDirectory
    $installOutput = & $install "--datadir=$restoreDirectory" "--port=$restorePort"
    if ($LASTEXITCODE -ne 0) { throw 'Disposable restore database initialization failed.' }
    $restoreProcess = Start-Process -FilePath $daemon -ArgumentList @('--no-defaults',('"' + "--datadir=$restoreDirectory" + '"'),"--port=$restorePort",'--bind-address=127.0.0.1','--event-scheduler=OFF','--console') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $folder 'restore.out') -RedirectStandardError (Join-Path $folder 'restore.err')
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try {
        $bytes = New-Object byte[] 32
        $rng.GetBytes($bytes)
        $env:DNA_RESTORE_PASSWORD = [BitConverter]::ToString($bytes).Replace('-','').ToLowerInvariant()
    } finally { $rng.Dispose() }
    $restoreReady = $false
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        if ($restoreProcess.HasExited) { throw 'The disposable restore server stopped during initialization.' }
        $socket = [Net.Sockets.TcpClient]::new()
        try {
            $socket.Connect('127.0.0.1', $restorePort)
            $restoreReady = $true
            break
        } catch { Start-Sleep -Milliseconds 250 }
        finally { $socket.Dispose() }
    }
    if (!$restoreReady) { throw 'The disposable restore server did not become ready.' }
    $null = Invoke-OperatorCheck 'restore-init'
    $restoreSecured = $true
    $env:MYSQL_PWD = $env:DNA_RESTORE_PASSWORD
    $sourcePath = $backup.Replace('\','/')
    $ErrorActionPreference = 'Continue'
    $restoreMessages = & $mysql --no-defaults --protocol=TCP --host=127.0.0.1 "--port=$restorePort" --user=root --abort-source-on-error --database=dna_news_db "--execute=source $sourcePath" 2>&1
    $restoreCode = $LASTEXITCODE
    $ErrorActionPreference = $priorPreference
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    if ($restoreCode -ne 0 -or $restoreMessages) { throw 'Restoring the fresh backup failed or emitted a warning. No migration ran.' }

    $restored = Invoke-OperatorCheck 'restore-check'
    if ((Get-SnapshotJson $before.snapshot) -cne (Get-SnapshotJson $restored.snapshot)) {
        throw 'The restored backup differs from the original records or optional DNA tables. No migration ran.'
    }
    Write-Host "Verified backup: $backup"
    Write-Host "SHA-256: $backupHash"
    Write-Host 'Restored on loopback port 33435 and verified users, admin_profiles, news, news_translations, existing optional News tables and the administrator hash.'
    Write-Host ''
    Write-Host 'The existing data will be preserved and migrations will run in filename order. Laravel will create its migration ledger when absent.'
    $approval = Read-Host 'Type APPLY DNA MIGRATION to authorize execution on 127.0.0.1:33437/dna_news_db'
    if ($approval -cne 'APPLY DNA MIGRATION') {
        Write-Host 'Approval was not entered. No live migration ran.'
        return
    }

    $recheck = Invoke-OperatorCheck 'live-check'
    $migrationFilesUnchanged = $true
    foreach ($file in $migrationHashes.Keys) {
        $path = Join-Path $laravel (Join-Path $migrationDirectory $file)
        if ((Get-FileHash -LiteralPath $path -Algorithm SHA256).Hash -ne $migrationHashes[$file]) {
            $migrationFilesUnchanged = $false
        }
    }
    if ((Get-SnapshotJson $before) -cne (Get-SnapshotJson $recheck) -or
        (Get-FileHash -LiteralPath $backup).Hash -ne $backupHash -or !$migrationFilesUnchanged -or
        (@($recheck.migration.pending) -join ',') -cne ($pendingNames -join ',')) {
        throw 'The schema, records, backup, or migration changed after review. No migration ran.'
    }

    $env:DB_CONNECTION = 'mysql'
    $env:DB_HOST = '127.0.0.1'
    $env:DB_PORT = '33437'
    $env:DB_DATABASE = 'dna_news_db'
    $env:DB_USERNAME = $env:DNA_OPERATOR_USERNAME
    $env:DB_PASSWORD = $env:DNA_OPERATOR_PASSWORD
    $env:DB_URL = ''
    $env:DB_SOCKET = ''
    $env:DNA_MIGRATION_APPROVAL = $approval
    $env:DNA_MIGRATION_FILES = ConvertTo-Json -InputObject $pendingNames -Compress
    # Keep Artisan's configuration check in the same process as migration invocation.
    $ErrorActionPreference = 'Continue'
    $execution = & $php $helper migrate 2>&1
    $code = $LASTEXITCODE
    $ErrorActionPreference = $priorPreference
    if ($code -ne 0) {
        $sqlState = [regex]::Match(($execution -join ' '), 'SQLSTATE\[[0-9A-Z]+\]')
        $detail = if ($sqlState.Success) { ' ' + $sqlState.Value } else { '' }
        throw ('Migration failed.' + $detail + ' Inspect the schema and ledger before retrying.')
    }

    $env:DNA_PRESERVATION_BASELINE = Get-SnapshotJson $before.preservation
    $after = Invoke-OperatorCheck 'live-check'
    $requiredChecks = @(
        'users.dna_admin_slot',
        'users.dna_admin_slot_stored_generated',
        'users.dna_admin_slot_expression',
        'users.dna_only_one_admin_unique_index',
        'news_categories',
        'news_categories.columns',
        'news_categories.name_unique_index',
        'news_categories.slug_unique_index',
        'news.category_id',
        'news.is_featured',
        'news.category_foreign_key',
        'news_translations.approved_at',
        'news_translations.source_revision',
        'dna_contact_messages',
        'dna_contact_messages.columns',
        'news_translation_reviews',
        'news_translation_reviews.columns',
        'dna_page_translations',
        'dna_page_translations.columns'
    )
    $schemaChecks = $after.database_schema.checks
    $missingChecks = @($requiredChecks | Where-Object {
        $check = $schemaChecks.PSObject.Properties[$_]
        !$check -or !$check.Value -or ($_ -eq 'users.dna_admin_slot_expression' -and $check.Value -cne "casewhenrole='admin'then1elsenullend")
    })
    if (!$after.migration.ledger -or $after.migration.pending.Count -gt 0 -or $missingChecks.Count -gt 0) {
        throw ('Migration completed but ledger or schema verification failed. Do not retry. Missing checks: ' + ($missingChecks -join ', '))
    }
    if ((Get-SnapshotJson $before.preservation) -cne (Get-SnapshotJson $after.preservation)) {
        throw 'Pre-existing DNA data differs from its verified pre-migration baseline. Stop and investigate.'
    }

    foreach ($key in @('DB_CONNECTION','DB_HOST','DB_PORT','DB_DATABASE','DB_USERNAME','DB_PASSWORD','DB_URL','DB_SOCKET')) {
        [Environment]::SetEnvironmentVariable($key,$null,'Process')
    }
    [Environment]::SetEnvironmentVariable('DNA_MIGRATION_FILES',$null,'Process')
    [Environment]::SetEnvironmentVariable('DNA_PRESERVATION_BASELINE',$null,'Process')
    & $php artisan dna:cutover-status --no-ansi
    if ($LASTEXITCODE -ne 0) { throw 'The normal Laravel configuration did not verify the completed migration.' }
    & $php artisan migrate:status --no-ansi
    if ($LASTEXITCODE -ne 0) { throw 'Migration status could not be read under the normal Laravel configuration.' }

    $baseUrl = 'http://localhost:8000'
    foreach ($path in @('/', '/news', '/admin/login')) {
        $result = Get-HttpResult ($baseUrl + $path)
        if ($result.Status -ne 200) { throw "HTTP verification failed for $path with status $($result.Status)." }
        Write-Host "HTTP $($result.Status) $path"
    }
    $adminResult = Get-HttpResult ($baseUrl + '/admin/news')
    if ($adminResult.Status -ne 302 -or $adminResult.Location -notmatch '/admin/login/?$') {
        throw "Unauthenticated /admin/news did not redirect to administrator login (HTTP $($adminResult.Status))."
    }
    Write-Host "HTTP $($adminResult.Status) /admin/news (redirects to administrator login as expected)"

    $catalogResult = Get-HttpResult ($baseUrl + '/api/news-catalog')
    if ($catalogResult.Status -ne 200) { throw "News catalog HTTP verification failed with status $($catalogResult.Status)." }
    $catalog = $catalogResult.Content | ConvertFrom-Json
    $articles = @($catalog.articles.data)
    if ($articles.Count) {
        $articlePath = [string]$articles[0].url
        if (!$articlePath.StartsWith('/news/', [StringComparison]::Ordinal)) {
            throw 'The News catalog returned an unexpected article URL.'
        }
        $articleResult = Get-HttpResult ($baseUrl + $articlePath)
        if ($articleResult.Status -ne 200) { throw "Individual News article HTTP verification failed with status $($articleResult.Status)." }
        Write-Host "HTTP $($articleResult.Status) $articlePath"
    } else {
        Write-Host 'No published News article exists to test an individual article route.'
    }

    Write-Host 'Applied and verified migration files:'
    foreach ($name in $pendingNames) { Write-Host "  $migrationDirectory/$name.php" }
    Write-Host 'Verified all six migration ledger entries, required schema, preserved existing DNA records and existing administrator password hash.'
} finally {
    if ($clientOptions) { Remove-Item -LiteralPath $clientOptions -ErrorAction SilentlyContinue }
    if ($restoreProcess -and !$restoreProcess.HasExited) {
        if ($restoreSecured) {
            $env:MYSQL_PWD = $env:DNA_RESTORE_PASSWORD
            try { & $mysqlAdmin --no-defaults --protocol=tcp --host=127.0.0.1 "--port=$restorePort" --user=root shutdown 2>$null | Out-Null }
            catch { }
        }
        if (!$restoreProcess.WaitForExit(5000)) { $restoreProcess.Kill(); $restoreProcess.WaitForExit() }
    }
    if ($restoreDirectory -and (Test-Path -LiteralPath $restoreDirectory -PathType Container)) {
        $disposable = Get-Item -LiteralPath $restoreDirectory
        $expected = Join-Path (Resolve-Path -LiteralPath $folder).Path 'disposable-restore'
        if ($disposable.FullName -ieq $expected -and !($disposable.Attributes -band [IO.FileAttributes]::ReparsePoint)) {
            Remove-Item -LiteralPath $disposable.FullName -Recurse -Force -ErrorAction SilentlyContinue
        }
    }
    foreach ($key in $runtimeSettings) {
        [Environment]::SetEnvironmentVariable($key,$originalSettings[$key],'Process')
    }
    Remove-Variable operatorUsername,operatorPassword,execution,dumpMessages,restoreMessages -ErrorAction SilentlyContinue
    if ((Get-Location).Path -eq $laravel) { Pop-Location }
    $ErrorActionPreference = $priorPreference
}
