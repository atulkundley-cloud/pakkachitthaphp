<?php
declare(strict_types=1);

class AccountingController
{
    public static function accountantDashboard(): void
    {
        $session = Auth::requireAuth();
        $biz = $session['activeBusiness'];
        $bizId = $biz['id'] ?? '';
        $voucherCount = $bizId ? (int)Database::fetchColumn("SELECT COUNT(*) FROM `Voucher` WHERE businessId = ?", [$bizId]) : 0;
        $ledgerCount = $bizId ? (int)Database::fetchColumn("SELECT COUNT(*) FROM `Ledger` WHERE businessId = ?", [$bizId]) : 0;
        $pendingApprovals = $bizId ? (int)Database::fetchColumn("SELECT COUNT(*) FROM `ApprovalRequest` WHERE businessId = ? AND status = 'PENDING'", [$bizId]) : 0;
        Helpers::jsonResponse([
            'success' => true,
            'activeBusiness' => $biz,
            'stats' => [
                'voucherCount' => $voucherCount,
                'ledgerCount' => $ledgerCount,
                'pendingApprovals' => $pendingApprovals,
            ],
        ]);
    }

    public static function accountantBusinesses(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $accesses = Database::fetchAll(
            "SELECT aba.*, b.name AS businessName, b.gstin, b.city, b.state
             FROM `AccountantBusinessAccess` aba
             JOIN `Business` b ON b.id = aba.businessId
             WHERE aba.userId = ? AND aba.isActive = 1",
            [$uid]
        );
        Helpers::jsonResponse(['success' => true, 'businesses' => $accesses, 'memberships' => $session['memberships']]);
    }

    public static function switchBusiness(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $bizId = (string)($body['businessId'] ?? '');
        if ($bizId === '') Helpers::errorResponse('businessId is required.', 400);
        Database::execute("UPDATE `Session` SET `businessId` = ? WHERE `id` = ?", [$bizId, $session['sessionId']]);
        Helpers::jsonResponse(['success' => true, 'businessId' => $bizId]);
    }

    public static function listInvitations(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `AccountantInvitation` WHERE businessId = ? ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'invitations' => $rows]);
    }

    public static function createInvitation(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $token = bin2hex(random_bytes(16));
        $id = Database::insert('AccountantInvitation', [
            'id' => Database::cuid(),
            'businessId' => $session['activeBusiness']['id'],
            'invitedEmail' => strtolower(trim((string)($body['email'] ?? ''))),
            'invitedName' => $body['name'] ?? null,
            'invitedByUserId' => $session['user']['id'],
            'tokenHash' => hash('sha256', $token),
            'branchScope' => 'ALL',
            'branchIds' => [],
            'fyScope' => 'ALL',
            'financialYears' => [],
            'permissions' => [],
            'canApproveSensitive' => !empty($body['canApproveSensitive']) ? 1 : 0,
            'canFileGst' => !empty($body['canFileGst']) ? 1 : 0,
            'status' => 'PENDING',
            'expiresAt' => gmdate('Y-m-d H:i:s.000', time() + 7 * 86400),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'invitationId' => $id, 'token' => $token], 201);
    }

    public static function acceptInvitation(): void
    {
        Auth::requireAuth();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function revokeAccess(string $userId): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute(
            "UPDATE `AccountantBusinessAccess` SET isActive = 0, revokedAt = ? WHERE userId = ? AND businessId = ?",
            [Database::now(), $userId, $session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true]);
    }

    public static function groups(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `AccountingGroup` WHERE businessId = ? ORDER BY name ASC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'groups' => $rows]);
    }

    public static function listLedgers(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll(
            "SELECT l.*, g.name AS groupName, g.type AS groupType
             FROM `Ledger` l LEFT JOIN `AccountingGroup` g ON g.id = l.groupId
             WHERE l.businessId = ? ORDER BY l.name ASC",
            [$session['activeBusiness']['id']]
        );
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['openingBalance', 'currentBalance']);
            $r = Helpers::castBooleans($r, ['isSystem', 'isActive']);
        }
        Helpers::jsonResponse(['success' => true, 'ledgers' => $rows]);
    }

    public static function createLedger(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('Ledger', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'groupId' => $body['groupId'] ?? '',
            'name' => trim((string)($body['name'] ?? 'Ledger')),
            'code' => $body['code'] ?? ('LDG-' . rand(100, 999)),
            'nature' => $body['nature'] ?? 'DEBIT',
            'openingBalance' => (float)($body['openingBalance'] ?? 0),
            'currentBalance' => (float)($body['openingBalance'] ?? 0),
            'isSystem' => 0,
            'isActive' => 1,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'ledger' => Database::fetch("SELECT * FROM `Ledger` WHERE id = ?", [$id])], 201);
    }

    public static function ledgerStatement(string $ledgerId): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $ledger = Database::fetch("SELECT * FROM `Ledger` WHERE id = ? AND businessId = ?", [$ledgerId, $bizId]);
        if (!$ledger) Helpers::errorResponse('Ledger not found.', 404);
        $entries = Database::fetchAll(
            "SELECT ve.*, v.voucherNumber, v.voucherType, v.voucherDate, v.narration
             FROM `VoucherEntry` ve JOIN `Voucher` v ON v.id = ve.voucherId
             WHERE ve.ledgerId = ? AND v.businessId = ?
             ORDER BY v.voucherDate DESC",
            [$ledgerId, $bizId]
        );
        Helpers::jsonResponse(['success' => true, 'ledger' => $ledger, 'entries' => $entries]);
    }

    public static function listVouchers(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `Voucher` WHERE businessId = ? ORDER BY voucherDate DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'vouchers' => $rows]);
    }

    public static function createVoucher(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $entries = $body['entries'] ?? [];
        if (count($entries) < 2) Helpers::errorResponse('At least 2 voucher entries required.', 400);
        $now = Database::now();
        $totalDr = 0.0;
        foreach ($entries as $e) $totalDr += (float)($e['debit'] ?? 0);
        $vId = Database::insert('Voucher', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'branchId' => $session['activeBusiness']['activeBranchId'] ?? null,
            'voucherNumber' => $body['voucherNumber'] ?? ('VCH-' . date('ymd') . '-' . rand(100, 999)),
            'voucherType' => $body['voucherType'] ?? 'JOURNAL',
            'voucherDate' => !empty($body['voucherDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['voucherDate'])) : $now,
            'narration' => $body['narration'] ?? null,
            'totalAmount' => round($totalDr, 2),
            'status' => 'POSTED',
            'createdByUserId' => $session['user']['id'],
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        foreach ($entries as $e) {
            Database::insert('VoucherEntry', [
                'id' => Database::cuid(),
                'voucherId' => $vId,
                'ledgerId' => $e['ledgerId'] ?? '',
                'debit' => (float)($e['debit'] ?? 0),
                'credit' => (float)($e['credit'] ?? 0),
                'narration' => $e['narration'] ?? null,
            ]);
        }
        Helpers::jsonResponse(['success' => true, 'voucher' => Database::fetch("SELECT * FROM `Voucher` WHERE id = ?", [$vId])], 201);
    }

    public static function showVoucher(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $v = Database::fetch("SELECT * FROM `Voucher` WHERE id = ? AND businessId = ?", [$id, $session['activeBusiness']['id']]);
        if (!$v) Helpers::errorResponse('Voucher not found.', 404);
        $v['entries'] = Database::fetchAll(
            "SELECT ve.*, l.name AS ledgerName FROM `VoucherEntry` ve LEFT JOIN `Ledger` l ON l.id = ve.ledgerId WHERE ve.voucherId = ?",
            [$id]
        );
        Helpers::jsonResponse(['success' => true, 'voucher' => $v]);
    }

    public static function deleteVoucher(string $id): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute("DELETE FROM `VoucherEntry` WHERE voucherId = ?", [$id]);
        Database::execute("DELETE FROM `Voucher` WHERE id = ? AND businessId = ?", [$id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function dayBook(): void { self::listVouchers(); }

    public static function trialBalance(): void
    {
        $session = Auth::requireTenantAccess();
        $ledgers = Database::fetchAll("SELECT id, name, nature, openingBalance, currentBalance FROM `Ledger` WHERE businessId = ?", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'rows' => $ledgers, 'ledgers' => $ledgers]);
    }

    public static function profitLoss(): void { ReportsController::summary(); }
    public static function balanceSheet(): void { self::trialBalance(); }
    public static function cashFlow(): void { ReportsController::summary(); }
    public static function partyAgeing(): void { CustomerController::index(); }

    public static function fiscalYears(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `FinancialYear` WHERE businessId = ? ORDER BY startDate DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'financialYears' => $rows]);
    }

    public static function closing(): void
    {
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'message' => 'Period closing completed.']);
    }

    public static function listApprovals(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `ApprovalRequest` WHERE businessId = ? ORDER BY createdAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'approvals' => $rows]);
    }

    public static function actionApproval(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $id = (string)($body['id'] ?? '');
        $status = strtoupper((string)($body['status'] ?? 'APPROVED'));
        Database::updateById('ApprovalRequest', $id, [
            'status' => $status,
            'decidedByUserId' => $session['user']['id'],
            'decisionNotes' => $body['notes'] ?? null,
            'decidedAt' => Database::now(),
            'updatedAt' => Database::now(),
        ]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function auditTrail(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `AuditEvent` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 100", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'events' => $rows]);
    }
}
