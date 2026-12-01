<?php

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\AdminRecordConstraint;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use Illuminate\Http\Request;

/*
 * Router of the browser-verification server (php -S, see serve.sh) — the same request handling as public/index.php,
 * refusing to serve unless `main` is the disposable harness database. With W2A_CONC_DEMO_DENY_AUDIO_MIRRORS=1 it adds
 * ONE demonstration restriction to AdminRecordAuthorizer — a new mirror (`khotab.addmirror`) or a family bulk deletion
 * (`khotab.delitem` on a member's section) refused on audio materials — so the browser can show the "visible but not
 * modifiable" state (D7), which the current permission model never produces on its own for an admin who sees both
 * sections. Super-admins are never restricted (AdminRecordAuthorizer).
 */

$root = dirname(__DIR__, 3);
$uri = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($uri !== '/' && is_file($root.'/public'.$uri)) {
    return false;
}
if (getenv('DB_MAIN_DATABASE') !== 'w2a_conc' || getenv('DB_MAIN_USERNAME') !== 'w2a_conc_user') {
    http_response_code(500);
    exit('browser harness: main is not the disposable database');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
if (getenv('W2A_CONC_DEMO_DENY_AUDIO_MIRRORS') === '1') {
    $app->extend(AdminRecordAuthorizer::class, fn ($authorizer) => new AdminRecordAuthorizer([
        ...$authorizer->constraints(),
        new class implements AdminRecordConstraint
        {
            public function appliesTo(string $permission, object $record): bool
            {
                return in_array($permission, ['khotab.addmirror', 'khotab.delitem'], true) && $record instanceof KhotabMediaTarget;
            }

            public function permits(AdminUser $admin, string $permission, object $record): bool
            {
                return $record->vedio === 1;
            }
        },
    ]));
}
$app->usePublicPath($root.'/public');
$app->handleRequest(Request::capture());
