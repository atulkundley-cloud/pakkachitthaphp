<?php
declare(strict_types=1);

class Auth
{
    public const SESSION_COOKIE_NAME = 'lenden_session_token';
    private const SESSION_TTL_DAYS = 7;

    private static ?array $cachedSession = null;
    private static bool $sessionLoaded = false;

    public static function extractToken(): ?string
    {
        if (!empty($_COOKIE[self::SESSION_COOKIE_NAME])) {
            return trim((string)$_COOKIE[self::SESSION_COOKIE_NAME]);
        }
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $k => $v) {
            $lk = strtolower((string)$k);
            if ($lk === 'authorization' || $lk === 'x-session-token') {
                $val = trim((string)$v);
                if (stripos($val, 'Bearer ') === 0) {
                    return trim(substr($val, 7));
                }
                if ($val !== '') return $val;
            }
        }
        if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $val = trim((string)$_SERVER['HTTP_AUTHORIZATION']);
            return stripos($val, 'Bearer ') === 0 ? trim(substr($val, 7)) : $val;
        }
        if (!empty($_SERVER['HTTP_X_SESSION_TOKEN'])) {
            return trim((string)$_SERVER['HTTP_X_SESSION_TOKEN']);
        }
        return null;
    }

    public static function normalizeErpRole(string $role): string
    {
        return match ($role) {
            'BUSINESS_OWNER', 'OWNER' => 'OWNER',
            'MANAGER' => 'MANAGER',
            'ACCOUNTANT' => 'ACCOUNTANT',
            'BILLING_STAFF', 'OPERATOR' => 'OPERATOR',
            'INVENTORY_MANAGER' => 'INVENTORY_MANAGER',
            'VIEWER' => 'VIEWER',
            default => $role,
        };
    }

    public static function defaultPermissionsForRole(string $role): array
    {
        $all = [
            'INVOICES_VIEW', 'INVOICES_CREATE', 'INVOICES_EDIT', 'INVOICES_VOID',
            'CUSTOMERS_VIEW', 'CUSTOMERS_MANAGE',
            'INVENTORY_VIEW', 'INVENTORY_MANAGE',
            'PURCHASES_VIEW', 'PURCHASES_MANAGE',
            'EXPENSES_VIEW', 'EXPENSES_MANAGE',
            'REPORTS_VIEW', 'GST_FILE',
            'ACCOUNTING_VIEW', 'ACCOUNTING_MANAGE', 'VOUCHERS_POST',
            'STAFF_MANAGE', 'SETTINGS_MANAGE', 'BRANCHES_MANAGE',
            'APPROVALS_DECIDE', 'AUDIT_VIEW',
            'RESTAURANT_POS', 'RESTAURANT_KDS', 'RESTAURANT_MANAGE',
        ];
        return match (self::normalizeErpRole($role)) {
            'OWNER' => $all,
            'MANAGER' => array_values(array_diff($all, ['SETTINGS_MANAGE', 'BRANCHES_MANAGE'])),
            'ACCOUNTANT' => [
                'INVOICES_VIEW', 'CUSTOMERS_VIEW', 'PURCHASES_VIEW', 'EXPENSES_VIEW', 'EXPENSES_MANAGE',
                'REPORTS_VIEW', 'GST_FILE', 'ACCOUNTING_VIEW', 'ACCOUNTING_MANAGE', 'VOUCHERS_POST', 'AUDIT_VIEW',
            ],
            'OPERATOR' => ['INVOICES_VIEW', 'INVOICES_CREATE', 'CUSTOMERS_VIEW', 'CUSTOMERS_MANAGE', 'INVENTORY_VIEW', 'RESTAURANT_POS', 'RESTAURANT_KDS'],
            'INVENTORY_MANAGER' => ['INVENTORY_VIEW', 'INVENTORY_MANAGE', 'PURCHASES_VIEW', 'PURCHASES_MANAGE', 'CUSTOMERS_VIEW'],
            'VIEWER' => ['INVOICES_VIEW', 'CUSTOMERS_VIEW', 'INVENTORY_VIEW', 'PURCHASES_VIEW', 'REPORTS_VIEW', 'ACCOUNTING_VIEW'],
            default => ['INVOICES_VIEW', 'CUSTOMERS_VIEW'],
        };
    }

    public static function getCurrentSession(): ?array
    {
        if (self::$sessionLoaded) {
            return self::$cachedSession;
        }
        self::$sessionLoaded = true;

        $token = self::extractToken();
        if (!$token) {
            return null;
        }

        $pinCol = Database::hasColumn('User', 'securityPinHash') ? 'u.securityPinHash AS u_securityPinHash' : 'NULL AS u_securityPinHash';
        $session = Database::fetch(
            "SELECT s.*, u.id AS u_id, u.email AS u_email, u.name AS u_name, u.phone AS u_phone,
                    u.platformRole AS u_platformRole, u.isDemo AS u_isDemo, u.isSuspended AS u_isSuspended,
                    u.preferredLanguage AS u_preferredLanguage, u.avatarUrl AS u_avatarUrl,
                    u.upiId AS u_upiId, u.upiQrImageUrl AS u_upiQrImageUrl,
                    u.upiBeneficiaryName AS u_upiBeneficiaryName, {$pinCol},
                    u.createdAt AS u_createdAt
             FROM `Session` s
             JOIN `User` u ON u.id = s.userId
             WHERE s.sessionToken = ? AND s.expiresAt > ?
             LIMIT 1",
            [$token, Database::now()]
        );

        if (!$session || !empty($session['u_isSuspended'])) {
            return null;
        }

        $user = [
            'id' => $session['u_id'],
            'email' => $session['u_email'],
            'name' => $session['u_name'],
            'phone' => $session['u_phone'],
            'platformRole' => $session['u_platformRole'],
            'isDemo' => (bool)$session['u_isDemo'],
            'preferredLanguage' => $session['u_preferredLanguage'] ?: 'en',
            'avatarUrl' => $session['u_avatarUrl'],
            'upiId' => $session['u_upiId'],
            'upiQrImageUrl' => $session['u_upiQrImageUrl'],
            'upiBeneficiaryName' => $session['u_upiBeneficiaryName'],
            'hasSecurityPin' => !empty($session['u_securityPinHash']),
            'createdAt' => Database::toIso($session['u_createdAt']),
        ];

        $bizCatCol = Database::hasColumn('Business', 'businessCategory') ? 'b.businessCategory AS b_businessCategory' : 'NULL AS b_businessCategory';
        $membershipsRaw = Database::fetchAll(
            "SELECT bm.*, b.id AS b_id, b.name AS b_name, b.legalName AS b_legalName, b.tradeType AS b_tradeType,
                    {$bizCatCol}, b.gstin AS b_gstin, b.city AS b_city, b.state AS b_state,
                    b.currency AS b_currency, b.logoUrl AS b_logoUrl, b.isDemo AS b_isDemo
             FROM `BusinessMembership` bm
             JOIN `Business` b ON b.id = bm.businessId
             WHERE bm.userId = ? AND bm.isActive = 1
             ORDER BY bm.createdAt ASC",
            [$user['id']]
        );

        $memberships = [];
        $activeBusiness = null;
        $targetBusinessId = $session['businessId'] ?: ($membershipsRaw[0]['businessId'] ?? null);

        foreach ($membershipsRaw as $m) {
            $sub = Database::fetch(
                "SELECT * FROM `Subscription` WHERE `businessId` = ? ORDER BY `createdAt` DESC LIMIT 1",
                [$m['businessId']]
            );
            $erpRole = self::normalizeErpRole($m['role']);
            $memberships[] = [
                'businessId' => $m['businessId'],
                'businessName' => $m['b_name'],
                'role' => $m['role'],
                'erpRole' => $erpRole,
                'plan' => $sub['plan'] ?? null,
                'branchScope' => 'ALL',
                'fyScope' => 'ALL',
            ];

            if ($m['businessId'] === $targetBusinessId) {
                $branches = Database::fetchAll(
                    "SELECT id, name, code, isDefault, state FROM `Branch` WHERE `businessId` = ? AND `isActive` = 1 ORDER BY isDefault DESC, createdAt ASC",
                    [$m['businessId']]
                );
                foreach ($branches as &$br) {
                    $br['isDefault'] = (bool)$br['isDefault'];
                }
                unset($br);

                $fys = Database::fetchAll(
                    "SELECT id, code, label, isClosed FROM `FinancialYear` WHERE `businessId` = ? ORDER BY startDate DESC",
                    [$m['businessId']]
                );
                foreach ($fys as &$fy) {
                    $fy['isClosed'] = (bool)$fy['isClosed'];
                }
                unset($fy);

                $customPerms = json_decode((string)($m['permissions'] ?? '[]'), true);
                $perms = !empty($customPerms) ? $customPerms : self::defaultPermissionsForRole($m['role']);

                $subObj = null;
                if ($sub) {
                    $daysRem = (int)$sub['trialDaysRemaining'];
                    if (!empty($sub['endDate'])) {
                        $diff = (strtotime($sub['endDate']) - time()) / 86400;
                        $daysRem = max(0, (int)ceil($diff));
                    }
                    $isTrial = $sub['status'] === 'TRIALING';
                    $isExpired = $sub['status'] === 'EXPIRED' || ($isTrial && $daysRem <= 0);
                    $subObj = [
                        'id' => $sub['id'],
                        'plan' => $sub['plan'],
                        'status' => $sub['status'],
                        'trialDaysRemaining' => $daysRem,
                        'isTrial' => $isTrial,
                        'isExpired' => $isExpired,
                        'monthlyPrice' => (float)$sub['monthlyPrice'],
                        'maxMonthlyInvoices' => (int)$sub['maxMonthlyInvoices'],
                        'maxCounters' => (int)$sub['maxCounters'],
                        'maxBranches' => (int)$sub['maxBranches'],
                        'maxStaffSeats' => (int)$sub['maxStaffSeats'],
                        'whatsAppQuota' => (int)$sub['whatsAppQuota'],
                        'endDate' => Database::toIso($sub['endDate']),
                    ];
                }

                $activeBranchId = $session['branchId'] ?: ($branches[0]['id'] ?? null);

                $activeBusiness = [
                    'id' => $m['b_id'],
                    'name' => $m['b_name'],
                    'legalName' => $m['b_legalName'],
                    'tradeType' => $m['b_tradeType'],
                    'businessCategory' => $m['b_businessCategory'] ?: 'GENERAL',
                    'gstin' => $m['b_gstin'],
                    'city' => $m['b_city'],
                    'state' => $m['b_state'],
                    'currency' => $m['b_currency'] ?: 'INR',
                    'role' => $m['role'],
                    'erpRole' => $erpRole,
                    'permissions' => $perms,
                    'activeBranchId' => $activeBranchId,
                    'branches' => $branches,
                    'financialYears' => $fys,
                    'accountantAccess' => null,
                    'logoUrl' => $m['b_logoUrl'],
                    'isDemo' => (bool)$m['b_isDemo'],
                    'subscription' => $subObj,
                ];
            }
        }

        // Also check AccountantBusinessAccess if no activeBusiness yet or accountant switched business
        if (!$activeBusiness && $targetBusinessId) {
            $acc = Database::fetch(
                "SELECT aba.*, b.id AS b_id, b.name AS b_name, b.legalName AS b_legalName, b.tradeType AS b_tradeType,
                        {$bizCatCol}, b.gstin AS b_gstin, b.city AS b_city, b.state AS b_state,
                        b.currency AS b_currency, b.logoUrl AS b_logoUrl, b.isDemo AS b_isDemo
                 FROM `AccountantBusinessAccess` aba
                 JOIN `Business` b ON b.id = aba.businessId
                 WHERE aba.userId = ? AND aba.businessId = ? AND aba.isActive = 1
                 LIMIT 1",
                [$user['id'], $targetBusinessId]
            );
            if ($acc) {
                $activeBusiness = [
                    'id' => $acc['b_id'],
                    'name' => $acc['b_name'],
                    'legalName' => $acc['b_legalName'],
                    'tradeType' => $acc['b_tradeType'],
                    'businessCategory' => $acc['b_businessCategory'] ?: 'GENERAL',
                    'gstin' => $acc['b_gstin'],
                    'city' => $acc['b_city'],
                    'state' => $acc['b_state'],
                    'currency' => $acc['b_currency'] ?: 'INR',
                    'role' => 'ACCOUNTANT',
                    'erpRole' => 'ACCOUNTANT',
                    'permissions' => json_decode((string)($acc['permissions'] ?? '[]'), true) ?: self::defaultPermissionsForRole('ACCOUNTANT'),
                    'activeBranchId' => $session['branchId'],
                    'branches' => [],
                    'financialYears' => [],
                    'accountantAccess' => [
                        'branchScope' => $acc['branchScope'],
                        'branchIds' => json_decode((string)($acc['branchIds'] ?? '[]'), true) ?: [],
                        'fyScope' => $acc['fyScope'],
                        'financialYears' => json_decode((string)($acc['financialYears'] ?? '[]'), true) ?: [],
                        'canApproveSensitive' => (bool)$acc['canApproveSensitive'],
                        'canFileGst' => (bool)$acc['canFileGst'],
                        'grantedByUserId' => $acc['grantedByUserId'],
                    ],
                    'logoUrl' => $acc['b_logoUrl'],
                    'isDemo' => (bool)$acc['b_isDemo'],
                    'subscription' => null,
                ];
            }
        }

        if (!empty($user['isDemo']) && $activeBusiness && !empty($_COOKIE['lenden_demo_trade_type'])) {
            $demoTrade = trim((string)$_COOKIE['lenden_demo_trade_type']);
            $activeBusiness['tradeType'] = $demoTrade;
            $activeBusiness['businessCategory'] = Helpers::resolveBusinessCategory($demoTrade);
            $activeBusiness['subscription'] = [
                'id' => $activeBusiness['subscription']['id'] ?? 'demo_sub',
                'plan' => 'ENTERPRISE',
                'status' => 'ACTIVE',
                'trialDaysRemaining' => 30,
                'isTrial' => false,
                'isExpired' => false,
                'monthlyPrice' => 0,
                'maxMonthlyInvoices' => 999999,
                'maxCounters' => 99,
                'maxBranches' => 99,
                'maxStaffSeats' => 99,
                'whatsAppQuota' => 999,
                'endDate' => null,
            ];
        }

        self::$cachedSession = [
            'sessionId' => $session['id'],
            'sessionToken' => $session['sessionToken'],
            'user' => $user,
            'activeBusiness' => $activeBusiness,
            'memberships' => $memberships,
        ];
        return self::$cachedSession;
    }

    public static function createSession(string $userId, ?string $businessId = null, ?string $branchId = null): array
    {
        $token = bin2hex(random_bytes(32));
        $expiresTs = time() + (self::SESSION_TTL_DAYS * 86400);
        $expiresDb = gmdate('Y-m-d H:i:s.000', $expiresTs);
        $now = Database::now();

        $sessionId = Database::insert('Session', [
            'id' => Database::cuid(),
            'sessionToken' => $token,
            'userId' => $userId,
            'businessId' => $businessId,
            'branchId' => $branchId,
            'expiresAt' => $expiresDb,
            'createdAt' => $now,
        ]);

        self::setSessionCookie($token, $expiresTs);
        self::$sessionLoaded = false;
        self::$cachedSession = null;

        return [
            'sessionId' => $sessionId,
            'sessionToken' => $token,
            'expiresAt' => Database::toIso($expiresDb),
        ];
    }

    public static function setSessionCookie(string $token, int $expiresTs): void
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie(self::SESSION_COOKIE_NAME, $token, [
            'expires' => $expiresTs,
            'path' => '/',
            'httponly' => true,
            'secure' => $isHttps,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::SESSION_COOKIE_NAME] = $token;
    }

    public static function destroySession(): void
    {
        $token = self::extractToken();
        if ($token) {
            Database::execute("DELETE FROM `Session` WHERE `sessionToken` = ?", [$token]);
        }
        setcookie(self::SESSION_COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[self::SESSION_COOKIE_NAME]);
        self::$sessionLoaded = false;
        self::$cachedSession = null;
    }

    public static function requireAuth(): array
    {
        $session = self::getCurrentSession();
        if (!$session) {
            Helpers::errorResponse('Unauthorized', 401);
        }
        return $session;
    }

    public static function requireTenantAccess(): array
    {
        $session = self::requireAuth();
        if (empty($session['activeBusiness'])) {
            Helpers::errorResponse('No active business workspace found.', 403);
        }
        return $session;
    }

    public static function hasPermission(array $session, string $permission): bool
    {
        $biz = $session['activeBusiness'] ?? null;
        if (!$biz) {
            return false;
        }
        $role = strtoupper((string)($biz['erpRole'] ?? $biz['role'] ?? ''));
        if (in_array($role, ['OWNER', 'BUSINESS_OWNER', 'ADMIN'], true)) {
            return true;
        }
        $perms = $biz['permissions'] ?? [];
        return is_array($perms) && in_array($permission, $perms, true);
    }

    public static function requirePermission(string $permission): array
    {
        $session = self::requireTenantAccess();
        if (!self::hasPermission($session, $permission)) {
            Helpers::errorResponse("Forbidden: Missing permission {$permission}.", 403);
        }
        return $session;
    }

    public static function requireSuperAdmin(): array
    {
        $session = self::requireAuth();
        if (($session['user']['platformRole'] ?? '') !== 'SUPER_ADMIN') {
            Helpers::errorResponse('Forbidden: Super Admin access required.', 403);
        }
        return $session;
    }
}
