<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Middleware\AuthMiddleware;
use App\Services\AuthorizationService;
use App\Services\DepreciationSetupService;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

AuthMiddleware::handle();

if (!(new AuthorizationService())->canAccessAssetMaterialAreas()) {
    http_response_code(403);
    exit('Access denied. Depreciation setup is available to Asset Managers only.');
}

$workbook = (new DepreciationSetupService())->buildTemplate();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="depreciation-setup-' . date('Y-m-d') . '.xlsx"');
header('Cache-Control: no-store');

(new Xlsx($workbook))->save('php://output');
exit;