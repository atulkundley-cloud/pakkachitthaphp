<?php
declare(strict_types=1);

class PurchaseController
{
    // === SUPPLIERS ===
    public static function listSuppliers(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $search = trim((string)($_GET['search'] ?? ''));
        $where = "`businessId` = ?";
        $params = [$bizId];
        if ($search !== '') {
            $where .= " AND (`name` LIKE ? OR `phone` LIKE ? OR `gstin` LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }
        $rows = Database::fetchAll("SELECT * FROM `Supplier` WHERE {$where} ORDER BY `createdAt` DESC", $params);
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['openingBalance']);
            $r = Helpers::formatDates($r);
            $due = (float)Database::fetchColumn(
                "SELECT COALESCE(SUM(CASE WHEN `status` != 'CANCELLED' THEN `balanceDue` ELSE 0 END), 0) FROM `Purchase` WHERE `supplierId` = ? AND `businessId` = ?",
                [$r['id'], $bizId]
            );
            $r['currentBalance'] = round((float)$r['openingBalance'] + $due, 2);
        }
        Helpers::jsonResponse(['success' => true, 'suppliers' => $rows]);
    }

    public static function createSupplier(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $phone = trim((string)($body['phone'] ?? $body['mobile'] ?? ''));
        if ($name === '' || $phone === '') Helpers::errorResponse('Supplier name and phone are required.', 400);
        $now = Database::now();
        $id = Database::insert('Supplier', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'name' => $name,
            'phone' => $phone,
            'email' => $body['email'] ?? null,
            'address' => $body['address'] ?? null,
            'gstin' => $body['gstin'] ?? null,
            'openingBalance' => (float)($body['openingBalance'] ?? 0),
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $row = Database::fetch("SELECT * FROM `Supplier` WHERE `id` = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'supplier' => $row], 201);
    }

    public static function showSupplier(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $s = Database::fetch("SELECT * FROM `Supplier` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$s) Helpers::errorResponse('Supplier not found.', 404);
        $purchases = Database::fetchAll("SELECT * FROM `Purchase` WHERE `supplierId` = ? AND `businessId` = ? ORDER BY `purchaseDate` DESC", [$id, $bizId]);
        $payments = Database::fetchAll("SELECT * FROM `SupplierPayment` WHERE `supplierId` = ? AND `businessId` = ? ORDER BY `paymentDate` DESC", [$id, $bizId]);
        $s['purchases'] = $purchases;
        $s['payments'] = $payments;
        Helpers::jsonResponse(['success' => true, 'supplier' => $s, 'purchases' => $purchases, 'payments' => $payments]);
    }

    public static function updateSupplier(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        if (!Database::fetch("SELECT id FROM `Supplier` WHERE id = ? AND businessId = ?", [$id, $bizId])) {
            Helpers::errorResponse('Supplier not found.', 404);
        }
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'phone', 'email', 'address', 'gstin', 'openingBalance', 'notes'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Supplier', $id, $updates);
        Helpers::jsonResponse(['success' => true, 'supplier' => Database::fetch("SELECT * FROM `Supplier` WHERE id = ?", [$id])]);
    }

    public static function deleteSupplier(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        Database::execute("DELETE FROM `Supplier` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    // === PURCHASES ===
    public static function listPurchases(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $rows = Database::fetchAll(
            "SELECT p.*, s.name AS supplierNameJoin FROM `Purchase` p LEFT JOIN `Supplier` s ON s.id = p.supplierId WHERE p.businessId = ? ORDER BY p.purchaseDate DESC",
            [$bizId]
        );
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['subtotal', 'discountTotal', 'taxTotal', 'total', 'paidAmount', 'balanceDue']);
            $r = Helpers::formatDates($r, ['purchaseDate', 'dueDate', 'createdAt', 'updatedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'purchases' => $rows]);
    }

    public static function createPurchase(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $supplierId = trim((string)($body['supplierId'] ?? ''));
        $items = $body['items'] ?? [];
        if ($supplierId === '' || empty($items)) Helpers::errorResponse('Supplier and items are required.', 400);
        $supplier = Database::fetch("SELECT * FROM `Supplier` WHERE `id` = ? AND `businessId` = ?", [$supplierId, $bizId]);
        if (!$supplier) Helpers::errorResponse('Supplier not found.', 404);

        $now = Database::now();
        $pDate = !empty($body['purchaseDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['purchaseDate'])) : $now;
        $status = (string)($body['status'] ?? 'RECEIVED');
        $subtotal = 0.0; $taxTotal = 0.0;
        $calcItems = [];
        foreach ($items as $it) {
            $qty = max(0.0001, (float)($it['quantity'] ?? 1));
            $rate = max(0.0, (float)($it['rate'] ?? 0));
            $taxRate = max(0.0, (float)($it['taxRate'] ?? 0));
            $lineSub = $qty * $rate;
            $lineTax = round($lineSub * $taxRate / 100.0, 2);
            $subtotal += $lineSub;
            $taxTotal += $lineTax;
            $calcItems[] = [
                'productId' => $it['productId'] ?? null,
                'hsnCode' => $it['hsnCode'] ?? null,
                'description' => trim((string)($it['description'] ?? 'Item')),
                'quantity' => $qty,
                'unit' => $it['unit'] ?? 'Pcs',
                'rate' => $rate,
                'discount' => (float)($it['discount'] ?? 0),
                'discountType' => 'AMOUNT',
                'taxRate' => $taxRate,
                'taxAmount' => $lineTax,
                'cgstRate' => $taxRate / 2,
                'cgstAmount' => $lineTax / 2,
                'sgstRate' => $taxRate / 2,
                'sgstAmount' => $lineTax / 2,
                'igstRate' => 0,
                'igstAmount' => 0,
                'lineTotal' => round($lineSub + $lineTax, 2),
            ];
        }
        $total = round($subtotal + $taxTotal);
        $paid = min($total, max(0.0, (float)($body['paidAmount'] ?? 0)));
        $balanceDue = round(max(0.0, $total - $paid), 2);
        $pNum = trim((string)($body['purchaseNumber'] ?? '')) ?: ('PUR-' . date('ymd') . '-' . rand(100, 999));

        Database::beginTransaction();
        try {
            $purchaseId = Database::insert('Purchase', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'supplierId' => $supplierId,
                'purchaseNumber' => $pNum,
                'supplierInvoiceNumber' => $body['supplierInvoiceNumber'] ?? null,
                'purchaseDate' => $pDate,
                'dueDate' => !empty($body['dueDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['dueDate'])) : null,
                'status' => $status,
                'paymentStatus' => $balanceDue <= 0 ? 'PAID' : ($paid > 0 ? 'PARTIAL' : 'UNPAID'),
                'gstType' => $body['gstType'] ?? 'CGST_SGST',
                'isTaxInclusive' => !empty($body['isTaxInclusive']) ? 1 : 0,
                'isGstPurchase' => 1,
                'subtotal' => round($subtotal, 2),
                'discountTotal' => 0,
                'taxTotal' => round($taxTotal, 2),
                'cgstTotal' => round($taxTotal / 2, 2),
                'sgstTotal' => round($taxTotal / 2, 2),
                'igstTotal' => 0,
                'rounding' => 0,
                'total' => $total,
                'paidAmount' => $paid,
                'balanceDue' => $balanceDue,
                'supplierName' => $supplier['name'],
                'supplierPhone' => $supplier['phone'],
                'supplierGstin' => $supplier['gstin'],
                'supplierAddress' => $supplier['address'],
                'notes' => $body['notes'] ?? null,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            foreach ($calcItems as $ci) {
                $ci['id'] = Database::cuid();
                $ci['purchaseId'] = $purchaseId;
                Database::insert('PurchaseItem', $ci);

                if ($status === 'RECEIVED' && !empty($ci['productId'])) {
                    $prod = Database::fetch("SELECT * FROM `Product` WHERE id = ? AND businessId = ?", [$ci['productId'], $bizId]);
                    if ($prod) {
                        $prev = (float)$prod['currentStock'];
                        $newStock = $prev + (float)$ci['quantity'];
                        Database::updateById('Product', $prod['id'], ['currentStock' => $newStock, 'updatedAt' => $now]);
                        Database::insert('StockMovement', [
                            'id' => Database::cuid(),
                            'businessId' => $bizId,
                            'productId' => $prod['id'],
                            'type' => 'PURCHASE_RECEIVED',
                            'quantity' => $ci['quantity'],
                            'previousStock' => $prev,
                            'newStock' => $newStock,
                            'sourceDocumentType' => 'PURCHASE',
                            'sourceDocumentId' => $purchaseId,
                            'reason' => "Purchase {$pNum}",
                            'actorName' => $session['user']['name'],
                            'createdAt' => $now,
                        ]);
                    }
                }
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Failed to create purchase: ' . $e->getMessage(), 500);
        }

        Helpers::jsonResponse(['success' => true, 'purchase' => self::loadPurchase($purchaseId, $bizId)], 201);
    }

    public static function showPurchase(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $p = self::loadPurchase($id, $session['activeBusiness']['id']);
        if (!$p) Helpers::errorResponse('Purchase not found.', 404);
        Helpers::jsonResponse(['success' => true, 'purchase' => $p]);
    }

    public static function updatePurchase(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        if (!Database::fetch("SELECT id FROM `Purchase` WHERE id = ? AND businessId = ?", [$id, $bizId])) {
            Helpers::errorResponse('Purchase not found.', 404);
        }
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['notes', 'status', 'supplierInvoiceNumber'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Purchase', $id, $updates);
        Helpers::jsonResponse(['success' => true, 'purchase' => self::loadPurchase($id, $bizId)]);
    }

    public static function deletePurchase(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        Database::execute("DELETE FROM `PurchaseItem` WHERE `purchaseId` = ?", [$id]);
        Database::execute("DELETE FROM `Purchase` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function recordPayment(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $p = Database::fetch("SELECT * FROM `Purchase` WHERE id = ? AND businessId = ?", [$id, $bizId]);
        if (!$p) Helpers::errorResponse('Purchase not found.', 404);
        $body = Helpers::getJsonBody();
        $amt = (float)($body['amount'] ?? 0);
        if ($amt <= 0) Helpers::errorResponse('Amount must be positive.', 400);
        $now = Database::now();
        Database::insert('SupplierPayment', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'purchaseId' => $id,
            'supplierId' => $p['supplierId'],
            'amount' => $amt,
            'paymentDate' => $now,
            'paymentMethod' => $body['paymentMethod'] ?? 'CASH',
            'referenceNumber' => $body['referenceNumber'] ?? null,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
        ]);
        $paid = round((float)$p['paidAmount'] + $amt, 2);
        $bal = round(max(0.0, (float)$p['total'] - $paid), 2);
        Database::updateById('Purchase', $id, [
            'paidAmount' => $paid,
            'balanceDue' => $bal,
            'paymentStatus' => $bal <= 0 ? 'PAID' : 'PARTIAL',
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'purchase' => self::loadPurchase($id, $bizId)]);
    }

    public static function receivePurchase(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        Database::updateById('Purchase', $id, ['status' => 'RECEIVED', 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'purchase' => self::loadPurchase($id, $bizId)]);
    }

    public static function voidPurchase(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        Database::updateById('Purchase', $id, ['status' => 'CANCELLED', 'cancelledAt' => Database::now(), 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'purchase' => self::loadPurchase($id, $bizId)]);
    }

    public static function scanPurchase(): void
    {
        Auth::requireTenantAccess();
        Helpers::jsonResponse(['success' => true, 'parsed' => ['supplierName' => '', 'items' => [], 'total' => 0]]);
    }

    public static function importScannedPurchase(): void
    {
        self::createPurchase();
    }

    // === QUOTATIONS ===
    public static function listQuotations(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `Quotation` WHERE `businessId` = ? ORDER BY `quotationDate` DESC", [$session['activeBusiness']['id']]);
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['subtotal', 'discountTotal', 'taxTotal', 'total']);
            $r = Helpers::formatDates($r, ['quotationDate', 'validUntil', 'createdAt', 'updatedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'quotations' => $rows]);
    }

    public static function createQuotation(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $biz = Database::fetch("SELECT * FROM `Business` WHERE id = ?", [$bizId]);
        $body = Helpers::getJsonBody();
        $items = $body['items'] ?? [];
        $now = Database::now();
        $customerName = trim((string)($body['customerName'] ?? 'Walk-in Customer'));
        if (!empty($body['customerId'])) {
            $cust = Database::fetch("SELECT * FROM `Customer` WHERE id = ? AND businessId = ?", [$body['customerId'], $bizId]);
            if ($cust) $customerName = $cust['name'];
        }
        $sub = 0.0; $tax = 0.0;
        foreach ($items as $it) {
            $qty = (float)($it['quantity'] ?? 1);
            $rate = (float)($it['rate'] ?? 0);
            $tr = (float)($it['taxRate'] ?? 0);
            $sub += $qty * $rate;
            $tax += ($qty * $rate) * $tr / 100.0;
        }
        $total = round($sub + $tax, 2);
        $qNum = 'QT-' . date('ymd') . '-' . rand(100, 999);
        $qId = Database::insert('Quotation', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'customerId' => $body['customerId'] ?? null,
            'quotationNumber' => $qNum,
            'quotationDate' => $now,
            'validUntil' => !empty($body['validUntil']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['validUntil'])) : null,
            'status' => $body['status'] ?? 'DRAFT',
            'gstType' => $body['gstType'] ?? 'CGST_SGST',
            'isTaxInclusive' => !empty($body['isTaxInclusive']) ? 1 : 0,
            'isGstQuotation' => 1,
            'subtotal' => round($sub, 2),
            'discountTotal' => 0,
            'taxTotal' => round($tax, 2),
            'cgstTotal' => round($tax / 2, 2),
            'sgstTotal' => round($tax / 2, 2),
            'igstTotal' => 0,
            'rounding' => 0,
            'total' => $total,
            'customerName' => $customerName,
            'customerMobile' => $body['customerMobile'] ?? null,
            'customerGstin' => $body['customerGstin'] ?? null,
            'businessName' => $biz['name'],
            'businessGstin' => $biz['gstin'],
            'businessAddress' => $biz['address'],
            'businessLogoUrl' => $biz['logoUrl'],
            'notes' => $body['notes'] ?? null,
            'termsAndConditions' => $body['termsAndConditions'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        foreach ($items as $it) {
            $qty = (float)($it['quantity'] ?? 1);
            $rate = (float)($it['rate'] ?? 0);
            $tr = (float)($it['taxRate'] ?? 0);
            $lt = round($qty * $rate * (1 + $tr / 100.0), 2);
            Database::insert('QuotationItem', [
                'id' => Database::cuid(),
                'quotationId' => $qId,
                'productId' => $it['productId'] ?? null,
                'hsnCode' => $it['hsnCode'] ?? null,
                'description' => $it['description'] ?? 'Item',
                'quantity' => $qty,
                'unit' => $it['unit'] ?? 'Pcs',
                'rate' => $rate,
                'discount' => 0,
                'discountType' => 'AMOUNT',
                'taxRate' => $tr,
                'taxAmount' => round($qty * $rate * $tr / 100.0, 2),
                'cgstRate' => $tr / 2, 'cgstAmount' => 0, 'sgstRate' => $tr / 2, 'sgstAmount' => 0, 'igstRate' => 0, 'igstAmount' => 0,
                'lineTotal' => $lt,
            ]);
        }
        Helpers::jsonResponse(['success' => true, 'quotation' => self::loadQuotation($qId, $bizId)], 201);
    }

    public static function showQuotation(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $q = self::loadQuotation($id, $session['activeBusiness']['id']);
        if (!$q) Helpers::errorResponse('Quotation not found.', 404);
        Helpers::jsonResponse(['success' => true, 'quotation' => $q]);
    }

    public static function updateQuotation(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        Database::updateById('Quotation', $id, ['status' => $body['status'] ?? 'SENT', 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'quotation' => self::loadQuotation($id, $bizId)]);
    }

    public static function deleteQuotation(string $id): void
    {
        $session = Auth::requireTenantAccess();
        Database::execute("DELETE FROM `QuotationItem` WHERE `quotationId` = ?", [$id]);
        Database::execute("DELETE FROM `Quotation` WHERE `id` = ? AND `businessId` = ?", [$id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function convertQuotation(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $q = self::loadQuotation($id, $bizId);
        if (!$q) Helpers::errorResponse('Quotation not found.', 404);
        Database::updateById('Quotation', $id, ['status' => 'CONVERTED', 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true, 'quotation' => $q]);
    }

    public static function publicShowQuotation(string $id): void
    {
        $q = Database::fetch("SELECT * FROM `Quotation` WHERE id = ?", [$id]);
        if (!$q) Helpers::errorResponse('Quotation not found.', 404);
        $s = (string)($_GET['s'] ?? '');
        if ($s === '' || !Helpers::verifyShareSig($s, 'QUOTATION', $id, $q['businessId'])) {
            Helpers::errorResponse('Invalid quotation share signature.', 403);
        }
        Helpers::jsonResponse(['success' => true, 'quotation' => self::loadQuotation($id, $q['businessId'])]);
    }

    // === EXPENSES ===
    public static function listExpenses(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `Expense` WHERE `businessId` = ? ORDER BY `expenseDate` DESC", [$session['activeBusiness']['id']]);
        foreach ($rows as &$r) {
            $r = Helpers::castNumbers($r, ['amount']);
            $r = Helpers::formatDates($r, ['expenseDate', 'createdAt', 'updatedAt']);
        }
        Helpers::jsonResponse(['success' => true, 'expenses' => $rows]);
    }

    public static function createExpense(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('Expense', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'category' => $body['category'] ?? 'General',
            'title' => trim((string)($body['title'] ?? $body['description'] ?? 'Expense')),
            'amount' => (float)($body['amount'] ?? 0),
            'expenseDate' => !empty($body['expenseDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['expenseDate'])) : $now,
            'paymentMethod' => $body['paymentMethod'] ?? 'CASH',
            'vendorName' => $body['vendorName'] ?? null,
            'notes' => $body['notes'] ?? null,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        $row = Database::fetch("SELECT * FROM `Expense` WHERE id = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'expense' => $row], 201);
    }

    public static function deleteExpense(): void
    {
        $session = Auth::requireTenantAccess();
        $id = (string)($_GET['id'] ?? (Helpers::getJsonBody()['id'] ?? ''));
        Database::execute("DELETE FROM `Expense` WHERE id = ? AND businessId = ?", [$id, $session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true]);
    }

    private static function loadPurchase(string $id, string $bizId): ?array
    {
        $p = Database::fetch("SELECT * FROM `Purchase` WHERE id = ? AND businessId = ?", [$id, $bizId]);
        if (!$p) return null;
        $p = Helpers::castNumbers($p, ['subtotal', 'discountTotal', 'taxTotal', 'total', 'paidAmount', 'balanceDue']);
        $p['items'] = Database::fetchAll("SELECT * FROM `PurchaseItem` WHERE purchaseId = ?", [$id]);
        $p['payments'] = Database::fetchAll("SELECT * FROM `SupplierPayment` WHERE purchaseId = ? ORDER BY paymentDate DESC", [$id]);
        return $p;
    }

    private static function loadQuotation(string $id, string $bizId): ?array
    {
        $q = Database::fetch("SELECT * FROM `Quotation` WHERE id = ? AND businessId = ?", [$id, $bizId]);
        if (!$q) return null;
        $q = Helpers::castNumbers($q, ['subtotal', 'discountTotal', 'taxTotal', 'total']);
        $q['items'] = Database::fetchAll("SELECT * FROM `QuotationItem` WHERE quotationId = ?", [$id]);
        $q['business'] = Database::fetch("SELECT * FROM `Business` WHERE id = ?", [$bizId]);
        return $q;
    }
}
