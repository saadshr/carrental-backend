<?php

use App\Models\Car;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

// Only the frontend's isolated browser runner should execute this fixture.
$database = getenv('DB_DATABASE');
$directory = $database ? realpath(dirname($database)) : false;
if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite' || getenv('SAADRENT_E2E') !== '1'
    || ! $directory || ! str_starts_with(basename($directory), 'saadrent-e2e-') || basename($database) !== 'browser.sqlite'
    || ! is_file($database) || filesize($database) !== 0 || strlen(getenv('SAADRENT_DEMO_PASSWORD') ?: '') < 12) {
    fwrite(STDERR, "Refusing browser fixtures outside a new disposable SQLite test database.\n");
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
// Do not let an inherited database URL or cached config redirect fixture writes.
config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.database' => $database]);
if ($kernel->call('migrate', ['--force' => true]) !== 0) {
    fwrite(STDERR, $kernel->output());
    exit(1);
}
$kernel->call('db:seed', ['--class' => 'CarSeeder', '--force' => true]);
if (Car::count() !== 7 || ! User::where('email', 'admin@carrental.com')->where('role', 'admin')->exists()) {
    fwrite(STDERR, "Browser fixture preparation failed.\n");
    exit(1);
}
echo "Prepared seven vehicles and an ephemeral administrator in disposable SQLite.\n";
