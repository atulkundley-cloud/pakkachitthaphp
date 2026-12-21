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
        $session = Auth::requirePermission('VOUCHERS_POST');
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $entries = $body['entries'] ?? [];
        if (!is_array($entries) || count($entries) < 2) {
            Helpers::errorResponse('At least 2 voucher entries required.', 400);
        }

        $totalDr = 0.0;
        $totalCr = 0.0;
        $cleanEntries = [];
        foreach ($entries as $e) {
            $ledgerId = trim((string)($e['ledgerId'] ?? ''));
            $dr = round((float)($e['debit'] ?? 0), 2);
            $cr = round((float)($e['credit'] ?? 0), 2);
            if ($ledgerId === '') {
                Helpers::errorResponse('Each voucher entry requires a valid ledgerId.', 400);
            }
            if ($dr < 0 || $cr < 0 || ($dr > 0 && $cr > 0) || ($dr == 0.0 && $cr == 0.0)) {
                Helpers::errorResponse('Each entry must have either a positive debit or a positive credit.', 400);
            }
            $totalDr += $dr;
            $totalCr += $cr;
            $cleanEntries[] = [
                'ledgerId' => $ledgerId,
                'debit' => $dr,
                'credit' => $cr,
                'narration' => $e['narration'] ?? null,
            ];
        }

        $totalDr = round($totalDr, 2);
        $totalCr = round($totalCr, 2);
        if ($totalDr <= 0 || abs($totalDr - $totalCr) > 0.009) {
            Helpers::errorResponse("Unbalanced voucher: Total Debit ({$totalDr}) must equal Total Credit ({$totalCr}).", 400);
        }

        $now = Database::now();
        Database::beginTransaction();
        try {
            $vId = Database::insert('Voucher', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'branchId' => $session['activeBusiness']['activeBranchId'] ?? null,
                'voucherNumber' => $body['voucherNumber'] ?? ('VCH-' . gmdate('ymd') . '-' . random_int(100, 999)),
                'voucherType' => $body['voucherType'] ?? 'JOURNAL',
                'voucherDate' => !empty($body['voucherDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['voucherDate'])) : $now,
                'narration' => $body['narration'] ?? null,
                'totalAmount' => $totalDr,
                'status' => 'POSTED',
                'createdByUserId' => $session['user']['id'],
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            foreach ($cleanEntries as $ce) {
                $ledger = Database::fetch("SELECT id, nature, currentBalance FROM `Ledger` WHERE id = ? AND businessId = ?", [$ce['ledgerId'], $bizId]);
                if (!$ledger) {
                    throw new RuntimeException('Referenced ledger not found in this business.');
                }
                Database::insert('VoucherEntry', [
                    'id' => Database::cuid(),
                    'voucherId' => $vId,
                    'ledgerId' => $ce['ledgerId'],
                    'debit' => $ce['debit'],
                    'credit' => $ce['credit'],
                    'narration' => $ce['narration'],
                ]);
                $delta = strtoupper((string)$ledger['nature']) === 'CREDIT'
                    ? ($ce['credit'] - $ce['debit'])
                    : ($ce['debit'] - $ce['credit']);
                $newBal = round((float)$ledger['currentBalance'] + $delta, 2);
                Database::updateById('Ledger', $ce['ledgerId'], ['currentBalance' => $newBal, 'updatedAt' => $now]);
            }

            Database::commit();
            Helpers::logAudit($session, 'VOUCHER_POSTED', 'Voucher', $vId, ['totalAmount' => $totalDr]);
            Helpers::jsonResponse(['success' => true, 'voucher' => Database::fetch("SELECT * FROM `Voucher` WHERE id = ?", [$vId])], 201);
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse($e->getMessage(), 400);
        }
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
        $session = Auth::requirePermission('VOUCHERS_POST');
        $bizId = $session['activeBusiness']['id'];
        $v = Database::fetch("SELECT * FROM `Voucher` WHERE id = ? AND businessId = ?", [$id, $bizId]);
        if (!$v) Helpers::errorResponse('Voucher not found.', 404);
        if (($v['status'] ?? '') === 'REVERSED') {
            Helpers::errorResponse('Voucher has already been reversed.', 400);
        }

        $entries = Database::fetchAll("SELECT * FROM `VoucherEntry` WHERE voucherId = ?", [$id]);
        $now = Database::now();
        Database::beginTransaction();
        try {
            $revId = Database::insert('Voucher', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'branchId' => $v['branchId'] ?? null,
                'voucherNumber' => 'REV-' . ($v['voucherNumber'] ?? $id),
                'voucherType' => 'JOURNAL',
                'voucherDate' => $now,
                'narration' => 'Reversal of ' . ($v['voucherNumber'] ?? $id),
                'totalAmount' => (float)($v['totalAmount'] ?? 0),
                'status' => 'POSTED',
                'createdByUserId' => $session['user']['id'],
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            foreach ($entries as $e) {
                $revDr = (float)$e['credit'];
                $revCr = (float)$e['debit'];
                Database::insert('VoucherEntry', [
                    'id' => Database::cuid(),
                    'voucherId' => $revId,
                    'ledgerId' => $e['ledgerId'],
                    'debit' => $revDr,
                    'credit' => $revCr,
                    'narration' => 'Reversal entry',
                ]);
                $ledger = Database::fetch("SELECT id, nature, currentBalance FROM `Ledger` WHERE id = ? AND businessId = ?", [$e['ledgerId'], $bizId]);
                if ($ledger) {
                    $delta = strtoupper((string)$ledger['nature']) === 'CREDIT'
                        ? ($revCr - $revDr)
                        : ($revDr - $revCr);
                    Database::updateById('Ledger', $ledger['id'], [
                        'currentBalance' => round((float)$ledger['currentBalance'] + $delta, 2),
                        'updatedAt' => $now,
                    ]);
                }
            }
            Database::updateById('Voucher', $id, ['status' => 'REVERSED', 'updatedAt' => $now]);
            Database::commit();
            Helpers::logAudit($session, 'VOUCHER_REVERSED', 'Voucher', $id, ['reversalVoucherId' => $revId]);
            Helpers::jsonResponse(['success' => true, 'reversed' => true, 'reversalVoucherId' => $revId]);
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse($e->getMessage(), 400);
        }
    }

    public static function dayBook(): void { self::listVouchers(); }

    public static function trialBalance(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_VIEW');
        $ledgers = Database::fetchAll(
            "SELECT l.id, l.name, l.code, l.nature, l.openingBalance, l.currentBalance, g.name AS groupName, g.type AS groupType
             FROM `Ledger` l LEFT JOIN `AccountingGroup` g ON g.id = l.groupId
             WHERE l.businessId = ? ORDER BY l.name ASC",
            [$session['activeBusiness']['id']]
        );
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($ledgers as &$l) {
            $l = Helpers::castNumbers($l, ['openingBalance', 'currentBalance']);
            if (strtoupper((string)$l['nature']) === 'CREDIT') {
                $totalCredit += (float)$l['currentBalance'];
            } else {
                $totalDebit += (float)$l['currentBalance'];
            }
        }
        Helpers::jsonResponse([
            'success' => true,
            'rows' => $ledgers,
            'ledgers' => $ledgers,
            'totals' => [
                'debit' => round($totalDebit, 2),
                'credit' => round($totalCredit, 2),
                'balanced' => abs($totalDebit - $totalCredit) < 0.01,
            ],
        ]);
    }

    public static function profitLoss(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_VIEW');
        $bizId = $session['activeBusiness']['id'];
        $sales = (float)Database::fetchColumn("SELECT COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN subtotal ELSE 0 END), 0) FROM `Invoice` WHERE businessId = ?", [$bizId]);
        $purchases = (float)Database::fetchColumn("SELECT COALESCE(SUM(CASE WHEN status != 'CANCELLED' THEN subtotal ELSE 0 END), 0) FROM `Purchase` WHERE businessId = ?", [$bizId]);
        $expenses = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `Expense` WHERE businessId = ?", [$bizId]);
        $grossProfit = round($sales - $purchases, 2);
        $netProfit = round($grossProfit - $expenses, 2);
        Helpers::jsonResponse([
            'success' => true,
            'profitLoss' => [
                'revenue' => round($sales, 2),
                'costOfGoodsSold' => round($purchases, 2),
                'grossProfit' => $grossProfit,
                'operatingExpenses' => round($expenses, 2),
                'netProfit' => $netProfit,
            ],
        ]);
    }

    public static function balanceSheet(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_VIEW');
        $ledgers = Database::fetchAll(
            "SELECT l.id, l.name, l.nature, l.currentBalance, g.type AS groupType
             FROM `Ledger` l LEFT JOIN `AccountingGroup` g ON g.id = l.groupId
             WHERE l.businessId = ?",
            [$session['activeBusiness']['id']]
        );
        $assets = 0.0; $liabilities = 0.0; $equity = 0.0;
        foreach ($ledgers as &$l) {
            $l['currentBalance'] = (float)$l['currentBalance'];
            $t = strtoupper((string)($l['groupType'] ?? ''));
            if ($t === 'ASSET') $assets += $l['currentBalance'];
            elseif ($t === 'LIABILITY') $liabilities += $l['currentBalance'];
            elseif ($t === 'EQUITY') $equity += $l['currentBalance'];
        }
        Helpers::jsonResponse([
            'success' => true,
            'balanceSheet' => [
                'assets' => round($assets, 2),
                'liabilities' => round($liabilities, 2),
                'equity' => round($equity, 2),
            ],
            'rows' => $ledgers,
            'ledgers' => $ledgers,
        ]);
    }

    public static function cashFlow(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_VIEW');
        $bizId = $session['activeBusiness']['id'];
        $inflow = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `Payment` WHERE businessId = ?", [$bizId]);
        $outflowExp = (float)Database::fetchColumn("SELECT COALESCE(SUM(amount), 0) FROM `Expense` WHERE businessId = ?", [$bizId]);
        $outflowPur = (float)Database::fetchColumn("SELECT COALESCE(SUM(paidAmount), 0) FROM `Purchase` WHERE businessId = ? AND status != 'CANCELLED'", [$bizId]);
        $totalOut = round($outflowExp + $outflowPur, 2);
        Helpers::jsonResponse([
            'success' => true,
            'cashFlow' => [
                'operatingInflow' => round($inflow, 2),
                'operatingOutflow' => $totalOut,
                'netCashFlow' => round($inflow - $totalOut, 2),
            ],
        ]);
    }

    public static function partyAgeing(): void { CustomerController::index(); }

    public static function fiscalYears(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_VIEW');
        $rows = Database::fetchAll("SELECT * FROM `FinancialYear` WHERE businessId = ? ORDER BY startDate DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'financialYears' => $rows]);
    }

    public static function closing(): void
    {
        $session = Auth::requirePermission('ACCOUNTING_MANAGE');
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $fyId = trim((string)($body['financialYearId'] ?? ''));
        if ($fyId === '') {
            $fy = Database::fetch("SELECT id FROM `FinancialYear` WHERE businessId = ? AND isClosed = 0 ORDER BY startDate DESC LIMIT 1", [$bizId]);
            $fyId = $fy['id'] ?? '';
        }
        if ($fyId === '') {
            Helpers::errorResponse('No open financial year found to close.', 404);
        }
        Database::updateById('FinancialYear', $fyId, ['isClosed' => 1, 'closedAt' => Database::now(), 'updatedAt' => Database::now()]);
        Helpers::logAudit($session, 'FINANCIAL_YEAR_CLOSED', 'FinancialYear', $fyId);
        Helpers::jsonResponse(['success' => true, 'financialYearId' => $fyId, 'message' => 'Financial year closed successfully.']);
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
