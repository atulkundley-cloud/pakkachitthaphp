<?php
declare(strict_types=1);

class PlatformAdminController
{
    public static function overview(): void
    {
        Auth::requireSuperAdmin();
        $totalBusinesses = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Business` WHERE isDemo = 0");
        $totalUsers = (int)Database::fetchColumn("SELECT COUNT(*) FROM `User` WHERE isDemo = 0");
        $activeUsers = (int)Database::fetchColumn("SELECT COUNT(*) FROM `User` WHERE isDemo = 0 AND isSuspended = 0");
        $activeSubs = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Subscription` WHERE status = 'ACTIVE' AND plan != 'FREE_KHATA'");
        $freeKhataAccounts = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Subscription` WHERE plan = 'FREE_KHATA'");
        $trialSubs = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Subscription` WHERE status = 'TRIALING'");
        $suspendedWorkspaces = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Subscription` WHERE status = 'SUSPENDED'");
        $totalInvoices = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Invoice`");
        $totalKhataTransactions = (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhataTransaction`");
        $totalHouseholds = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Household`");
        $totalHouseholdMembers = (int)Database::fetchColumn("SELECT COUNT(*) FROM `HouseholdMember`");
        $totalHouseholdTransactions = (int)Database::fetchColumn("SELECT COUNT(*) FROM `HouseholdTransaction`");
        $successfulPayments = (int)Database::fetchColumn("SELECT COUNT(*) FROM `SubscriptionPayment` WHERE status IN ('CAPTURED', 'PAID', 'SUCCESS')");
        $pendingPayments = (int)Database::fetchColumn("SELECT COUNT(*) FROM `SubscriptionPayment` WHERE status = 'PENDING'");
        $failedPayments = (int)Database::fetchColumn("SELECT COUNT(*) FROM `SubscriptionPayment` WHERE status = 'FAILED'");
        $totalRevenue = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `SubscriptionPayment` WHERE status IN ('CAPTURED', 'PAID', 'SUCCESS')");
        $recentBusinesses = Database::fetchAll("SELECT * FROM `Business` ORDER BY createdAt DESC LIMIT 10");
        $recentUsers = Database::fetchAll("SELECT id, name, email, platformRole, isSuspended, createdAt FROM `User` ORDER BY createdAt DESC LIMIT 8");
        $recentAuditLogs = Database::fetchAll("SELECT * FROM `PlatformAuditLog` ORDER BY createdAt DESC LIMIT 8");

        foreach ($recentUsers as &$ru) {
            $ru = Helpers::castBooleans($ru, ['isSuspended']);
            $ru = Helpers::formatDates($ru, ['createdAt']);
        }
        foreach ($recentAuditLogs as &$al) {
            $al = Helpers::formatDates($al, ['createdAt']);
        }

        Helpers::jsonResponse([
            'success' => true,
            'kpis' => [
                'totalUsers' => $totalUsers,
                'totalBusinesses' => $totalBusinesses,
                'activeUsers' => $activeUsers,
                'activePaidSubscriptions' => $activeSubs,
                'freeKhataAccounts' => $freeKhataAccounts,
                'trialWorkspaces' => $trialSubs,
                'suspendedWorkspaces' => $suspendedWorkspaces,
                'pendingPayments' => $pendingPayments,
                'successfulPayments' => $successfulPayments,
                'failedPayments' => $failedPayments,
                'renewalsDue' => 0,
                'monthlyRecurringRevenue' => round($totalRevenue, 2),
                'grossRevenue' => round($totalRevenue, 2),
                'totalRefunds' => 0,
                'netCollections' => round($totalRevenue, 2),
                'totalInvoices' => $totalInvoices,
                'totalKhataTransactions' => $totalKhataTransactions,
                'totalHouseholds' => $totalHouseholds,
                'activeHouseholds' => $totalHouseholds,
                'totalHouseholdMembers' => $totalHouseholdMembers,
                'totalHouseholdTransactions' => $totalHouseholdTransactions,
            ],
            'metrics' => [
                'totalBusinesses' => $totalBusinesses,
                'totalUsers' => $totalUsers,
                'activeSubscriptions' => $activeSubs,
                'trialSubscriptions' => $trialSubs,
                'totalInvoices' => $totalInvoices,
                'totalRevenue' => round($totalRevenue, 2),
                'mrr' => round($totalRevenue, 2),
            ],
            'recentBusinesses' => $recentBusinesses,
            'recentUsers' => $recentUsers,
            'recentAuditLogs' => $recentAuditLogs,
        ]);
    }

    public static function metrics(): void
    {
        self::overview();
    }

    public static function listBusinesses(): void
    {
        Auth::requireSuperAdmin();
        $search = trim((string)($_GET['q'] ?? $_GET['search'] ?? ''));
        $planFilter = trim((string)($_GET['plan'] ?? 'ALL'));
        $statusFilter = trim((string)($_GET['status'] ?? 'ALL'));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int)($_GET['limit'] ?? 50)));
        $offset = ($page - 1) * $limit;

        $where = "1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (b.name LIKE ? OR b.email LIKE ? OR b.gstin LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }

        $allRows = Database::fetchAll(
            "SELECT b.id, b.name, b.legalName, b.tradeType, b.businessCategory, b.gstin, b.city, b.state,
                    b.phone, b.email, b.currency, b.isDemo, b.allowNegativeStock, b.createdAt, b.updatedAt,
                    (SELECT s.plan FROM `Subscription` s WHERE s.businessId = b.id ORDER BY s.createdAt DESC LIMIT 1) AS plan,
                    (SELECT s.status FROM `Subscription` s WHERE s.businessId = b.id ORDER BY s.createdAt DESC LIMIT 1) AS subscriptionStatus,
                    (SELECT s.monthlyPrice FROM `Subscription` s WHERE s.businessId = b.id ORDER BY s.createdAt DESC LIMIT 1) AS monthlyPrice,
                    (SELECT s.trialDaysRemaining FROM `Subscription` s WHERE s.businessId = b.id ORDER BY s.createdAt DESC LIMIT 1) AS trialDaysRemaining,
                    (SELECT s.endDate FROM `Subscription` s WHERE s.businessId = b.id ORDER BY s.createdAt DESC LIMIT 1) AS endDate,
                    (SELECT u.name FROM `BusinessMembership` bm JOIN `User` u ON u.id = bm.userId WHERE bm.businessId = b.id AND bm.isActive = 1 ORDER BY bm.createdAt ASC LIMIT 1) AS ownerName,
                    (SELECT u.email FROM `BusinessMembership` bm JOIN `User` u ON u.id = bm.userId WHERE bm.businessId = b.id AND bm.isActive = 1 ORDER BY bm.createdAt ASC LIMIT 1) AS ownerEmail,
                    (SELECT u.phone FROM `BusinessMembership` bm JOIN `User` u ON u.id = bm.userId WHERE bm.businessId = b.id AND bm.isActive = 1 ORDER BY bm.createdAt ASC LIMIT 1) AS ownerPhone,
                    (SELECT COUNT(*) FROM `Invoice` i WHERE i.businessId = b.id) AS invoiceCount,
                    (SELECT COUNT(*) FROM `Customer` c WHERE c.businessId = b.id) AS customerCount,
                    (SELECT COUNT(*) FROM `Product` p WHERE p.businessId = b.id) AS itemCount,
                    (SELECT COUNT(*) FROM `KhataContact` kc WHERE kc.businessId = b.id) AS khataContactsCount,
                    (SELECT COUNT(*) FROM `KhataTransaction` kt WHERE kt.businessId = b.id) AS khataTransactionsCount,
                    (SELECT COUNT(*) FROM `BusinessMembership` bm WHERE bm.businessId = b.id AND bm.isActive = 1) AS memberCount
             FROM `Business` b WHERE {$where} ORDER BY b.createdAt DESC",
            $params
        );

        $filtered = [];
        foreach ($allRows as $r) {
            if ($planFilter !== 'ALL' && ($r['plan'] ?? '') !== $planFilter) continue;
            if ($statusFilter !== 'ALL' && ($r['subscriptionStatus'] ?? '') !== $statusFilter) continue;
            $r = Helpers::castBooleans($r, ['isDemo', 'allowNegativeStock']);
            $r = Helpers::castNumbers($r, ['monthlyPrice', 'trialDaysRemaining', 'invoiceCount', 'customerCount', 'itemCount', 'khataContactsCount', 'khataTransactionsCount']);
            $r = Helpers::formatDates($r, ['createdAt', 'updatedAt', 'endDate']);
            $r['businessName'] = $r['name'];
            $r['tradeType'] = $r['tradeType'] ?: 'Retail & Wholesale';
            $filtered[] = $r;
        }

        $total = count($filtered);
        $paged = array_slice($filtered, $offset, $limit);

        Helpers::jsonResponse([
            'success' => true,
            'businesses' => $paged,
            'tenants' => $paged,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'totalPages' => max(1, (int)ceil($total / $limit)),
            ],
        ]);
    }

    public static function showBusiness(string $id): void
    {
        Auth::requireSuperAdmin();
        $b = Database::fetch("SELECT * FROM `Business` WHERE id = ?", [$id]);
        if (!$b) Helpers::errorResponse('Business not found.', 404);
        $b['subscriptions'] = Database::fetchAll("SELECT * FROM `Subscription` WHERE businessId = ? ORDER BY createdAt DESC", [$id]);
        $b['memberships'] = Database::fetchAll("SELECT bm.*, u.name, u.email FROM `BusinessMembership` bm JOIN `User` u ON u.id = bm.userId WHERE bm.businessId = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'business' => $b]);
    }

    public static function updateBusiness(string $id): void
    {
        $session = Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $sub = Database::fetch("SELECT * FROM `Subscription` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 1", [$id]);
        if ($sub && (isset($body['plan']) || isset($body['status']) || isset($body['extendDays']))) {
            $updates = ['updatedAt' => $now];
            if (isset($body['plan'])) $updates['plan'] = $body['plan'];
            if (isset($body['status'])) $updates['status'] = $body['status'];
            if (!empty($body['extendDays'])) {
                $days = (int)$body['extendDays'];
                $baseTs = !empty($sub['endDate']) ? max(time(), strtotime($sub['endDate'])) : time();
                $updates['endDate'] = gmdate('Y-m-d H:i:s.000', $baseTs + $days * 86400);
                $updates['trialDaysRemaining'] = max(0, (int)$sub['trialDaysRemaining'] + $days);
            }
            Database::updateById('Subscription', $sub['id'], $updates);
        }
        $bUpdates = ['updatedAt' => $now];
        foreach (['name', 'gstin', 'businessCategory', 'tradeType'] as $f) {
            if (array_key_exists($f, $body)) $bUpdates[$f] = $body[$f];
        }
        if (!empty($body['tradeType']) && !array_key_exists('businessCategory', $body)) {
            $bUpdates['businessCategory'] = Helpers::resolveBusinessCategory((string)$body['tradeType']);
        }
        Database::updateById('Business', $id, $bUpdates);

        Database::insert('PlatformAuditLog', [
            'id' => Database::cuid(),
            'adminId' => $session['user']['id'],
            'adminName' => $session['user']['name'],
            'adminEmail' => $session['user']['email'],
            'action' => !empty($body['tradeType']) ? 'UPDATE_BUSINESS_CATEGORY' : 'UPDATE_BUSINESS',
            'targetType' => 'BUSINESS',
            'targetId' => $id,
            'targetName' => Database::fetchColumn("SELECT name FROM `Business` WHERE id = ?", [$id]) ?: $id,
            'reason' => $body['reason'] ?? 'Updated by Super Admin',
            'outcome' => 'SUCCESS',
            'createdAt' => $now,
        ]);

        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteBusiness(string $id): void
    {
        Auth::requireSuperAdmin();
        Database::execute("DELETE FROM `Business` WHERE id = ?", [$id]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listUsers(): void
    {
        Auth::requireSuperAdmin();
        $search = trim((string)($_GET['search'] ?? ''));
        $where = "1=1";
        $params = [];
        if ($search !== '') {
            $where .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }
        $rows = Database::fetchAll(
            "SELECT id, email, name, phone, platformRole, isDemo, isSuspended, suspendedReason, preferredLanguage, createdAt, updatedAt
             FROM `User` WHERE {$where} ORDER BY createdAt DESC",
            $params
        );
        foreach ($rows as &$r) {
            $r = Helpers::castBooleans($r, ['isDemo', 'isSuspended']);
            $r = Helpers::formatDates($r);
        }
        Helpers::jsonResponse(['success' => true, 'users' => $rows]);
    }

    public static function updateUser(string $id): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['isSuspended', 'suspendedReason', 'platformRole', 'name'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('User', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteUser(string $id): void
    {
        Auth::requireSuperAdmin();
        Database::execute("DELETE FROM `User` WHERE id = ?", [$id]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listSubscriptions(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll(
            "SELECT s.*, b.name AS businessName, b.email AS businessEmail
             FROM `Subscription` s LEFT JOIN `Business` b ON b.id = s.businessId
             ORDER BY s.createdAt DESC"
        );
        Helpers::jsonResponse(['success' => true, 'subscriptions' => $rows]);
    }

    public static function updateSubscription(string $id): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['plan', 'status', 'trialDaysRemaining', 'monthlyPrice', 'maxMonthlyInvoices', 'maxCounters', 'maxBranches', 'maxStaffSeats', 'whatsAppQuota'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Subscription', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listPlans(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `SubscriptionPlanPricing` ORDER BY price ASC");
        foreach ($rows as &$r) {
            $r = Helpers::castBooleans($r, ['isActive']);
            $r = Helpers::castNumbers($r, ['price', 'durationMonths']);
            $r['plan'] = $r['planKey'];
            $r['monthlyPrice'] = $r['price'];
        }
        Helpers::jsonResponse(['success' => true, 'plans' => $rows]);
    }

    public static function savePlan(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        if (!empty($body['id'])) {
            $updates = ['updatedAt' => $now];
            foreach (['price', 'durationMonths', 'isActive', 'interval'] as $f) {
                if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
            }
            if (array_key_exists('monthlyPrice', $body) && !array_key_exists('price', $body)) {
                $updates['price'] = $body['monthlyPrice'];
            }
            Database::updateById('SubscriptionPlanPricing', $body['id'], $updates);
        }
        self::listPlans();
    }

    public static function listPayments(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll(
            "SELECT sp.*, b.name AS businessName
             FROM `SubscriptionPayment` sp LEFT JOIN `Business` b ON b.id = sp.businessId
             ORDER BY sp.createdAt DESC"
        );
        Helpers::jsonResponse(['success' => true, 'payments' => $rows]);
    }

    public static function reconcilePayments(): void
    {
        Auth::requireSuperAdmin();
        Helpers::jsonResponse(['success' => true, 'reconciled' => 0]);
    }

    public static function listDiscounts(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `DiscountCode` ORDER BY createdAt DESC");
        Helpers::jsonResponse(['success' => true, 'discounts' => $rows]);
    }

    public static function createDiscount(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('DiscountCode', [
            'id' => Database::cuid(),
            'code' => strtoupper(trim((string)($body['code'] ?? 'PROMO'))),
            'discountType' => $body['discountType'] ?? 'PERCENTAGE',
            'discountValue' => (float)($body['discountValue'] ?? 10),
            'isActive' => 1,
            'usedCount' => 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'discount' => Database::fetch("SELECT * FROM `DiscountCode` WHERE id = ?", [$id])], 201);
    }

    public static function updateDiscount(string $id): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        Database::updateById('DiscountCode', $id, ['isActive' => !empty($body['isActive']) ? 1 : 0, 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteDiscount(string $id): void
    {
        Auth::requireSuperAdmin();
        Database::execute("DELETE FROM `DiscountCode` WHERE id = ?", [$id]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function freeKhataStats(): void
    {
        Auth::requireSuperAdmin();
        $contacts = (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhataContact`");
        $txns = (int)Database::fetchColumn("SELECT COUNT(*) FROM `KhataTransaction`");
        $users = (int)Database::fetchColumn("SELECT COUNT(DISTINCT userId) FROM `KhataContact`");
        Helpers::jsonResponse(['success' => true, 'stats' => ['contacts' => $contacts, 'transactions' => $txns, 'users' => $users]]);
    }

    private static function getDefaultPlatformCategoryControl(): array
    {
        return [
            'restaurantModuleEnabled' => true,
            'enabledCategories' => ['GENERAL', 'RESTAURANT', 'TRANSPORT', 'COACHING', 'CONSTRUCTION'],
            'enabledGeneralCategories' => [
                'Retail & Wholesale',
                'Electronics & Hardware',
                'Garments & Apparel',
                'FMCG & Kirana',
                'Pharmacy & Healthcare',
                'Automobile & Spare Parts',
                'Building Materials & Steel',
                'Services & Consulting',
            ],
            'enabledSubcategories' => ['Restaurant', 'Cafe', 'Fast Food Outlet', 'Cloud Kitchen', 'Bakery', 'Food Court', 'Sweet Shop', 'Hotel Restaurant'],
            'enabledTransportSubcategories' => ['Transport Company', 'Fleet Operator', 'Truck Owner', 'Logistics Company', 'Goods Carrier', 'Vehicle Rental & Transportation'],
            'enabledCoachingSubcategories' => ['Coaching Classes', 'Competitive Exam Institute', 'Computer Training Institute', 'Skill Development Institute', 'Tuition Classes', 'Professional Training Centre'],
            'enabledConstructionSubcategories' => ['Construction Contractor', 'Civil Contractor', 'Building Construction', 'Infrastructure Contractor', 'Interior Contractor', 'Material Supply Contractor'],
            'enabledPlans' => ['FREE_TRIAL', 'STARTER', 'GROWTH', 'GROWTH_PRO', 'SCALE', 'ENTERPRISE'],
        ];
    }

    public static function restaurantControl(): void
    {
        Auth::requireSuperAdmin();
        $row = Database::fetch("SELECT `value` FROM `PlatformSetting` WHERE `key` = 'restaurant_platform_control' LIMIT 1");
        $defaultRc = self::getDefaultPlatformCategoryControl();
        $parsed = $row ? json_decode((string)$row['value'], true) : null;
        $ctrl = is_array($parsed) ? array_merge($defaultRc, $parsed) : $defaultRc;
        Helpers::jsonResponse(['success' => true, 'control' => $ctrl]);
    }

    public static function saveRestaurantControl(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $existing = Database::fetch("SELECT id, `value` FROM `PlatformSetting` WHERE `key` = 'restaurant_platform_control' LIMIT 1");
        $current = self::getDefaultPlatformCategoryControl();
        if ($existing && !empty($existing['value'])) {
            $decoded = json_decode((string)$existing['value'], true);
            if (is_array($decoded)) {
                $current = array_merge($current, $decoded);
            }
        }
        $merged = array_merge($current, $body);
        $val = json_encode($merged, JSON_UNESCAPED_UNICODE);
        if ($existing) {
            Database::updateById('PlatformSetting', $existing['id'], ['value' => $val, 'updatedAt' => $now]);
        } else {
            Database::insert('PlatformSetting', ['id' => Database::cuid(), 'key' => 'restaurant_platform_control', 'value' => $val, 'updatedAt' => $now]);
        }
        Helpers::jsonResponse(['success' => true, 'control' => $merged]);
    }

    public static function reports(): void
    {
        self::overview();
    }

    public static function getSettings(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `PlatformSetting`");
        $map = [];
        foreach ($rows as $r) $map[$r['key']] = $r['value'];
        Helpers::jsonResponse(['success' => true, 'settings' => $map, 'rows' => $rows]);
    }

    public static function saveSettings(): void
    {
        Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        foreach ($body as $k => $v) {
            $val = is_string($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            $ex = Database::fetch("SELECT id FROM `PlatformSetting` WHERE `key` = ?", [$k]);
            if ($ex) Database::updateById('PlatformSetting', $ex['id'], ['value' => $val, 'updatedAt' => $now]);
            else Database::insert('PlatformSetting', ['id' => Database::cuid(), 'key' => $k, 'value' => $val, 'updatedAt' => $now]);
        }
        Helpers::jsonResponse(['success' => true]);
    }

    public static function auditLogs(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll("SELECT * FROM `PlatformAuditLog` ORDER BY createdAt DESC LIMIT 100");
        Helpers::jsonResponse(['success' => true, 'logs' => $rows]);
    }

    public static function listCategoryRequests(): void
    {
        Auth::requireSuperAdmin();
        $rows = Database::fetchAll(
            "SELECT ar.*, b.name AS businessName, b.tradeType AS currentTradeType, u.name AS requestedByName, u.email AS requestedByEmail
             FROM `ApprovalRequest` ar
             LEFT JOIN `Business` b ON b.id = ar.businessId
             LEFT JOIN `User` u ON u.id = ar.requestedByUserId
             WHERE ar.requestType = 'CATEGORY_CHANGE'
             ORDER BY CASE WHEN ar.status = 'PENDING' THEN 0 ELSE 1 END, ar.createdAt DESC LIMIT 100"
        );
        foreach ($rows as &$r) {
            $r = Helpers::decodeJsonFields($r, ['payload']);
            $r = Helpers::formatDates($r, ['createdAt', 'updatedAt', 'decidedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'requests' => $rows]);
    }

    public static function decideCategoryRequest(string $id): void
    {
        $session = Auth::requireSuperAdmin();
        $body = Helpers::getJsonBody();
        $decision = strtoupper(trim((string)($body['decision'] ?? 'APPROVED')));
        if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            Helpers::errorResponse('Decision must be APPROVED or REJECTED.', 400);
        }

        $req = Database::fetch("SELECT * FROM `ApprovalRequest` WHERE id = ? AND requestType = 'CATEGORY_CHANGE'", [$id]);
        if (!$req) Helpers::errorResponse('Category change request not found.', 404);
        if (($req['status'] ?? '') !== 'PENDING') {
            Helpers::errorResponse('This request has already been processed.', 400);
        }

        $payload = is_string($req['payload']) ? (json_decode($req['payload'], true) ?: []) : ($req['payload'] ?? []);
        $requestedTradeType = trim((string)($payload['requestedTradeType'] ?? ''));
        $requestedCategory = trim((string)($payload['requestedCategory'] ?? Helpers::resolveBusinessCategory($requestedTradeType)));
        $notes = trim((string)($body['notes'] ?? ($decision === 'APPROVED' ? 'Approved by Super Admin' : 'Rejected by Super Admin')));
        $now = Database::now();

        Database::beginTransaction();
        try {
            Database::updateById('ApprovalRequest', $id, [
                'status' => $decision,
                'decidedByUserId' => $session['user']['id'],
                'decisionNotes' => $notes,
                'decidedAt' => $now,
                'updatedAt' => $now,
            ]);

            if ($decision === 'APPROVED' && $requestedTradeType !== '') {
                Database::updateById('Business', $req['businessId'], [
                    'tradeType' => $requestedTradeType,
                    'businessCategory' => $requestedCategory,
                    'updatedAt' => $now,
                ]);
                Database::insert('PlatformAuditLog', [
                    'id' => Database::cuid(),
                    'adminId' => $session['user']['id'],
                    'adminName' => $session['user']['name'],
                    'adminEmail' => $session['user']['email'],
                    'action' => 'APPROVE_CATEGORY_CHANGE',
                    'targetType' => 'BUSINESS',
                    'targetId' => $req['businessId'],
                    'targetName' => Database::fetchColumn("SELECT name FROM `Business` WHERE id = ?", [$req['businessId']]) ?: $req['businessId'],
                    'reason' => $notes,
                    'outcome' => 'SUCCESS',
                    'createdAt' => $now,
                ]);
            }

            Database::commit();
            Helpers::jsonResponse(['success' => true, 'status' => $decision]);
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse($e->getMessage(), 400);
        }
    }
}
