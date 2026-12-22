<?php
declare(strict_types=1);

class AuthController
{
    public static function login(): void
    {
        $body = Helpers::getJsonBody();
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');

        if ($email === '' || $password === '') {
            Helpers::errorResponse('Email and password are required.', 400);
        }

        $user = Database::fetch("SELECT * FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email]);
        if (!$user || !password_verify($password, (string)$user['passwordHash'])) {
            Helpers::errorResponse('Invalid email or password.', 401);
        }
        if (!empty($user['isSuspended'])) {
            Helpers::errorResponse('Account suspended: ' . ($user['suspendedReason'] ?: 'Contact administrator.'), 403);
        }

        $membership = Database::fetch(
            "SELECT * FROM `BusinessMembership` WHERE `userId` = ? AND `isActive` = 1 ORDER BY `createdAt` ASC LIMIT 1",
            [$user['id']]
        );
        $businessId = $membership['businessId'] ?? null;

        $sess = Auth::createSession($user['id'], $businessId);
        $fullSession = Auth::getCurrentSession();

        Helpers::jsonResponse([
            'success' => true,
            'sessionToken' => $sess['sessionToken'],
            'token' => $sess['sessionToken'],
            'expiresAt' => $sess['expiresAt'],
            'user' => $fullSession['user'] ?? [
                'id' => $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'platformRole' => $user['platformRole'],
            ],
            'business' => $fullSession['activeBusiness'] ?? null,
        ]);
    }

    public static function logout(): void
    {
        Auth::destroySession();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function me(): void
    {
        $session = Auth::getCurrentSession();
        $rcRow = Database::fetch("SELECT `value` FROM `PlatformSetting` WHERE `key` = 'restaurant_platform_control' LIMIT 1");
        $defaultRc = [
            'restaurantModuleEnabled' => true,
            'enabledSubcategories' => ['Restaurant', 'Cafe', 'Fast Food Outlet', 'Cloud Kitchen', 'Bakery', 'Food Court', 'Sweet Shop', 'Hotel Restaurant'],
            'enabledPlans' => ['FREE_TRIAL', 'STARTER', 'GROWTH', 'GROWTH_PRO', 'SCALE', 'ENTERPRISE'],
        ];
        $parsedRc = $rcRow ? json_decode((string)$rcRow['value'], true) : null;
        $restaurantControl = is_array($parsedRc) ? array_merge($defaultRc, $parsedRc) : $defaultRc;

        if (!$session) {
            Helpers::jsonResponse([
                'authenticated' => false,
                'user' => null,
                'activeBusiness' => null,
                'memberships' => [],
            ], 401);
        }

        Helpers::jsonResponse([
            'authenticated' => true,
            'user' => $session['user'],
            'activeBusiness' => $session['activeBusiness'],
            'memberships' => $session['memberships'],
            'restaurantControl' => $restaurantControl,
        ]);
    }

    public static function register(): void
    {
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        $phone = trim((string)($body['phone'] ?? '')) ?: null;
        $businessName = trim((string)($body['businessName'] ?? $body['companyName'] ?? ($name ? "$name's Business" : 'My Business')));
        $tradeType = trim((string)($body['tradeType'] ?? '')) ?: null;
        $businessCategory = Helpers::resolveBusinessCategory($tradeType, $body['businessCategory'] ?? null);
        $gstin = trim((string)($body['gstin'] ?? '')) ?: null;
        $state = trim((string)($body['state'] ?? '')) ?: null;
        $city = trim((string)($body['city'] ?? '')) ?: null;

        if ($name === '' || $email === '' || strlen($password) < 6) {
            Helpers::errorResponse('Name, valid email, and password (min 6 chars) are required.', 400);
        }

        $existing = Database::fetch("SELECT `id` FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email]);
        if ($existing) {
            Helpers::errorResponse('An account with this email already exists.', 409);
        }

        $now = Database::now();
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);

        Database::beginTransaction();
        try {
            $userId = Database::insert('User', [
                'id' => Database::cuid(),
                'email' => $email,
                'name' => $name,
                'phone' => $phone,
                'passwordHash' => $hash,
                'platformRole' => 'USER',
                'isDemo' => 0,
                'isSuspended' => 0,
                'preferredLanguage' => 'en',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $businessId = Database::insert('Business', [
                'id' => Database::cuid(),
                'name' => $businessName,
                'legalName' => $businessName,
                'tradeType' => $tradeType,
                'gstin' => $gstin,
                'city' => $city,
                'state' => $state,
                'phone' => $phone,
                'email' => $email,
                'currency' => 'INR',
                'invoiceLanguage' => 'en',
                'allowNegativeStock' => 0,
                'isDemo' => 0,
                'businessCategory' => $businessCategory,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::insert('BusinessMembership', [
                'id' => Database::cuid(),
                'userId' => $userId,
                'businessId' => $businessId,
                'role' => 'BUSINESS_OWNER',
                'branchIds' => [],
                'financialYears' => [],
                'permissions' => [],
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $trialEnd = gmdate('Y-m-d H:i:s.000', time() + 14 * 86400);
            Database::insert('Subscription', [
                'id' => Database::cuid(),
                'businessId' => $businessId,
                'plan' => 'FREE_TRIAL',
                'status' => 'TRIALING',
                'startDate' => $now,
                'endDate' => $trialEnd,
                'trialDaysRemaining' => 14,
                'monthlyPrice' => 0,
                'maxMonthlyInvoices' => 500,
                'maxCounters' => 1,
                'maxBranches' => 1,
                'maxStaffSeats' => 3,
                'whatsAppQuota' => 100,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $branchId = Database::insert('Branch', [
                'id' => Database::cuid(),
                'businessId' => $businessId,
                'name' => 'Main Branch',
                'code' => 'MAIN',
                'state' => $state,
                'city' => $city,
                'isDefault' => 1,
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::insert('InvoiceSequence', [
                'id' => Database::cuid(),
                'businessId' => $businessId,
                'prefix' => 'INV',
                'fiscalYear' => self::currentFiscalYearCode(),
                'currentNumber' => 0,
                'updatedAt' => $now,
            ]);

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Registration failed: ' . $e->getMessage(), 500);
        }

        $sess = Auth::createSession($userId, $businessId, $branchId);
        $full = Auth::getCurrentSession();

        Helpers::jsonResponse([
            'success' => true,
            'sessionToken' => $sess['sessionToken'],
            'token' => $sess['sessionToken'],
            'user' => $full['user'] ?? null,
            'business' => $full['activeBusiness'] ?? null,
        ], 201);
    }

    public static function registerKhata(): void
    {
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        $phone = trim((string)($body['phone'] ?? '')) ?: null;

        if ($name === '' || $email === '' || strlen($password) < 6) {
            Helpers::errorResponse('Name, email, and password (min 6 chars) are required.', 400);
        }
        if (Database::fetch("SELECT `id` FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email])) {
            Helpers::errorResponse('An account with this email already exists.', 409);
        }

        $now = Database::now();
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);

        Database::beginTransaction();
        try {
            $userId = Database::insert('User', [
                'id' => Database::cuid(),
                'email' => $email,
                'name' => $name,
                'phone' => $phone,
                'passwordHash' => $hash,
                'platformRole' => 'USER',
                'isDemo' => 0,
                'isSuspended' => 0,
                'preferredLanguage' => 'en',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $businessId = Database::insert('Business', [
                'id' => Database::cuid(),
                'name' => "$name Khata",
                'currency' => 'INR',
                'invoiceLanguage' => 'en',
                'allowNegativeStock' => 0,
                'isDemo' => 0,
                'businessCategory' => 'GENERAL',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::insert('BusinessMembership', [
                'id' => Database::cuid(),
                'userId' => $userId,
                'businessId' => $businessId,
                'role' => 'BUSINESS_OWNER',
                'branchIds' => [],
                'financialYears' => [],
                'permissions' => [],
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::insert('Subscription', [
                'id' => Database::cuid(),
                'businessId' => $businessId,
                'plan' => 'FREE_KHATA',
                'status' => 'ACTIVE',
                'startDate' => $now,
                'trialDaysRemaining' => 0,
                'monthlyPrice' => 0,
                'maxMonthlyInvoices' => 0,
                'maxCounters' => 0,
                'maxBranches' => 1,
                'maxStaffSeats' => 1,
                'whatsAppQuota' => 50,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Registration failed: ' . $e->getMessage(), 500);
        }

        $sess = Auth::createSession($userId, $businessId);
        $full = Auth::getCurrentSession();
        Helpers::jsonResponse([
            'success' => true,
            'sessionToken' => $sess['sessionToken'],
            'token' => $sess['sessionToken'],
            'user' => $full['user'] ?? null,
            'business' => $full['activeBusiness'] ?? null,
        ], 201);
    }

    public static function registerHousehold(): void
    {
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $password = (string)($body['password'] ?? '');
        $phone = trim((string)($body['phone'] ?? '')) ?: null;
        $householdName = trim((string)($body['householdName'] ?? ($name ? "$name's Home" : 'My Household')));

        if ($name === '' || $email === '' || strlen($password) < 6) {
            Helpers::errorResponse('Name, email, and password (min 6 chars) are required.', 400);
        }
        if (Database::fetch("SELECT `id` FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email])) {
            Helpers::errorResponse('An account with this email already exists.', 409);
        }

        $now = Database::now();
        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);

        Database::beginTransaction();
        try {
            $userId = Database::insert('User', [
                'id' => Database::cuid(),
                'email' => $email,
                'name' => $name,
                'phone' => $phone,
                'passwordHash' => $hash,
                'platformRole' => 'USER',
                'isDemo' => 0,
                'isSuspended' => 0,
                'preferredLanguage' => 'en',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $hhId = Database::insert('Household', [
                'id' => Database::cuid(),
                'name' => $householdName,
                'currency' => 'INR',
                'monthlyBudget' => (float)($body['monthlyBudget'] ?? 0),
                'budgetStartDay' => 1,
                'isArchived' => 0,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            Database::insert('HouseholdMember', [
                'id' => Database::cuid(),
                'householdId' => $hhId,
                'userId' => $userId,
                'name' => $name,
                'role' => 'ADMIN',
                'isDirectRecord' => 0,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            $defaultCats = [
                ['Groceries & Ration', 'EXPENSE', '🛒', '#10b981'],
                ['Milk & Dairy', 'EXPENSE', '🥛', '#3b82f6'],
                ['Vegetables & Fruits', 'EXPENSE', '🥬', '#22c55e'],
                ['Electricity & Water', 'EXPENSE', '⚡', '#f59e0b'],
                ['Rent & Maintenance', 'EXPENSE', '🏠', '#8b5cf6'],
                ['Transport & Fuel', 'EXPENSE', '⛽', '#ef4444'],
                ['Medical & Health', 'EXPENSE', '🏥', '#ec4899'],
                ['Salary / Income', 'INCOME', '💰', '#059669'],
            ];
            foreach ($defaultCats as $idx => [$cName, $cType, $icon, $color]) {
                Database::insert('HouseholdCategory', [
                    'id' => Database::cuid(),
                    'householdId' => $hhId,
                    'name' => $cName,
                    'type' => $cType,
                    'icon' => $icon,
                    'color' => $color,
                    'isDefault' => 1,
                    'sortOrder' => $idx,
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ]);
            }

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Registration failed: ' . $e->getMessage(), 500);
        }

        $sess = Auth::createSession($userId, null);
        $full = Auth::getCurrentSession();
        Helpers::jsonResponse([
            'success' => true,
            'sessionToken' => $sess['sessionToken'],
            'token' => $sess['sessionToken'],
            'user' => $full['user'] ?? null,
        ], 201);
    }

    public static function completeProfile(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $userId = $session['user']['id'];
        $now = Database::now();

        $name = trim((string)($body['name'] ?? ''));
        $phone = trim((string)($body['phone'] ?? ''));
        $businessName = trim((string)($body['businessName'] ?? ''));
        $tradeType = trim((string)($body['tradeType'] ?? ''));
        $city = trim((string)($body['city'] ?? '')) ?: 'Raipur';
        $state = trim((string)($body['state'] ?? '')) ?: 'Chhattisgarh';
        $gstin = !empty($body['gstin']) ? strtoupper(trim((string)$body['gstin'])) : null;

        if (strlen($name) < 2) Helpers::errorResponse('Full name is required.', 400);
        if (strlen(preg_replace('/\D+/', '', $phone)) < 10) Helpers::errorResponse('Valid 10-digit mobile number is required.', 400);
        if (strlen($businessName) < 2) Helpers::errorResponse('Business name is required.', 400);
        if ($tradeType === '') Helpers::errorResponse('Business category is required.', 400);

        $businessCategory = Helpers::resolveBusinessCategory($tradeType, $body['businessCategory'] ?? null);

        Database::updateById('User', $userId, [
            'name' => $name,
            'phone' => $phone,
            'updatedAt' => $now,
        ]);

        $bizId = $session['activeBusiness']['id'] ?? null;
        if ($bizId) {
            $bizUpdates = [
                'name' => $businessName,
                'legalName' => $businessName,
                'tradeType' => $tradeType,
                'businessCategory' => $businessCategory,
                'city' => $city,
                'state' => $state,
                'phone' => $phone,
                'updatedAt' => $now,
            ];
            if ($gstin) $bizUpdates['gstin'] = $gstin;
            Database::updateById('Business', $bizId, $bizUpdates);
        } else {
            $bizId = Database::insert('Business', [
                'id' => Database::cuid(),
                'name' => $businessName,
                'legalName' => $businessName,
                'tradeType' => $tradeType,
                'businessCategory' => $businessCategory,
                'gstin' => $gstin,
                'state' => $state,
                'city' => $city,
                'phone' => $phone,
                'currency' => 'INR',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Database::insert('BusinessMembership', [
                'id' => Database::cuid(),
                'userId' => $userId,
                'businessId' => $bizId,
                'role' => 'BUSINESS_OWNER',
                'branchIds' => [],
                'financialYears' => [],
                'permissions' => [],
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Database::execute("UPDATE `Session` SET `businessId` = ? WHERE `id` = ?", [$bizId, $session['sessionId']]);
        }

        Helpers::jsonResponse(['success' => true]);
    }

    public static function pinStatus(): void
    {
        $session = Auth::requireAuth();
        if (!Database::hasColumn('User', 'securityPinHash')) {
            Helpers::jsonResponse(['hasPin' => false]);
        }
        $user = Database::fetch("SELECT `securityPinHash` FROM `User` WHERE `id` = ?", [$session['user']['id']]);
        Helpers::jsonResponse(['hasPin' => !empty($user['securityPinHash'])]);
    }

    public static function pinAction(): void
    {
        $body = Helpers::getJsonBody();
        $action = $body['action'] ?? 'verify';
        $pin = (string)($body['pin'] ?? '');

        if ($action === 'login') {
            $identifier = strtolower(trim((string)($body['identifier'] ?? $body['email'] ?? '')));
            if ($identifier === '' || !preg_match('/^\d{6}$/', $pin)) {
                Helpers::errorResponse('Valid email/mobile and 6-digit PIN are required.', 400);
            }
            $u = Database::fetch(
                "SELECT * FROM `User` WHERE LOWER(`email`) = ? OR `phone` = ? LIMIT 1",
                [$identifier, $identifier]
            );
            if (!$u || empty($u['securityPinHash']) || !password_verify($pin, (string)$u['securityPinHash'])) {
                Helpers::errorResponse('Incorrect 6-digit PIN or PIN not set for this account.', 401);
            }
            if (!empty($u['isSuspended'])) {
                Helpers::errorResponse('Account suspended.', 403);
            }
            $m = Database::fetch("SELECT `businessId` FROM `BusinessMembership` WHERE `userId` = ? AND `isActive` = 1 LIMIT 1", [$u['id']]);
            $sess = Auth::createSession($u['id'], $m['businessId'] ?? null);
            $full = Auth::getCurrentSession();
            Helpers::jsonResponse([
                'success' => true,
                'sessionToken' => $sess['sessionToken'],
                'user' => $full['user'] ?? null,
                'business' => $full['activeBusiness'] ?? null,
            ]);
        }

        $session = Auth::requireAuth();
        if (!Database::hasColumn('User', 'securityPinHash')) {
            Helpers::jsonResponse(['verified' => true, 'hasPin' => false]);
        }
        $user = Database::fetch("SELECT `securityPinHash` FROM `User` WHERE `id` = ?", [$session['user']['id']]);

        if ($action === 'set' || $action === 'setup') {
            if (!preg_match('/^\d{4,6}$/', $pin)) {
                Helpers::errorResponse('PIN must be 4 to 6 digits.', 400);
            }
            $hash = password_hash($pin, PASSWORD_BCRYPT, ['cost' => 10]);
            Database::updateById('User', $session['user']['id'], ['securityPinHash' => $hash, 'updatedAt' => Database::now()]);
            Helpers::jsonResponse(['success' => true, 'hasPin' => true]);
        }

        if ($action === 'remove') {
            if (empty($user['securityPinHash']) || !password_verify($pin, (string)$user['securityPinHash'])) {
                Helpers::errorResponse('Invalid PIN.', 401);
            }
            Database::updateById('User', $session['user']['id'], ['securityPinHash' => null, 'updatedAt' => Database::now()]);
            Helpers::jsonResponse(['success' => true, 'hasPin' => false]);
        }

        if (empty($user['securityPinHash'])) {
            Helpers::jsonResponse(['verified' => true, 'hasPin' => false]);
        }
        if (!password_verify($pin, (string)$user['securityPinHash'])) {
            Helpers::errorResponse('Incorrect security PIN.', 401);
        }
        Helpers::jsonResponse(['verified' => true, 'hasPin' => true]);
    }

    private static function getGoogleOAuthConfig(): array
    {
        $clientId = getenv('GOOGLE_CLIENT_ID') ?: getenv('NEXT_PUBLIC_GOOGLE_CLIENT_ID') ?: null;
        $clientSecret = getenv('GOOGLE_CLIENT_SECRET') ?: null;

        if (!$clientId || !$clientSecret) {
            $rows = Database::fetchAll(
                "SELECT `key`, `value` FROM `PlatformSetting` WHERE `key` IN ('googleClientId','GOOGLE_CLIENT_ID','googleClientSecret','GOOGLE_CLIENT_SECRET')"
            );
            foreach ($rows as $r) {
                $k = $r['key'];
                $v = trim((string)$r['value']);
                if (!$clientId && ($k === 'googleClientId' || $k === 'GOOGLE_CLIENT_ID') && $v !== '') {
                    $clientId = $v;
                }
                if (!$clientSecret && ($k === 'googleClientSecret' || $k === 'GOOGLE_CLIENT_SECRET') && $v !== '') {
                    $clientSecret = $v;
                }
            }
        }

        if ($clientId && str_starts_with($clientId, 'GOCSPX-') && $clientSecret && str_ends_with($clientSecret, '.apps.googleusercontent.com')) {
            [$clientId, $clientSecret] = [$clientSecret, $clientId];
        }

        return [
            'clientId' => $clientId ? trim($clientId) : null,
            'clientSecret' => $clientSecret ? trim($clientSecret) : null,
            'isConfigured' => !empty($clientId) && str_contains((string)$clientId, '.apps.googleusercontent.com'),
        ];
    }

    private static function getGoogleRedirectUri(): string
    {
        $envUri = getenv('GOOGLE_REDIRECT_URI');
        if ($envUri && trim($envUri) !== '') {
            return trim($envUri);
        }
        $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
        $proto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ((str_contains($host, 'localhost') || str_contains($host, '127.0.0.1')) ? 'http' : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http'));
        return "{$proto}://{$host}/api/auth/callback/google";
    }

    public static function googleConfig(): void
    {
        $cfg = self::getGoogleOAuthConfig();
        Helpers::jsonResponse([
            'enabled' => $cfg['isConfigured'],
            'isConfigured' => $cfg['isConfigured'],
            'clientId' => $cfg['clientId'],
        ]);
    }

    public static function googleStart(): void
    {
        $origin = ($_GET['origin'] ?? '') === 'register' ? 'register' : 'login';
        $mode = $_GET['mode'] ?? null;
        $plan = $_GET['plan'] ?? null;
        $redirect = $_GET['redirect'] ?? null;
        $errorBase = $origin === 'register' ? '/register' : '/login';

        $cfg = self::getGoogleOAuthConfig();
        if (empty($cfg['clientId']) || empty($cfg['clientSecret'])) {
            header("Location: {$errorBase}?error=config_missing", true, 302);
            exit;
        }

        $defaultTarget = '/';
        if ($mode === 'household' || $plan === 'ghar_kharcha') $defaultTarget = '/ghar-kharcha';
        elseif ($mode === 'free_khata' || $plan === 'free_khata') $defaultTarget = '/free-khata';

        $safeRedirect = (is_string($redirect) && str_starts_with($redirect, '/') && !str_starts_with($redirect, '//'))
            ? $redirect
            : $defaultTarget;

        $stateJson = json_encode([
            'nonce' => bin2hex(random_bytes(24)),
            'redirect' => $safeRedirect,
            'mode' => $mode,
            'plan' => $plan,
            'origin' => $origin,
        ]);
        $state = rtrim(strtr(base64_encode($stateJson), '+/', '-_'), '=');

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie('lenden_oauth_state', $state, [
            'expires' => time() + 600,
            'path' => '/',
            'httponly' => true,
            'secure' => $isHttps,
            'samesite' => 'Lax',
        ]);

        $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $cfg['clientId'],
            'redirect_uri' => self::getGoogleRedirectUri(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'offline',
            'prompt' => 'select_account',
        ]);
        header('Location: ' . $url, true, 302);
        exit;
    }

    public static function googleCallback(): void
    {
        $errorParam = $_GET['error'] ?? null;
        $code = $_GET['code'] ?? null;
        $state = $_GET['state'] ?? null;

        $stateData = [];
        if (is_string($state) && $state !== '') {
            $b64 = strtr($state, '-_', '+/');
            $decoded = json_decode((string)base64_decode($b64), true);
            if (is_array($decoded)) $stateData = $decoded;
        }
        $errorBase = ($stateData['origin'] ?? '') === 'register' ? '/register' : '/login';

        $clearState = function () {
            setcookie('lenden_oauth_state', '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
        };

        if ($errorParam) {
            $clearState();
            $err = $errorParam === 'access_denied' ? 'cancelled' : 'auth_failed';
            header("Location: {$errorBase}?error={$err}", true, 302);
            exit;
        }

        $stateCookie = $_COOKIE['lenden_oauth_state'] ?? '';
        if (!$code || !$state || !$stateCookie || !hash_equals($stateCookie, $state)) {
            $clearState();
            header("Location: {$errorBase}?error=invalid_state", true, 302);
            exit;
        }
        $clearState();

        $cfg = self::getGoogleOAuthConfig();
        if (empty($cfg['clientId']) || empty($cfg['clientSecret'])) {
            header("Location: {$errorBase}?error=config_missing", true, 302);
            exit;
        }

        // Exchange code for access token
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'code' => $code,
                'client_id' => $cfg['clientId'],
                'client_secret' => $cfg['clientSecret'],
                'redirect_uri' => self::getGoogleRedirectUri(),
                'grant_type' => 'authorization_code',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
        ]);
        $tokenResp = curl_exec($ch);
        $tokenHttp = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);
        $tokens = json_decode((string)$tokenResp, true);

        if ($tokenHttp >= 400 || empty($tokens['access_token'])) {
            header("Location: {$errorBase}?error=auth_failed", true, 302);
            exit;
        }

        // Fetch user profile
        $ch2 = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tokens['access_token'], 'Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
        ]);
        $profResp = curl_exec($ch2);
        $profHttp = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        unset($ch2);
        $profile = json_decode((string)$profResp, true);

        if ($profHttp >= 400 || empty($profile['email']) || empty($profile['email_verified'])) {
            header("Location: {$errorBase}?error=unverified_email", true, 302);
            exit;
        }

        $email = strtolower(trim((string)$profile['email']));
        $googleId = (string)($profile['sub'] ?? '');
        $name = trim((string)($profile['name'] ?? explode('@', $email)[0]));
        $picture = $profile['picture'] ?? null;
        $now = Database::now();

        $user = null;
        if ($googleId !== '') {
            $user = Database::fetch("SELECT * FROM `User` WHERE `googleId` = ? LIMIT 1", [$googleId]);
        }
        if (!$user) {
            $user = Database::fetch("SELECT * FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email]);
        }

        $isNewUser = false;
        if ($user) {
            if (!empty($user['isSuspended'])) {
                header("Location: {$errorBase}?error=suspended", true, 302);
                exit;
            }
            $updates = ['updatedAt' => $now];
            if (empty($user['googleId']) && $googleId !== '') $updates['googleId'] = $googleId;
            if (empty($user['avatarUrl']) && $picture) $updates['avatarUrl'] = $picture;
            Database::updateById('User', $user['id'], $updates);
            $userId = $user['id'];
            $platformRole = $user['platformRole'];
            $phone = $user['phone'];
        } else {
            $isNewUser = true;
            $platformRole = 'USER';
            $phone = null;
            $userId = Database::insert('User', [
                'id' => Database::cuid(),
                'email' => $email,
                'name' => $name,
                'googleId' => $googleId ?: null,
                'avatarUrl' => $picture,
                'passwordHash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT, ['cost' => 10]),
                'platformRole' => 'USER',
                'isDemo' => 0,
                'isSuspended' => 0,
                'preferredLanguage' => 'en',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            $bizId = Database::insert('Business', [
                'id' => Database::cuid(),
                'name' => "$name's Business",
                'currency' => 'INR',
                'invoiceLanguage' => 'en',
                'allowNegativeStock' => 0,
                'isDemo' => 0,
                'businessCategory' => 'GENERAL',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Database::insert('BusinessMembership', [
                'id' => Database::cuid(),
                'userId' => $userId,
                'businessId' => $bizId,
                'role' => 'BUSINESS_OWNER',
                'branchIds' => [],
                'financialYears' => [],
                'permissions' => [],
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Database::insert('Subscription', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'plan' => 'FREE_TRIAL',
                'status' => 'TRIALING',
                'startDate' => $now,
                'endDate' => gmdate('Y-m-d H:i:s.000', time() + 14 * 86400),
                'trialDaysRemaining' => 14,
                'monthlyPrice' => 0,
                'maxMonthlyInvoices' => 500,
                'maxCounters' => 1,
                'maxBranches' => 1,
                'maxStaffSeats' => 3,
                'whatsAppQuota' => 100,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }

        $membership = Database::fetch("SELECT `businessId` FROM `BusinessMembership` WHERE `userId` = ? AND `isActive` = 1 LIMIT 1", [$userId]);
        Auth::createSession($userId, $membership['businessId'] ?? null);

        $dest = $stateData['redirect'] ?? '/';
        if (!is_string($dest) || !str_starts_with($dest, '/') || str_starts_with($dest, '//')) $dest = '/';
        if ($platformRole === 'SUPER_ADMIN') $dest = '/platform-admin';
        elseif ($isNewUser || empty($phone)) $dest = '/complete-profile';

        header('Location: ' . $dest, true, 302);
        exit;
    }

    public static function mobileCallback(): void
    {
        Helpers::errorResponse('Google mobile OAuth requires GOOGLE_CLIENT_ID configuration.', 400);
    }

    public static function demoEnter(): void
    {
        $body = Helpers::getJsonBody();
        $plan = strtoupper(trim((string)($body['plan'] ?? 'GROWTH_PRO')));
        $email = match ($plan) {
            'STARTER' => 'starter.demo@lenden.local',
            'ENTERPRISE', 'SCALE' => 'scale.demo@lenden.local',
            default => 'growth.demo@lenden.local',
        };
        $user = Database::fetch("SELECT * FROM `User` WHERE `email` = ? LIMIT 1", [$email]);
        if (!$user) {
            $user = Database::fetch("SELECT * FROM `User` WHERE `isDemo` = 1 LIMIT 1");
        }
        if (!$user) {
            Helpers::errorResponse('Demo account not found in database.', 404);
        }
        $m = Database::fetch("SELECT `businessId` FROM `BusinessMembership` WHERE `userId` = ? AND `isActive` = 1 LIMIT 1", [$user['id']]);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie('lenden_demo_trade_type', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $isHttps, 'samesite' => 'Lax']);
        unset($_COOKIE['lenden_demo_trade_type']);
        $sess = Auth::createSession($user['id'], $m['businessId'] ?? null);
        $full = Auth::getCurrentSession();
        Helpers::jsonResponse([
            'success' => true,
            'sessionToken' => $sess['sessionToken'],
            'user' => $full['user'] ?? null,
            'activeBusiness' => $full['activeBusiness'] ?? null,
            'redirectTo' => '/demo-category',
        ]);
    }

    public static function demoSelectCategory(): void
    {
        $session = Auth::requireAuth();
        if (empty($session['user']['isDemo'])) {
            Helpers::errorResponse('Only demo accounts can use demo category switching.', 403);
        }
        $body = Helpers::getJsonBody();
        $tradeType = trim((string)($body['tradeType'] ?? 'Retail & Wholesale')) ?: 'Retail & Wholesale';
        $category = Helpers::resolveBusinessCategory($tradeType, $body['businessCategory'] ?? null);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie('lenden_demo_trade_type', $tradeType, [
            'expires' => time() + 86400,
            'path' => '/',
            'httponly' => true,
            'secure' => $isHttps,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['lenden_demo_trade_type'] = $tradeType;

        $dest = match ($category) {
            'TRANSPORT' => '/transport',
            'COACHING' => '/coaching',
            'CONSTRUCTION' => '/construction',
            'RESTAURANT' => '/restaurant/pos',
            default => '/dashboard',
        };
        Helpers::jsonResponse([
            'success' => true,
            'tradeType' => $tradeType,
            'businessCategory' => $category,
            'redirectTo' => $dest,
        ]);
    }

    public static function demoExit(): void
    {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        setcookie('lenden_demo_trade_type', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => $isHttps, 'samesite' => 'Lax']);
        Auth::destroySession();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function demoReset(): void
    {
        Helpers::jsonResponse(['success' => true, 'message' => 'Demo workspace ready.']);
    }

    public static function updateLocale(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $lang = trim((string)($body['language'] ?? $body['locale'] ?? 'en'));
        Database::updateById('User', $session['user']['id'], [
            'preferredLanguage' => $lang,
            'updatedAt' => Database::now(),
        ]);
        Helpers::jsonResponse(['success' => true, 'preferredLanguage' => $lang]);
    }

    public static function getPaymentDetails(): void
    {
        $session = Auth::requireAuth();
        $u = Database::fetch("SELECT `upiId`, `upiQrImageUrl`, `upiBeneficiaryName` FROM `User` WHERE `id` = ?", [$session['user']['id']]);
        Helpers::jsonResponse($u ?: ['upiId' => null, 'upiQrImageUrl' => null, 'upiBeneficiaryName' => null]);
    }

    public static function updatePaymentDetails(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        Database::updateById('User', $session['user']['id'], [
            'upiId' => trim((string)($body['upiId'] ?? '')) ?: null,
            'upiQrImageUrl' => trim((string)($body['upiQrImageUrl'] ?? '')) ?: null,
            'upiBeneficiaryName' => trim((string)($body['upiBeneficiaryName'] ?? '')) ?: null,
            'updatedAt' => Database::now(),
        ]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function currentFiscalYearCode(): string
    {
        $y = (int)gmdate('Y');
        $m = (int)gmdate('n');
        $start = $m >= 4 ? $y : $y - 1;
        return sprintf('%02d-%02d', $start % 100, ($start + 1) % 100);
    }
}
