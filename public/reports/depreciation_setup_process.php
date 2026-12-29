<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Csrf;
use App\Middleware\AuthMiddleware;
use App\Services\AuthorizationService;
use App\Services\DepreciationSetupService;

AuthMiddleware::handle();

if (!(new AuthorizationService())->canAccessAssetMaterialAreas()) {
    http_response_code(403);
    exit('Access denied. Depreciation setup is available to Asset Managers only.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}

if (!Csrf::validate($_POST[CSRF_TOKEN_NAME] ?? null)) {
    http_response_code(419);
    exit('Your session or security token has expired. Please go back, refresh and try again.');
}

set_time_limit(300);

try {
    $rows = json_decode((string) ($_POST['rows'] ?? ''), true);

    $created = (new DepreciationSetupService())->createSchedules(
        is_array($rows) ? $rows : [],
        (string) ($_POST['as_of'] ?? ''),
        (int) Auth::id()
    );

    Session::set('swal_flash', [
        'icon' => 'success',
        'title' => 'Schedules created',
        'text' => $created . ' depreciation schedule(s) were created. Due months will be posted automatically.',
    ]);
} catch (RuntimeException $exception) {
    // PDOException is a RuntimeException, but its message is technical.
    $isDatabaseError = $exception instanceof PDOException;

    if ($isDatabaseError) {
        error_log('Depreciation setup failed: ' . $exception->getCode());
    }

    Session::set('swal_flash', [
        'icon' => 'error',
        'title' => 'Setup not saved',
        'text' => $isDatabaseError
            ? 'Unable to save the schedules. Nothing was saved.'
            : $exception->getMessage(),
    ]);
} catch (Throwable $exception) {
    error_log('Depreciation setup failed: ' . $exception::class);

    Session::set('swal_flash', [
        'icon' => 'error',
        'title' => 'Setup not saved',
        'text' => 'Unable to save the schedules. Nothing was saved.',
    ]);
}

header('Location: ' . base_url('/public/reports/depreciation_setup.php'));
exit;