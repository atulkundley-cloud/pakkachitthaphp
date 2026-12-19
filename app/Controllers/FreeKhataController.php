<?php
declare(strict_types=1);

class FreeKhataController
{
    public static function dashboard(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $contacts = Database::fetchAll("SELECT * FROM `KhataContact` WHERE `userId` = ? ORDER BY `updatedAt` DESC", [$uid]);
        $txns = Database::fetchAll("SELECT * FROM `KhataTransaction` WHERE `userId` = ? ORDER BY `date` DESC LIMIT 50", [$uid]);

        $totalReceivable = 0.0;
        $totalPayable = 0.0;
        foreach ($contacts as &$c) {
            $bal = self::computeContactBalance($c['id'], $uid);
            $c['balance'] = $bal;
            $c['netBalance'] = $bal;
            if ($bal > 0) $totalReceivable += $bal;
            elseif ($bal < 0) $totalPayable += abs($bal);
        }

        Helpers::jsonResponse([
            'success' => true,
            'summary' => [
                'totalReceivable' => round($totalReceivable, 2),
                'totalPayable' => round($totalPayable, 2),
                'netPosition' => round($totalReceivable - $totalPayable, 2),
                'contactCount' => count($contacts),
            ],
            'contacts' => $contacts,
            'recentTransactions' => $txns,
        ]);
    }

    public static function listContacts(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $contacts = Database::fetchAll("SELECT * FROM `KhataContact` WHERE `userId` = ? ORDER BY `name` ASC", [$uid]);
        foreach ($contacts as &$c) {
            $c['balance'] = self::computeContactBalance($c['id'], $uid);
            $c = Helpers::formatDates($c);
        }
        Helpers::jsonResponse(['success' => true, 'contacts' => $contacts]);
    }

    public static function createContact(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $bizId = $session['activeBusiness']['id'] ?? null;
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') Helpers::errorResponse('Contact name is required.', 400);
        $now = Database::now();
        $id = Database::insert('KhataContact', [
            'id' => Database::cuid(),
            'userId' => $uid,
            'businessId' => $bizId,
            'name' => $name,
            'phone' => trim((string)($body['phone'] ?? '')) ?: null,
            'relationshipType' => $body['relationshipType'] ?? 'FRIEND',
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $c = Database::fetch("SELECT * FROM `KhataContact` WHERE id = ?", [$id]);
        $c['balance'] = 0;
        Helpers::jsonResponse(['success' => true, 'contact' => $c], 201);
    }

    public static function showContact(string $id): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $c = Database::fetch("SELECT * FROM `KhataContact` WHERE id = ? AND userId = ?", [$id, $uid]);
        if (!$c) Helpers::errorResponse('Contact not found.', 404);
        $txns = Database::fetchAll("SELECT * FROM `KhataTransaction` WHERE contactId = ? AND userId = ? ORDER BY `date` DESC", [$id, $uid]);
        $repayments = Database::fetchAll("SELECT * FROM `KhataRepayment` WHERE contactId = ? AND userId = ? ORDER BY `date` DESC", [$id, $uid]);
        $c['balance'] = self::computeContactBalance($id, $uid);
        Helpers::jsonResponse(['success' => true, 'contact' => $c, 'transactions' => $txns, 'repayments' => $repayments]);
    }

    public static function updateContact(string $id): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        if (!Database::fetch("SELECT id FROM `KhataContact` WHERE id = ? AND userId = ?", [$id, $uid])) {
            Helpers::errorResponse('Contact not found.', 404);
        }
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'phone', 'relationshipType', 'notes'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('KhataContact', $id, $updates);
        Helpers::jsonResponse(['success' => true, 'contact' => Database::fetch("SELECT * FROM `KhataContact` WHERE id = ?", [$id])]);
    }

    public static function deleteContact(string $id): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        Database::execute("DELETE FROM `KhataRepayment` WHERE contactId = ? AND userId = ?", [$id, $uid]);
        Database::execute("DELETE FROM `KhataTransaction` WHERE contactId = ? AND userId = ?", [$id, $uid]);
        Database::execute("DELETE FROM `KhataContact` WHERE id = ? AND userId = ?", [$id, $uid]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listTransactions(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $contactId = trim((string)($_GET['contactId'] ?? ''));
        $sql = "SELECT t.*, c.name AS contactName FROM `KhataTransaction` t LEFT JOIN `KhataContact` c ON c.id = t.contactId WHERE t.userId = ?";
        $params = [$uid];
        if ($contactId !== '') {
            $sql .= " AND t.contactId = ?";
            $params[] = $contactId;
        }
        $sql .= " ORDER BY t.date DESC";
        $rows = Database::fetchAll($sql, $params);
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['amount', 'settledAmount', 'balanceAmount']);
            $r = Helpers::formatDates($r, ['date', 'dueDate', 'createdAt', 'updatedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'transactions' => $rows]);
    }

    public static function createTransaction(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $bizId = $session['activeBusiness']['id'] ?? null;
        $body = Helpers::getJsonBody();
        $contactId = (string)($body['contactId'] ?? '');
        $amount = (float)($body['amount'] ?? 0);
        if ($contactId === '' || $amount <= 0) Helpers::errorResponse('Contact and positive amount required.', 400);
        $now = Database::now();
        $rawType = strtoupper(trim((string)($body['type'] ?? 'GAVE')));
        if (Database::getDriver() === 'pgsql') {
            $rawType = match ($rawType) {
                'GIVEN' => 'GAVE',
                'TAKEN' => 'RECEIVED',
                default => $rawType,
            };
        }
        $id = Database::insert('KhataTransaction', [
            'id' => Database::cuid(),
            'userId' => $uid,
            'businessId' => $bizId ?: '',
            'contactId' => $contactId,
            'type' => $rawType,
            'amount' => $amount,
            'settledAmount' => 0,
            'balanceAmount' => $amount,
            'status' => Database::getDriver() === 'pgsql' ? 'PENDING' : 'OPEN',
            'paymentMode' => $body['paymentMode'] ?? 'CASH',
            'date' => !empty($body['date'] ?? $body['transactionDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)($body['date'] ?? $body['transactionDate']))) : $now,
            'dueDate' => !empty($body['dueDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['dueDate'])) : null,
            'description' => $body['description'] ?? $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'transaction' => Database::fetch("SELECT * FROM `KhataTransaction` WHERE id = ?", [$id])], 201);
    }

    public static function updateTransaction(string $id): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        if (!Database::fetch("SELECT id FROM `KhataTransaction` WHERE id = ? AND userId = ?", [$id, $uid])) {
            Helpers::errorResponse('Transaction not found.', 404);
        }
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['amount', 'notes', 'type', 'paymentMode', 'status'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('KhataTransaction', $id, $updates);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function deleteTransaction(string $id): void
    {
        $session = Auth::requireAuth();
        Database::execute("DELETE FROM `KhataTransaction` WHERE id = ? AND userId = ?", [$id, $session['user']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function createRepayment(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $bizId = $session['activeBusiness']['id'] ?? null;
        $body = Helpers::getJsonBody();
        $contactId = (string)($body['contactId'] ?? '');
        $amount = (float)($body['amount'] ?? 0);
        if ($contactId === '' || $amount <= 0) Helpers::errorResponse('Contact and positive amount required.', 400);
        $now = Database::now();
        $id = Database::insert('KhataRepayment', [
            'id' => Database::cuid(),
            'userId' => $uid,
            'businessId' => $bizId,
            'contactId' => $contactId,
            'transactionId' => $body['transactionId'] ?? null,
            'amount' => $amount,
            'paymentMode' => $body['paymentMode'] ?? 'CASH',
            'paymentDate' => $now,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
        ]);
        if (!empty($body['transactionId'])) {
            $tx = Database::fetch("SELECT * FROM `KhataTransaction` WHERE id = ? AND userId = ?", [$body['transactionId'], $uid]);
            if ($tx) {
                $paid = (float)$tx['paidAmount'] + $amount;
                $bal = max(0.0, (float)$tx['amount'] - $paid);
                Database::updateById('KhataTransaction', $tx['id'], [
                    'paidAmount' => $paid,
                    'balanceAmount' => $bal,
                    'status' => $bal <= 0 ? 'SETTLED' : 'PARTIAL',
                    'updatedAt' => $now,
                ]);
            }
        }
        Helpers::jsonResponse(['success' => true, 'repayment' => Database::fetch("SELECT * FROM `KhataRepayment` WHERE id = ?", [$id])], 201);
    }

    public static function sendReminder(): void
    {
        $session = Auth::requireAuth();
        $body = Helpers::getJsonBody();
        $contact = Database::fetch("SELECT * FROM `KhataContact` WHERE id = ? AND userId = ?", [$body['contactId'] ?? '', $session['user']['id']]);
        if (!$contact) Helpers::errorResponse('Contact not found.', 404);
        $phone = preg_replace('/\D+/', '', (string)($contact['phone'] ?? ''));
        if (strlen($phone) === 10) $phone = '91' . $phone;
        $msg = urlencode("Namaste {$contact['name']}, friendly reminder regarding our Khata balance on Pakka Chittha.");
        Helpers::jsonResponse(['success' => true, 'whatsappUrl' => "https://wa.me/{$phone}?text={$msg}"]);
    }

    public static function reports(): void
    {
        self::dashboard();
    }

    public static function exportReport(): void
    {
        $session = Auth::requireAuth();
        $uid = $session['user']['id'];
        $rows = Database::fetchAll(
            "SELECT t.date, c.name AS contactName, t.type, t.amount, t.paymentMode, t.description
             FROM `KhataTransaction` t LEFT JOIN `KhataContact` c ON c.id = t.contactId
             WHERE t.userId = ? ORDER BY t.date DESC",
            [$uid]
        );
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="free-khata-report.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Date', 'Contact', 'Type', 'Amount', 'Mode', 'Description']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['date'], $r['contactName'], $r['type'], $r['amount'], $r['paymentMode'], $r['description']]);
        }
        fclose($out);
        exit;
    }

    private static function computeContactBalance(string $contactId, string $uid): float
    {
        $rows = Database::fetchAll(
            "SELECT `type`, `amount` FROM `KhataTransaction` WHERE contactId = ? AND userId = ?",
            [$contactId, $uid]
        );
        $given = 0.0;
        $taken = 0.0;
        foreach ($rows as $r) {
            $t = strtoupper((string)($r['type'] ?? ''));
            $amt = (float)($r['amount'] ?? 0);
            if ($t === 'GAVE' || $t === 'GIVEN') {
                $given += $amt;
            } elseif ($t === 'TAKEN' || $t === 'RECEIVED') {
                $taken += $amt;
            }
        }
        $repaid = (float)Database::fetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM `KhataRepayment` WHERE contactId = ? AND userId = ?",
            [$contactId, $uid]
        );
        return round($given - $taken - $repaid, 2);
    }
}
