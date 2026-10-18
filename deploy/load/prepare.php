<?php

/*
 * Load-test accounts (Phase 16c, docs/operations/LOAD_TEST.md): customers
 * created through the registration action and a token for each, plus a
 * token for every demo staff account. Throwaway stacks only: refuses unless
 * APP_URL is a *.test host. Run inside the app container:
 *
 *   docker compose … exec -T app php < deploy/load/prepare.php > tokens.json
 *
 * LOAD_CUSTOMERS (default 200) sets how many customers; the API allows each
 * user 120 requests a minute, so the test spreads its requests over them.
 */

declare(strict_types=1);

use App\Actions\Auth\RegisterCustomer;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
if (! str_ends_with($host, '.test')) {
    fwrite(STDERR, "Refusing: APP_URL is {$host}, not a .test host — load-test accounts are for throwaway stacks only.\n");
    exit(1);
}

$count = (int) (getenv('LOAD_CUSTOMERS') ?: 200);
$customers = [];
for ($i = 1; $i <= $count; $i++) {
    $email = sprintf('load-%03d@load.test', $i);
    $user = User::query()->where('email', $email)->first()
        ?? app(RegisterCustomer::class)->handle([
            'name' => "Load customer {$i}",
            'phone' => sprintf('+99899%07d', $i),
            'email' => $email,
            'password' => Str::random(32),
        ], 'load-test', null)['user'];
    $customers[] = $user->issueAccessToken('load-test')->plainTextToken;
}

$staff = User::query()
    ->whereIn('email', ['owner@demo.local', 'employee.a@demo.local', 'employee.b@demo.local', 'employee.c@demo.local'])
    ->orderBy('id')
    ->get()
    ->map(fn (User $user) => ['email' => $user->email, 'token' => $user->issueAccessToken('load-test')->plainTextToken])
    ->all();

echo json_encode(['customers' => $customers, 'staff' => $staff], JSON_THROW_ON_ERROR), "\n";
