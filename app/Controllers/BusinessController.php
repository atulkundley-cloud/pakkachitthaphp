<?php
declare(strict_types=1);

class BusinessController
{
    public static function workspaceSummary(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $_GET['businessId'] ?? $session['activeBusiness']['id'];
        if ($bizId !== $session['activeBusiness']['id']) {
            $hasAccess = false;
            foreach ($session['memberships'] as $m) {
                if ($m['businessId'] === $bizId) {
                    $hasAccess = true;
                    break;
                }
            }
            if (!$hasAccess) {
                Helpers::errorResponse('Forbidden: Cross-tenant access denied.', 403);
            }
        }

        $biz = Database::fetch("SELECT * FROM `Business` WHERE `id` = ?", [$bizId]);
        $sub = Database::fetch("SELECT * FROM `Subscription` WHERE `businessId` = ? ORDER BY `createdAt` DESC LIMIT 1", [$bizId]);
        $membersCount = (int)Database::fetchColumn("SELECT COUNT(*) FROM `BusinessMembership` WHERE `businessId` = ? AND `isActive` = 1", [$bizId]);

        Helpers::jsonResponse([
            'success' => true,
            'workspace' => [
                'id' => $biz['id'] ?? $bizId,
                'name' => $biz['name'] ?? '',
                'legalName' => $biz['legalName'] ?? null,
                'tradeType' => $biz['tradeType'] ?? null,
                'gstin' => $biz['gstin'] ?? null,
                'city' => $biz['city'] ?? null,
                'state' => $biz['state'] ?? null,
                'userRole' => $session['activeBusiness']['role'],
                'membersCount' => $membersCount,
                'subscription' => $sub,
            ],
        ]);
    }

    public static function getSettings(): void
    {
        $session = Auth::requireTenantAccess();
        $biz = Database::fetch("SELECT * FROM `Business` WHERE `id` = ?", [$session['activeBusiness']['id']]);
        if (!$biz) Helpers::errorResponse('Business not found', 404);
        $biz = Helpers::castBooleans($biz, ['allowNegativeStock', 'isDemo']);
        $biz = Helpers::formatDates($biz);
        Helpers::jsonResponse(['success' => true, 'business' => $biz, 'settings' => $biz]);
    }

    public static function updateSettings(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $allowed = [
            'name', 'legalName', 'tradeType', 'gstin', 'city', 'state', 'phone', 'email',
            'currency', 'address', 'pincode', 'bankName', 'bankAccountNumber', 'bankIfsc',
            'bankUpiId', 'upiQrImageUrl', 'upiBeneficiaryName', 'invoiceTerms', 'invoiceLanguage',
            'allowNegativeStock', 'logoUrl', 'businessCategory',
        ];
        $updates = ['updatedAt' => Database::now()];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $body)) {
                $updates[$f] = $body[$f];
            }
        }
        Database::updateById('Business', $bizId, $updates);
        $biz = Database::fetch("SELECT * FROM `Business` WHERE `id` = ?", [$bizId]);
        $biz = Helpers::castBooleans($biz, ['allowNegativeStock', 'isDemo']);
        Helpers::jsonResponse(['success' => true, 'business' => $biz]);
    }

    public static function getCategoryRequest(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $req = Database::fetch(
            "SELECT * FROM `ApprovalRequest` WHERE businessId = ? AND requestType = 'CATEGORY_CHANGE' ORDER BY createdAt DESC LIMIT 1",
            [$bizId]
        );
        if ($req) {
            $req = Helpers::decodeJsonFields($req, ['payload']);
            $req = Helpers::formatDates($req, ['createdAt', 'updatedAt', 'decidedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'request' => $req]);
    }

    public static function requestCategoryChange(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $requestedTradeType = trim((string)($body['requestedTradeType'] ?? ''));
        $reason = trim((string)($body['reason'] ?? ''));
        if ($requestedTradeType === '') {
            Helpers::errorResponse('Please select a new business category.', 400);
        }

        $biz = Database::fetch("SELECT id, name, tradeType, businessCategory FROM `Business` WHERE id = ?", [$bizId]);
        if (!$biz) Helpers::errorResponse('Business not found.', 404);

        $existingPending = Database::fetch(
            "SELECT id FROM `ApprovalRequest` WHERE businessId = ? AND requestType = 'CATEGORY_CHANGE' AND status = 'PENDING' LIMIT 1",
            [$bizId]
        );
        $now = Database::now();
        $requestedCat = Helpers::resolveBusinessCategory($requestedTradeType);
        $payload = [
            'currentTradeType' => $biz['tradeType'] ?: 'Retail & Wholesale',
            'currentCategory' => $biz['businessCategory'] ?: 'GENERAL',
            'requestedTradeType' => $requestedTradeType,
            'requestedCategory' => $requestedCat,
            'reason' => $reason ?: 'Requested from Business Settings',
        ];

        if ($existingPending) {
            Database::updateById('ApprovalRequest', $existingPending['id'], [
                'title' => "Category Change: {$biz['name']} -> {$requestedTradeType}",
                'summary' => $payload['reason'],
                'payload' => $payload,
                'updatedAt' => $now,
            ]);
            $reqId = $existingPending['id'];
        } else {
            $reqId = Database::insert('ApprovalRequest', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'requestedByUserId' => $session['user']['id'],
                'requestType' => 'CATEGORY_CHANGE',
                'entityType' => 'BUSINESS',
                'entityId' => $bizId,
                'title' => "Category Change: {$biz['name']} -> {$requestedTradeType}",
                'summary' => $payload['reason'],
                'payload' => $payload,
                'status' => 'PENDING',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }

        $req = Database::fetch("SELECT * FROM `ApprovalRequest` WHERE id = ?", [$reqId]);
        if ($req) $req = Helpers::decodeJsonFields($req, ['payload']);
        Helpers::jsonResponse(['success' => true, 'request' => $req, 'message' => 'Category change request sent to Super Admin for approval.'], 201);
    }

    public static function uploadLogo(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        if (empty($_FILES['file']) && empty($_FILES['logo'])) {
            $body = Helpers::getJsonBody();
            if (!empty($body['logoUrl'])) {
                Database::updateById('Business', $bizId, ['logoUrl' => $body['logoUrl'], 'updatedAt' => Database::now()]);
                Helpers::jsonResponse(['success' => true, 'logoUrl' => $body['logoUrl']]);
            }
            Helpers::errorResponse('No logo file provided.', 400);
        }
        $file = $_FILES['file'] ?? $_FILES['logo'];
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) ?: 'png';
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
            Helpers::errorResponse('Unsupported image format.', 400);
        }
        $uploadDir = dirname(__DIR__, 2) . '/uploads/logos';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0775, true);
        $filename = $bizId . '_' . time() . '.' . $ext;
        move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename);
        $url = '/uploads/logos/' . $filename;
        Database::updateById('Business', $bizId, ['logoUrl' => $url, 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'logoUrl' => $url]);
    }

    public static function listBranches(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT * FROM `Branch` WHERE `businessId` = ? ORDER BY isDefault DESC, createdAt ASC",
            [$session['activeBusiness']['id']]
        );
        foreach ($rows as &$r) {
            $r = Helpers::castBooleans($r, ['isDefault', 'isActive']);
        }
        Helpers::jsonResponse(['success' => true, 'branches' => $rows]);
    }

    public static function createBranch(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $code = strtoupper(trim((string)($body['code'] ?? 'BR-' . rand(100, 999))));
        if ($name === '') Helpers::errorResponse('Branch name is required.', 400);
        $now = Database::now();
        $id = Database::insert('Branch', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'name' => $name,
            'code' => $code,
            'gstin' => $body['gstin'] ?? null,
            'state' => $body['state'] ?? null,
            'city' => $body['city'] ?? null,
            'address' => $body['address'] ?? null,
            'isDefault' => !empty($body['isDefault']) ? 1 : 0,
            'isActive' => 1,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $branch = Database::fetch("SELECT * FROM `Branch` WHERE `id` = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'branch' => Helpers::castBooleans($branch, ['isDefault', 'isActive'])], 201);
    }

    public static function updateBranch(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $id = (string)($body['id'] ?? '');
        if ($id === '') Helpers::errorResponse('Branch id is required.', 400);
        $branch = Database::fetch("SELECT * FROM `Branch` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$branch) Helpers::errorResponse('Branch not found.', 404);
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'gstin', 'state', 'city', 'address', 'isActive', 'isDefault'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Branch', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listStaff(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $rows = Database::fetchAll(
            "SELECT bm.*, u.name, u.email, u.phone, u.isSuspended
             FROM `BusinessMembership` bm
             JOIN `User` u ON u.id = bm.userId
             WHERE bm.businessId = ?
             ORDER BY bm.createdAt ASC",
            [$bizId]
        );
        foreach ($rows as &$r) {
            $r = Helpers::castBooleans($r, ['isActive', 'isSuspended']);
            $r = Helpers::decodeJsonFields($r, ['branchIds', 'financialYears', 'permissions']);
            $r['user'] = ['id' => $r['userId'], 'name' => $r['name'], 'email' => $r['email'], 'phone' => $r['phone']];
        }
        Helpers::jsonResponse(['success' => true, 'staff' => $rows, 'memberships' => $rows]);
    }

    public static function inviteStaff(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $email = strtolower(trim((string)($body['email'] ?? '')));
        $role = trim((string)($body['role'] ?? 'BILLING_STAFF'));
        $password = (string)($body['password'] ?? 'Staff@123');
        if ($email === '' || $name === '') Helpers::errorResponse('Name and email are required.', 400);

        $now = Database::now();
        $user = Database::fetch("SELECT * FROM `User` WHERE LOWER(`email`) = ? LIMIT 1", [$email]);
        if (!$user) {
            $userId = Database::insert('User', [
                'id' => Database::cuid(),
                'email' => $email,
                'name' => $name,
                'phone' => $body['phone'] ?? null,
                'passwordHash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]),
                'platformRole' => 'USER',
                'isDemo' => 0,
                'isSuspended' => 0,
                'preferredLanguage' => 'en',
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        } else {
            $userId = $user['id'];
        }

        $existingM = Database::fetch("SELECT * FROM `BusinessMembership` WHERE `userId` = ? AND `businessId` = ?", [$userId, $bizId]);
        if ($existingM) {
            Database::updateById('BusinessMembership', $existingM['id'], ['role' => $role, 'isActive' => 1, 'updatedAt' => $now]);
            $mId = $existingM['id'];
        } else {
            $mId = Database::insert('BusinessMembership', [
                'id' => Database::cuid(),
                'userId' => $userId,
                'businessId' => $bizId,
                'role' => $role,
                'branchIds' => $body['branchIds'] ?? [],
                'financialYears' => [],
                'permissions' => $body['permissions'] ?? [],
                'isActive' => 1,
                'invitedByUserId' => $session['user']['id'],
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }
        Helpers::jsonResponse(['success' => true, 'membershipId' => $mId], 201);
    }

    public static function updateStaff(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $id = (string)($body['membershipId'] ?? $body['id'] ?? '');
        $m = Database::fetch("SELECT * FROM `BusinessMembership` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$m) Helpers::errorResponse('Staff membership not found.', 404);
        $updates = ['updatedAt' => Database::now()];
        if (isset($body['role'])) $updates['role'] = $body['role'];
        if (isset($body['isActive'])) $updates['isActive'] = $body['isActive'] ? 1 : 0;
        if (isset($body['permissions'])) $updates['permissions'] = $body['permissions'];
        Database::updateById('BusinessMembership', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function removeStaff(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $id = (string)($_GET['id'] ?? (Helpers::getJsonBody()['id'] ?? ''));
        Database::execute("UPDATE `BusinessMembership` SET `isActive` = 0, `revokedAt` = ? WHERE `id` = ? AND `businessId` = ?", [Database::now(), $id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function gstinLookup(): void
    {
        $gstin = strtoupper(trim((string)($_GET['gstin'] ?? '')));
        if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
            Helpers::errorResponse('Invalid 15-character GSTIN format.', 400);
        }
        $stateCodes = [
            '01' => 'Jammu & Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
            '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan',
            '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh',
            '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura',
            '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand',
            '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
            '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '32' => 'Kerala',
            '33' => 'Tamil Nadu', '36' => 'Telangana', '37' => 'Andhra Pradesh',
        ];
        $code = substr($gstin, 0, 2);
        Helpers::jsonResponse([
            'success' => true,
            'valid' => true,
            'gstin' => $gstin,
            'stateCode' => $code,
            'state' => $stateCodes[$code] ?? 'India',
            'pan' => substr($gstin, 2, 10),
        ]);
    }

    public static function checkDuplicatePhone(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $phone = trim((string)($_GET['phone'] ?? $_GET['mobile'] ?? ''));
        $type = $_GET['type'] ?? 'customer';
        if ($phone === '') Helpers::jsonResponse(['exists' => false]);
        if ($type === 'supplier') {
            $row = Database::fetch("SELECT id, name FROM `Supplier` WHERE `businessId` = ? AND `phone` = ? LIMIT 1", [$bizId, $phone]);
        } else {
            $row = Database::fetch("SELECT id, name FROM `Customer` WHERE `businessId` = ? AND `mobile` = ? LIMIT 1", [$bizId, $phone]);
        }
        Helpers::jsonResponse(['exists' => (bool)$row, 'party' => $row]);
    }
}
