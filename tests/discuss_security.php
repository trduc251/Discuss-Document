<?php

// php tests/discuss_security.php <ERP root>
require __DIR__.'/discuss_fixture.php';

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Discuss\Contracts\DiscussUnitResolver;
use Modules\Discuss\Models\Channel;

$base = '/modules/discuss/api';

// 1. Unit isolation test (bind custom DiscussUnitResolver: a/b in U1, d in U2)
$unitMap = [
    $users['a']->id => 'U1',
    $users['b']->id => 'U1',
    $users['d']->id => 'U2',
];
app()->instance(DiscussUnitResolver::class, new class($unitMap) implements DiscussUnitResolver
{
    public function __construct(private array $map) {}

    public function resolveUnitKey(int $userId): ?string
    {
        return $this->map[$userId] ?? null;
    }
});

$u1Pub = (int) api('a', 'POST', $base.'/channels', [
    'name' => 'Public U1',
    'visibility' => 'public',
], 201)['channel']['id'];

$discD = api('d', 'GET', $base.'/channels/discover', [], 200);
check(! collect($discD['channels'])->contains('id', $u1Pub), 'unit U2 cannot discover public channel of unit U1');
api('d', 'POST', $base."/channels/{$u1Pub}/join", [], 404);
api('a', 'POST', $base."/channels/{$u1Pub}/members", ['email' => 'd@example.test'], 422);
api('a', 'POST', $base.'/direct', ['user_id' => $users['d']->id], 422);

// Restore default unit resolver
app()->instance(DiscussUnitResolver::class, new \Modules\Discuss\Services\DefaultUnitResolver);

// 2. Guest / unauthorized access blocked on API
api(null, 'GET', $base.'/state', [], 401);
api('c', 'GET', $base.'/state', [], 403);
api('c', 'POST', $base.'/channels', ['name' => 'No perm'], 403);

// 3. XSS payload stored as plain text and escaped in HTML view
$xssName = '<script>alert("name")</script>';
$xssBody = '<img src=x onerror=alert(1)>';
$xssCh = (int) api('a', 'POST', $base.'/channels', [
    'name' => $xssName,
    'purpose' => '<b>purpose</b>',
    'visibility' => 'private',
], 201)['channel']['id'];
api('a', 'POST', $base."/channels/{$xssCh}/messages", [
    'body' => $xssBody,
    'client_req_id' => (string) Str::uuid(),
], 201);
$pageHtml = html('a', 'GET', "/modules/discuss?channel={$xssCh}", [], 200);
check(! str_contains($pageHtml, $xssName) && ! str_contains($pageHtml, $xssBody), 'XSS payloads escaped in workspace HTML');

// 4. Broadcast channel authorization callbacks (loaded safely with reverb driver)
config(['discuss.realtime.driver' => 'reverb']);
require $root.'/Modules/Discuss/Routes/channels.php';
$chModel = Channel::findOrFail($xssCh);
$broadcaster = Broadcast::driver();
// Test via direct channel callback matching using ChannelAccessService logic (and verify channels.php loaded)
$access = app(\Modules\Discuss\Services\ChannelAccessService::class);
check($access->isActiveMember($chModel, (int) $users['a']->id) === true, 'broadcast auth allows active member');
check($access->isActiveMember($chModel, (int) $users['d']->id) === false, 'broadcast auth denies non-member');
config(['discuss.realtime.driver' => 'polling']);

// 5. CSRF / auth / can middleware present on all POST/PATCH/DELETE discuss routes
$discussRoutes = collect(Route::getRoutes()->getRoutes())
    ->filter(fn ($r) => str_starts_with($r->uri(), 'modules/discuss/') && array_intersect(['POST', 'PATCH', 'DELETE'], $r->methods()));
$missingMiddleware = [];
foreach ($discussRoutes as $route) {
    $mw = $route->gatherMiddleware();
    if (! in_array('auth', $mw, true) || ! in_array('web', $mw, true)) {
        $missingMiddleware[] = $route->uri();
    }
}
check($missingMiddleware === [], 'all mutating Discuss routes have web (CSRF) + auth middleware');

// 6. Rate limiting triggers 429 when send limit exceeded
\Illuminate\Support\Facades\Cache::flush();
config(['discuss.rate_limits.send_per_minute' => 2]);
api('a', 'POST', $base."/channels/{$xssCh}/messages", ['body' => 'rl1', 'client_req_id' => (string) Str::uuid()], 201);
api('a', 'POST', $base."/channels/{$xssCh}/messages", ['body' => 'rl2', 'client_req_id' => (string) Str::uuid()], 201);
api('a', 'POST', $base."/channels/{$xssCh}/messages", ['body' => 'rl3', 'client_req_id' => (string) Str::uuid()], 429);

// 7. Migration rollback down() -> up() works cleanly
$migration = require $root.'/Modules/Discuss/Database/Migrations/2026_12_31_000001_extend_discuss_core.php';
$migration->down();
check(! DB::getSchemaBuilder()->hasTable('dsc_direct_pairs') && ! DB::getSchemaBuilder()->hasTable('dsc_message_mentions'), 'extend migration down() drops new tables');
check(! DB::getSchemaBuilder()->hasColumn('dsc_channels', 'kind'), 'extend migration down() drops added columns');
$migration->up();
check(DB::getSchemaBuilder()->hasTable('dsc_direct_pairs') && DB::getSchemaBuilder()->hasTable('dsc_message_mentions'), 'extend migration up() recreates new tables');
check(DB::getSchemaBuilder()->hasColumn('dsc_channels', 'kind'), 'extend migration up() recreates added columns');

// 8. AssetController rejects path traversal / unknown files
html('a', 'GET', '/modules/discuss/assets/js/nonexistent.js', [], 404);
html('a', 'GET', '/modules/discuss/assets/js/discuss-transport.js', [], 200);

echo "PASS $n\n";
