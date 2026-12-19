<?php
declare(strict_types=1);

class CustomerController
{
    public static function index(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $search = trim((string)($_GET['search'] ?? ''));
        $limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 200) : 200;
        $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($page - 1) * $limit;

        $where = "`businessId` = ?";
        $params = [$bizId];
        if ($search !== '') {
            $where .= " AND (`name` LIKE ? OR `mobile` LIKE ? OR `gstin` LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }

        $customers = Database::fetchAll(
            "SELECT * FROM `Customer` WHERE {$where} ORDER BY `createdAt` DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        foreach ($customers as &$c) {
            $c = Helpers::castBooleans($c, ['optedOutWhatsApp']);
            $c = Helpers::castNumbers($c, ['openingBalance']);
            $c = Helpers::formatDates($c, ['createdAt', 'updatedAt', 'lastReminderSentAt']);

            $stats = Database::fetch(
                "SELECT COUNT(*) AS invoiceCount,
                        COALESCE(SUM(CASE WHEN `status` != 'CANCELLED' THEN `total` ELSE 0 END), 0) AS totalBilled,
                        COALESCE(SUM(CASE WHEN `status` != 'CANCELLED' THEN `paidAmount` ELSE 0 END), 0) AS totalPaid,
                        COALESCE(SUM(CASE WHEN `status` != 'CANCELLED' THEN `balanceDue` ELSE 0 END), 0) AS invoiceDue
                 FROM `Invoice` WHERE `customerId` = ? AND `businessId` = ?",
                [$c['id'], $bizId]
            );
            $c['invoiceCount'] = (int)($stats['invoiceCount'] ?? 0);
            $c['totalBilled'] = (float)($stats['totalBilled'] ?? 0);
            $c['invoiceTotal'] = $c['totalBilled'];
            $c['totalPaid'] = (float)($stats['totalPaid'] ?? 0);
            $c['currentBalance'] = round((float)$c['openingBalance'] + (float)($stats['invoiceDue'] ?? 0), 2);
            $c['outstandingBalance'] = $c['currentBalance'];
            $c['totalOutstanding'] = $c['currentBalance'];
        }

        Helpers::jsonResponse(['success' => true, 'customers' => $customers]);
    }

    public static function store(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $mobile = trim((string)($body['mobile'] ?? $body['phone'] ?? ''));
        if ($name === '' || $mobile === '') {
            Helpers::errorResponse('Customer name and mobile are required.', 400);
        }
        $now = Database::now();
        $id = Database::insert('Customer', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'name' => $name,
            'mobile' => $mobile,
            'email' => trim((string)($body['email'] ?? '')) ?: null,
            'billingAddress' => trim((string)($body['billingAddress'] ?? $body['address'] ?? '')) ?: null,
            'shippingAddress' => trim((string)($body['shippingAddress'] ?? '')) ?: null,
            'gstin' => strtoupper(trim((string)($body['gstin'] ?? ''))) ?: null,
            'openingBalance' => (float)($body['openingBalance'] ?? 0),
            'notes' => $body['notes'] ?? null,
            'optedOutWhatsApp' => !empty($body['optedOutWhatsApp']) ? 1 : 0,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $customer = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ?", [$id]);
        $customer = Helpers::castBooleans($customer, ['optedOutWhatsApp']);
        $customer = Helpers::castNumbers($customer, ['openingBalance']);
        $customer['currentBalance'] = (float)$customer['openingBalance'];
        Helpers::jsonResponse(['success' => true, 'customer' => $customer], 201);
    }

    public static function show(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $customer = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$customer) Helpers::errorResponse('Customer not found.', 404);

        $customer = Helpers::castBooleans($customer, ['optedOutWhatsApp']);
        $customer = Helpers::castNumbers($customer, ['openingBalance']);
        $customer = Helpers::formatDates($customer, ['createdAt', 'updatedAt', 'lastReminderSentAt']);

        $invoices = Database::fetchAll(
            "SELECT * FROM `Invoice` WHERE `customerId` = ? AND `businessId` = ? ORDER BY `invoiceDate` DESC",
            [$id, $bizId]
        );
        foreach ($invoices as &$inv) {
            $inv = Helpers::castNumbers($inv, ['subtotal', 'discountTotal', 'taxTotal', 'total', 'paidAmount', 'balanceDue']);
            $inv = Helpers::formatDates($inv, ['invoiceDate', 'dueDate', 'createdAt', 'updatedAt']);
        }
        $payments = Database::fetchAll(
            "SELECT * FROM `Payment` WHERE `customerId` = ? AND `businessId` = ? ORDER BY `paymentDate` DESC",
            [$id, $bizId]
        );
        foreach ($payments as &$p) {
            $p = Helpers::castNumbers($p, ['amount']);
            $p = Helpers::formatDates($p, ['paymentDate', 'createdAt']);
        }

        $dueSum = array_reduce($invoices, fn($acc, $i) => $acc + ($i['status'] !== 'CANCELLED' ? (float)$i['balanceDue'] : 0), 0.0);
        $customer['currentBalance'] = round((float)$customer['openingBalance'] + $dueSum, 2);
        $customer['outstandingBalance'] = $customer['currentBalance'];
        $customer['invoices'] = $invoices;
        $customer['payments'] = $payments;

        Helpers::jsonResponse(['success' => true, 'customer' => $customer, 'invoices' => $invoices, 'payments' => $payments]);
    }

    public static function update(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $existing = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$existing) Helpers::errorResponse('Customer not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'mobile', 'email', 'billingAddress', 'shippingAddress', 'gstin', 'openingBalance', 'notes', 'optedOutWhatsApp'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Customer', $id, $updates);
        $customer = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'customer' => Helpers::castBooleans($customer, ['optedOutWhatsApp'])]);
    }

    public static function destroy(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $invCnt = (int)Database::fetchColumn("SELECT COUNT(*) FROM `Invoice` WHERE `customerId` = ? AND `businessId` = ?", [$id, $bizId]);
        if ($invCnt > 0) {
            Helpers::errorResponse('Cannot delete customer with existing invoices.', 400);
        }
        Database::execute("DELETE FROM `Customer` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function sendReminder(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $c = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$c) Helpers::errorResponse('Customer not found.', 404);
        $now = Database::now();
        Database::updateById('Customer', $id, ['lastReminderSentAt' => $now, 'updatedAt' => $now]);
        $phone = preg_replace('/\D+/', '', (string)$c['mobile']);
        if (strlen($phone) === 10) $phone = '91' . $phone;
        $msg = urlencode("Namaste {$c['name']}, this is a friendly payment reminder from {$session['activeBusiness']['name']}. Thank you!");
        Helpers::jsonResponse([
            'success' => true,
            'whatsappUrl' => "https://wa.me/{$phone}?text={$msg}",
        ]);
    }
}
