<?php
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('dna:cutover-status', function () {
    $connection = DB::connection();
    $settings = $connection->getConfig();
    $identity = $connection->selectOne('SELECT DATABASE() AS database_name, @@port AS port');
    $schema = $connection->getSchemaBuilder();
    $correctTarget = ($settings['host'] ?? null) === '127.0.0.1'
        && (int) ($settings['port'] ?? 0) === 33437
        && (int) $identity->port === 33437
        && $identity->database_name === 'dna_news_db';
    $this->line('DNA target 127.0.0.1:33437/dna_news_db: '.($correctTarget ? 'matches' : 'does not match'));
    if (!$correctTarget) return 1;

    $checks = [
        'Migration recorded' => $schema->hasTable('migrations') && $connection->table('migrations')
            ->where('migration', '2026_12_08_000001_enforce_single_admin')->exists(),
        'Administrator slot exists' => $schema->hasColumn('users', 'dna_admin_slot'),
        'Newsroom access installed' => $schema->hasTable('newsroom_access')
            && !$schema->hasIndex('users', 'dna_only_one_admin', 'unique'),
        'Active Super Admin exists' => $schema->hasTable('newsroom_access')
            && $connection->table('newsroom_access')->where('role','super_admin')->where('active',true)->exists(),
    ];

    foreach ($checks as $label => $passed) $this->line($label.': '.($passed ? 'yes' : 'no'));
    $this->line('Google Cloud Translation key: '.(trim((string) config('services.dna_translation.key')) === '' ? 'missing' : 'configured'));
    $this->line('Live administrator sign-in and website-owner approval are separate checks.');
    return in_array(false, $checks, true) ? 1 : 0;
})->purpose('Read-only verification of the approved DNA database migration target and constraints');

Artisan::command('dna:recover-admin', function () {
    $email = strtolower(trim((string) $this->ask('Existing administrator email')));
    $user = User::where('role', 'admin')->where('email',$email)
        ->whereHas('access',fn($q)=>$q->where('role','super_admin')->where('active',true))->first();
    if (!$user) {
        $this->error('This does not match the existing administrator.');
        return 1;
    }
    $password = $this->secret('New password');
    $repeat = $this->secret('Confirm password');
    if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0") || $repeat !== $password) {
        $this->error('Passwords must match and contain 12 to 72 bytes.');
        return 1;
    }
    User::whereKey($user->id)->where('role', 'admin')->update([
        'password' => \Illuminate\Support\Facades\Hash::make($password),
        'auth_version' => DB::raw('auth_version + 1'),
    ]);
    $this->info('Password changed. Previous sessions are invalid.');
    return 0;
})->purpose('Recover the existing administrator account from a trusted terminal');

