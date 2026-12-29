<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Helpers\Csrf;
use App\Middleware\AuthMiddleware;
use App\Services\AuthorizationService;
use App\Services\DepreciationSetupService;

AuthMiddleware::handle();

$authorization = new AuthorizationService();

if (!$authorization->canAccessAssetMaterialAreas()) {
    http_response_code(403);
    exit('Access denied. Depreciation setup is available to Asset Managers only.');
}

header('Cache-Control: no-store');

$setupService = new DepreciationSetupService();

// Default: the end of last month, or of this month during its last week.
$today = new DateTimeImmutable('today');
$asOf = (int) $today->format('t') - (int) $today->format('j') < 7
    ? $today->format('Y-m-t')
    : $today->modify('last day of last month')->format('Y-m-d');

$error = null;
$results = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $upload = $_FILES['setup_file'] ?? null;
    $tmpName = is_array($upload) ? (string) ($upload['tmp_name'] ?? '') : '';

    try {
        if (!Csrf::validate($_POST[CSRF_TOKEN_NAME] ?? null)) {
            throw new RuntimeException('Your session has expired. Refresh the page and try again.');
        }

        $asOf = trim((string) ($_POST['as_of'] ?? ''));

        if (
            !is_array($upload)
            || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || !is_uploaded_file($tmpName)
        ) {
            throw new RuntimeException('Select the completed Excel template.');
        }

        if ((int) $upload['size'] > 5 * 1024 * 1024) {
            throw new RuntimeException('The file must not be larger than 5 MB.');
        }

        $results = $setupService->validateRows(
            $setupService->readWorkbook($tmpName),
            $asOf
        );
    } catch (RuntimeException $exception) {
        $error = $exception instanceof PDOException
            ? 'Unable to check the file right now.'
            : $exception->getMessage();
    } finally {
        // The uploaded figures are never kept on the server.
        if ($tmpName !== '' && is_uploaded_file($tmpName)) {
            @unlink($tmpName);
        }
    }
}

$pending = $setupService->getPendingAssets();

$valid = array_values(array_filter(
    $results ?? [],
    static fn(array $row): bool => $row['errors'] === []
));
$invalidCount = count($results ?? []) - count($valid);

$payload = array_map(
    static fn(array $row): array => array_intersect_key(
        $row,
        array_flip(['row', 'asset_code', 'cost', 'life', 'salvage', 'start_date', 'accumulated'])
    ),
    $valid
);

$money = static fn(?float $value): string =>
    $value === null ? '—' : '₱' . number_format($value, 2);

$pageTitle = 'Depreciation Setup';
$pageStylesheet = 'css/reports.css';

require_once dirname(__DIR__) . '/includes/app_header.php';
?>

<div class="mb-4">
    <div class="text-muted small mb-1">Reports &amp; Analytics</div>
    <h1 class="h3 mb-1">Depreciation Setup</h1>
    <p class="text-muted mb-0">
        Create schedules for many assets at once, including depreciation already recorded by Finance.
    </p>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($results !== null): ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h2 class="h5 mb-1">Preview as of <?= e($asOf) ?></h2>
            <p class="text-muted small mb-0">
                <?= count($valid) ?> ready, <?= $invalidCount ?> with errors. Nothing has been saved yet.
            </p>
        </div>
        <div class="card-body">
            <div class="table-responsive" style="max-height: 60vh;">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Row</th>
                            <th>Asset</th>
                            <th class="text-end">Cost</th>
                            <th class="text-end">Life</th>
                            <th class="text-end">Salvage</th>
                            <th>Start Date</th>
                            <th class="text-end">Accumulated</th>
                            <th class="text-end">Book Value</th>
                            <th class="text-end">Monthly</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($results as $row): ?>
                            <tr>
                                <td><?= (int) $row['row'] ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($row['asset_name']) ?></div>
                                    <div class="text-muted small"><?= e($row['asset_code']) ?></div>
                                </td>
                                <td class="text-end text-nowrap"><?= e($money($row['cost'])) ?></td>
                                <td class="text-end"><?= e($row['life'] === null ? '—' : (string) $row['life']) ?></td>
                                <td class="text-end text-nowrap"><?= e($money($row['salvage'])) ?></td>
                                <td class="text-nowrap"><?= e($row['start_date']) ?></td>
                                <td class="text-end text-nowrap"><?= e($money($row['accumulated'])) ?></td>
                                <?php if ($row['errors'] === []): ?>
                                    <td class="text-end text-nowrap"><?= e($money($row['book_value'])) ?></td>
                                    <td class="text-end text-nowrap"><?= e($money($row['monthly'])) ?></td>
                                <?php else: ?>
                                    <td class="text-end">—</td>
                                    <td class="text-end">—</td>
                                <?php endif; ?>
                                <td style="min-width: 220px;">
                                    <?php if ($row['errors'] !== []): ?>
                                        <span class="badge text-bg-danger">Error</span>
                                    <?php elseif ($row['warnings'] !== []): ?>
                                        <span class="badge text-bg-warning">Check</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-success">Ready</span>
                                    <?php endif; ?>
                                    <?php foreach (array_merge($row['errors'], $row['warnings']) as $message): ?>
                                        <div class="small"><?= e($message) ?></div>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($invalidCount > 0): ?>
                <p class="mt-3 mb-0">
                    Rows with errors will not be saved. Correct them in the file and upload it again.
                </p>
            <?php endif; ?>

            <div class="d-flex flex-wrap gap-2 mt-3">
                <?php if ($valid !== []): ?>
                    <form method="post"
                        action="<?= e(base_url('/public/reports/depreciation_setup_process.php')) ?>"
                        data-swal-confirm="true"
                        data-swal-title="Create <?= count($valid) ?> schedule(s)?"
                        data-swal-text="Cost, useful life and salvage value will be locked for these assets. This cannot be undone in the system."
                        data-swal-confirm-text="Yes, Create">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="as_of" value="<?= e($asOf) ?>">
                        <input type="hidden" name="rows" value="<?= e(json_encode($payload, JSON_THROW_ON_ERROR)) ?>">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-check me-1"></i>
                            Create <?= count($valid) ?> Schedule(s)
                        </button>
                    </form>
                <?php endif; ?>
                <a href="<?= e(base_url('/public/reports/depreciation_setup.php')) ?>" class="btn btn-outline-secondary">
                    Discard
                </a>
            </div>
        </div>
    </div>

<?php else: ?>

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5">1. Download the template</h2>
                    <p>
                        It lists the <?= count($pending['ready']) ?> asset(s) that have a price but no schedule.
                        Fill in the yellow columns on your own computer.
                    </p>
                    <a href="<?= e(base_url('/public/reports/depreciation_setup_template.php')) ?>"
                        class="btn btn-outline-success">
                        <i class="fa-solid fa-file-excel me-1"></i> Download Template
                    </a>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h2 class="h5">2. Upload and check</h2>
                    <form method="post" enctype="multipart/form-data">
                        <?= Csrf::field() ?>
                        <div class="mb-3">
                            <label class="form-label" for="as_of">Accumulated depreciation is as of</label>
                            <input type="date" class="form-control" id="as_of" name="as_of"
                                value="<?= e($asOf) ?>" required>
                            <div class="form-text">
                                Use the last day of a month. Automatic posting continues from the next month.
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="setup_file">Completed template (.xlsx)</label>
                            <input type="file" class="form-control" id="setup_file" name="setup_file"
                                accept=".xlsx" required>
                            <div class="form-text">
                                The file is deleted right after it is checked. You will see a preview before anything is saved.
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-upload me-1"></i> Upload and Preview
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <?php if ($pending['without_cost'] !== []): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h2 class="h5 mb-1"><?= count($pending['without_cost']) ?> asset(s) without a price</h2>
                <p class="text-muted small mb-0">
                    These are not in the template. The Property Custodian must add a price first.
                </p>
            </div>
            <div class="card-body table-responsive" style="max-height: 320px;">
                <table class="table table-sm mb-0">
                    <tbody>
                        <?php foreach ($pending['without_cost'] as $asset): ?>
                            <tr>
                                <td class="text-nowrap"><?= e($asset['asset_code']) ?></td>
                                <td><?= e($asset['asset_name']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/app_footer.php'; ?>