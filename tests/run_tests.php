<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Database.php';
require_once __DIR__ . '/../app/Helpers.php';
require_once __DIR__ . '/../app/Auth.php';

$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. PostgreSQL SQL translator tests
$sql1 = Database::translateSqlForPgsql("SELECT * FROM `BusinessMembership` WHERE `userId` = ? AND `isActive` = 1");
assertTrue($sql1 === 'SELECT * FROM "BusinessMembership" WHERE "userId" = ? AND "isActive" = true', 'PgSQL translates backticks & boolean = 1');

$sql2 = Database::translateSqlForPgsql("SELECT * FROM `KhCategory` WHERE isActive = 0 AND name LIKE ?");
assertTrue($sql2 === 'SELECT * FROM "KhCategory" WHERE "isActive" = false AND name ILIKE ?', 'PgSQL translates unquoted camelCase, = 0, and ILIKE');

$sql3 = Database::translateSqlForPgsql("SELECT * FROM `PlatformSetting` WHERE `key` = 'isActive = 1'");
assertTrue($sql3 === 'SELECT * FROM "PlatformSetting" WHERE "key" = \'isActive = 1\'', 'PgSQL preserves single-quoted string literals');

// 2. Helpers tests
assertTrue(Helpers::amountToWordsIndian(1250.50) === 'One Thousand Two Hundred Fifty Rupees and Fifty Paise Only', 'Indian amount to words formatting');
$sig = Helpers::makeShareSig('INVOICE', 'inv_1', 'biz_1');
assertTrue(Helpers::verifyShareSig($sig, 'INVOICE', 'inv_1', 'biz_1'), 'Share signature verifies valid HMAC');
assertTrue(!Helpers::verifyShareSig($sig, 'INVOICE', 'inv_2', 'biz_1'), 'Share signature rejects tampered entityId');

// 3. RBAC permission tests
$ownerSession = ['activeBusiness' => ['role' => 'BUSINESS_OWNER', 'erpRole' => 'OWNER', 'permissions' => []]];
assertTrue(Auth::hasPermission($ownerSession, 'VOUCHERS_POST'), 'Owner always has VOUCHERS_POST permission');

$viewerSession = ['activeBusiness' => ['role' => 'VIEWER', 'erpRole' => 'VIEWER', 'permissions' => Auth::defaultPermissionsForRole('VIEWER')]];
assertTrue(Auth::hasPermission($viewerSession, 'INVOICES_VIEW'), 'Viewer has INVOICES_VIEW');
assertTrue(!Auth::hasPermission($viewerSession, 'VOUCHERS_POST'), 'Viewer denied VOUCHERS_POST');

$accSession = ['activeBusiness' => ['role' => 'ACCOUNTANT', 'erpRole' => 'ACCOUNTANT', 'permissions' => Auth::defaultPermissionsForRole('ACCOUNTANT')]];
assertTrue(Auth::hasPermission($accSession, 'VOUCHERS_POST'), 'Accountant has VOUCHERS_POST');

// 4. Multi-industry category resolution tests
assertTrue(Helpers::resolveBusinessCategory('Retail & Wholesale') === 'GENERAL', 'Retail maps to GENERAL');
assertTrue(Helpers::resolveBusinessCategory('Cafe') === 'RESTAURANT', 'Cafe maps to RESTAURANT');
assertTrue(Helpers::resolveBusinessCategory('Fleet Operator') === 'TRANSPORT', 'Fleet Operator maps to TRANSPORT');
assertTrue(Helpers::resolveBusinessCategory('Coaching Classes') === 'COACHING', 'Coaching Classes maps to COACHING');
assertTrue(Helpers::resolveBusinessCategory('Civil Contractor') === 'CONSTRUCTION', 'Civil Contractor maps to CONSTRUCTION');

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
