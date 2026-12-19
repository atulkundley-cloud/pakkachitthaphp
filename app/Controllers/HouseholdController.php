<?php
declare(strict_types=1);

class HouseholdController
{
    private static function getActiveHousehold(string $userId): ?array
    {
        $m = Database::fetch(
            "SELECT hm.*, h.id AS h_id, h.name AS h_name, h.currency AS h_currency, h.monthlyBudget AS h_monthlyBudget
             FROM `HouseholdMember` hm
             JOIN `Household` h ON h.id = hm.householdId
             WHERE hm.userId = ?
             ORDER BY hm.createdAt ASC LIMIT 1",
            [$userId]
        );
        if (!$m) return null;
        return [
            'id' => $m['h_id'],
            'name' => $m['h_name'],
            'currency' => $m['h_currency'] ?: 'INR',
            'monthlyBudget' => (float)$m['h_monthlyBudget'],
            'memberId' => $m['id'],
            'memberRole' => $m['role'],
        ];
    }

    public static function getHousehold(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) {
            Helpers::jsonResponse(['success' => true, 'household' => null, 'hasHousehold' => false]);
        }
        $members = Database::fetchAll("SELECT * FROM `HouseholdMember` WHERE householdId = ?", [$hh['id']]);
        $hh['members'] = $members;
        Helpers::jsonResponse(['success' => true, 'household' => $hh, 'hasHousehold' => true]);
    }

    public static function setupHousehold(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $existing = self::getActiveHousehold($uid);
        $body = Helpers::getJsonBody();
        if ($existing) {
            Helpers::jsonResponse(['success' => true, 'household' => $existing]);
        }
        $now = Database::now();
        $hhId = Database::insert('Household', [
            'id' => Database::cuid(),
            'name' => trim((string)($body['name'] ?? ($session['user']['name'] . "'s Home"))),
            'currency' => $body['currency'] ?? 'INR',
            'monthlyBudget' => (float)($body['monthlyBudget'] ?? 0),
            'budgetStartDay' => 1,
            'isArchived' => 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Database::insert('HouseholdMember', [
            'id' => Database::cuid(),
            'householdId' => $hhId,
            'userId' => $uid,
            'name' => $session['user']['name'],
            'role' => 'ADMIN',
            'isDirectRecord' => 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'household' => self::getActiveHousehold($uid)], 201);
    }

    public static function updateHousehold(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        if (isset($body['name'])) $updates['name'] = trim((string)$body['name']);
        if (isset($body['monthlyBudget'])) $updates['monthlyBudget'] = (float)$body['monthlyBudget'];
        Database::updateById('Household', $hh['id'], $updates);
        Helpers::jsonResponse(['success' => true, 'household' => self::getActiveHousehold($session['user']['id'])]);
    }

    public static function dashboard(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) {
            Helpers::errorResponse('No active household found.', 404);
        }
        $month = $_GET['month'] ?? gmdate('Y-m');
        $txns = Database::fetchAll(
            "SELECT t.*, c.name AS categoryName, c.icon AS categoryIcon, c.color AS categoryColor
             FROM `HouseholdTransaction` t
             LEFT JOIN `HouseholdCategory` c ON c.id = t.categoryId
             WHERE t.householdId = ?
             ORDER BY t.date DESC LIMIT 100",
            [$hh['id']]
        );
        $income = 0.0; $expense = 0.0;
        foreach ($txns as &$t) {
            $t = Helpers::castNumbers($t, ['amount']);
            $t = Helpers::castBooleans($t, ['isSplit']);
            $t = Helpers::formatDates($t, ['date', 'createdAt', 'updatedAt']);
            if (str_starts_with((string)$t['date'], $month)) {
                if ($t['type'] === 'INCOME') $income += $t['amount'];
                else $expense += $t['amount'];
            }
        }
        $orderSql = Database::hasColumn('HouseholdCategory', 'sortOrder') ? 'ORDER BY sortOrder ASC' : 'ORDER BY isDefault DESC, name ASC';
        $categories = Database::fetchAll("SELECT * FROM `HouseholdCategory` WHERE householdId = ? {$orderSql}", [$hh['id']]);
        $members = Database::fetchAll("SELECT * FROM `HouseholdMember` WHERE householdId = ?", [$hh['id']]);
        Helpers::jsonResponse([
            'success' => true,
            'hasHousehold' => true,
            'household' => $hh,
            'authContext' => [
                'householdId' => $hh['id'],
                'householdName' => $hh['name'],
                'currency' => $hh['currency'],
                'role' => $hh['memberRole'],
            ],
            'summary' => [
                'month' => $month,
                'totalIncome' => round($income, 2),
                'totalExpense' => round($expense, 2),
                'monthlyBudget' => $hh['monthlyBudget'],
                'remainingBudget' => round(max(0, $hh['monthlyBudget'] - $expense), 2),
            ],
            'transactions' => $txns,
            'categories' => $categories,
            'members' => $members,
        ]);
    }

    public static function listCategories(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'categories' => []]);
        $orderSql = Database::hasColumn('HouseholdCategory', 'sortOrder') ? 'ORDER BY sortOrder ASC' : 'ORDER BY isDefault DESC, name ASC';
        $rows = Database::fetchAll("SELECT * FROM `HouseholdCategory` WHERE householdId = ? {$orderSql}", [$hh['id']]);
        Helpers::jsonResponse(['success' => true, 'categories' => $rows]);
    }

    public static function createCategory(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('HouseholdCategory', [
            'id' => Database::cuid(),
            'householdId' => $hh['id'],
            'name' => trim((string)($body['name'] ?? 'Category')),
            'type' => $body['type'] ?? 'EXPENSE',
            'icon' => $body['icon'] ?? '📌',
            'color' => $body['color'] ?? '#64748b',
            'isDefault' => 0,
            'sortOrder' => (int)($body['sortOrder'] ?? 99),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'category' => Database::fetch("SELECT * FROM `HouseholdCategory` WHERE id = ?", [$id])], 201);
    }

    public static function updateCategory(string $id): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'type', 'icon', 'color', 'sortOrder'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('HouseholdCategory', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteCategory(string $id): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        Database::execute("DELETE FROM `HouseholdCategory` WHERE id = ? AND householdId = ?", [$id, $hh['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listTransactions(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'transactions' => []]);
        $rows = Database::fetchAll(
            "SELECT t.*, c.name AS categoryName, c.icon AS categoryIcon
             FROM `HouseholdTransaction` t
             LEFT JOIN `HouseholdCategory` c ON c.id = t.categoryId
             WHERE t.householdId = ? ORDER BY t.date DESC",
            [$hh['id']]
        );
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['amount']);
            $r = Helpers::castBooleans($r, ['isSplit']);
            $r = Helpers::formatDates($r, ['date', 'createdAt', 'updatedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'transactions' => $rows]);
    }

    public static function createTransaction(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $amount = (float)($body['amount'] ?? 0);
        if ($amount <= 0) Helpers::errorResponse('Amount must be positive.', 400);
        $now = Database::now();
        $id = Database::insert('HouseholdTransaction', [
            'id' => Database::cuid(),
            'householdId' => $hh['id'],
            'createdByUserId' => $session['user']['id'],
            'categoryId' => $body['categoryId'] ?? null,
            'type' => $body['type'] ?? 'EXPENSE',
            'amount' => $amount,
            'title' => trim((string)($body['title'] ?? $body['description'] ?? 'Expense')),
            'paymentMode' => $body['paymentMode'] ?? 'CASH',
            'date' => !empty($body['date']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['date'])) : $now,
            'notes' => $body['notes'] ?? null,
            'isSplit' => !empty($body['isSplit']) ? 1 : 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'transaction' => Database::fetch("SELECT * FROM `HouseholdTransaction` WHERE id = ?", [$id])], 201);
    }

    public static function updateTransaction(string $id): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['categoryId', 'type', 'amount', 'title', 'paymentMode', 'notes'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('HouseholdTransaction', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteTransaction(string $id): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        Database::execute("DELETE FROM `HouseholdTransaction` WHERE id = ? AND householdId = ?", [$id, $hh['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function getBudget(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'budgets' => []]);
        $rows = Database::fetchAll("SELECT * FROM `HouseholdMonthlyBudget` WHERE householdId = ? ORDER BY year DESC, month DESC", [$hh['id']]);
        Helpers::jsonResponse(['success' => true, 'budgets' => $rows, 'monthlyBudget' => $hh['monthlyBudget']]);
    }

    public static function saveBudget(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $amount = (float)($body['budgetAmount'] ?? $body['monthlyBudget'] ?? 0);
        Database::updateById('Household', $hh['id'], ['monthlyBudget' => $amount, 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'monthlyBudget' => $amount]);
    }

    public static function listMembers(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'members' => []]);
        $whereActive = Database::hasColumn('HouseholdMember', 'isActive') ? ' AND isActive = 1' : '';
        $rows = Database::fetchAll("SELECT * FROM `HouseholdMember` WHERE householdId = ?{$whereActive}", [$hh['id']]);
        Helpers::jsonResponse(['success' => true, 'members' => $rows]);
    }

    public static function updateMember(): void
    {
        Auth::requireAuth();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function removeMember(): void
    {
        Auth::requireAuth();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listInvitations(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'invitations' => []]);
        $rows = Database::fetchAll("SELECT * FROM `HouseholdInvitation` WHERE householdId = ? ORDER BY createdAt DESC", [$hh['id']]);
        Helpers::jsonResponse(['success' => true, 'invitations' => $rows]);
    }

    public static function createInvitation(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $token = bin2hex(random_bytes(16));
        $now = Database::now();
        $id = Database::insert('HouseholdInvitation', [
            'id' => Database::cuid(),
            'householdId' => $hh['id'],
            'invitedByUserId' => $session['user']['id'],
            'inviteeName' => $body['name'] ?? null,
            'inviteeEmail' => $body['email'] ?? null,
            'token' => $token,
            'role' => $body['role'] ?? 'MEMBER',
            'status' => 'PENDING',
            'expiresAt' => gmdate('Y-m-d H:i:s.000', time() + 7 * 86400),
            'createdAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'invitation' => Database::fetch("SELECT * FROM `HouseholdInvitation` WHERE id = ?", [$id]), 'token' => $token], 201);
    }

    public static function validateInvitation(): void
    {
        $token = (string)($_GET['token'] ?? '');
        $inv = Database::fetch("SELECT * FROM `HouseholdInvitation` WHERE token = ? AND status = 'PENDING' LIMIT 1", [$token]);
        if (!$inv) Helpers::errorResponse('Invalid or expired invitation.', 404);
        $hh = Database::fetch("SELECT id, name FROM `Household` WHERE id = ?", [$inv['householdId']]);
        Helpers::jsonResponse(['success' => true, 'invitation' => $inv, 'household' => $hh]);
    }

    public static function acceptInvitation(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $token = (string)($body['token'] ?? '');
        $inv = Database::fetch("SELECT * FROM `HouseholdInvitation` WHERE token = ? AND status = 'PENDING' LIMIT 1", [$token]);
        if (!$inv) Helpers::errorResponse('Invalid invitation.', 404);
        $now = Database::now();
        Database::insert('HouseholdMember', [
            'id' => Database::cuid(),
            'householdId' => $inv['householdId'],
            'userId' => $session['user']['id'],
            'name' => $session['user']['name'],
            'role' => $inv['role'] ?: 'MEMBER',
            'isDirectRecord' => 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Database::updateById('HouseholdInvitation', $inv['id'], ['status' => 'ACCEPTED']);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function balances(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'balances' => []]);
        Helpers::jsonResponse(['success' => true, 'balances' => []]);
    }

    public static function listSettlements(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::jsonResponse(['success' => true, 'settlements' => []]);
        $rows = Database::fetchAll("SELECT * FROM `HouseholdSettlement` WHERE householdId = ? ORDER BY createdAt DESC", [$hh['id']]);
        Helpers::jsonResponse(['success' => true, 'settlements' => $rows]);
    }

    public static function createSettlement(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        if (!$hh) Helpers::errorResponse('Household not found.', 404);
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('HouseholdSettlement', [
            'id' => Database::cuid(),
            'householdId' => $hh['id'],
            'fromMemberId' => $body['fromMemberId'] ?? '',
            'toMemberId' => $body['toMemberId'] ?? '',
            'amount' => (float)($body['amount'] ?? 0),
            'notes' => $body['notes'] ?? null,
            'settledAt' => $now,
            'createdAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'settlement' => Database::fetch("SELECT * FROM `HouseholdSettlement` WHERE id = ?", [$id])], 201);
    }

    public static function updateSettlement(string $id): void
    {
        Auth::requireAuth();
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteSettlement(string $id): void
    {
        Auth::requireAuth();
        Database::execute("DELETE FROM `HouseholdSettlement` WHERE id = ?", [$id]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function reports(): void
    {
        self::dashboard();
    }

    public static function exportCsv(): void
    {
        $session = Auth::requireAuth();
        $hh = self::getActiveHousehold($session['user']['id']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ghar-kharcha.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Date', 'Title', 'Type', 'Amount', 'Mode']);
        if ($hh) {
            $rows = Database::fetchAll("SELECT date, title, type, amount, paymentMode FROM `HouseholdTransaction` WHERE householdId = ? ORDER BY date DESC", [$hh['id']]);
            foreach ($rows as $r) fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }
}
