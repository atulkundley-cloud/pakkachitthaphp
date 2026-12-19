<?php
declare(strict_types=1);

class InvoiceController
{
    public static function index(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $search = trim((string)($_GET['search'] ?? ''));
        $customerId = trim((string)($_GET['customerId'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $startDate = trim((string)($_GET['startDate'] ?? ''));
        $endDate = trim((string)($_GET['endDate'] ?? ''));
        $limit = isset($_GET['limit']) ? min(max(1, (int)$_GET['limit']), 200) : 100;
        $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($page - 1) * $limit;

        $where = "`businessId` = ?";
        $params = [$bizId];
        if ($search !== '') {
            $where .= " AND (`invoiceNumber` LIKE ? OR `customerName` LIKE ? OR `customerMobile` LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like);
        }
        if ($customerId !== '') {
            $where .= " AND `customerId` = ?";
            $params[] = $customerId;
        }
        if ($status !== '' && $status !== 'ALL') {
            $where .= " AND `status` = ?";
            $params[] = $status;
        }
        if ($startDate !== '') {
            $where .= " AND `invoiceDate` >= ?";
            $params[] = substr($startDate, 0, 10) . ' 00:00:00.000';
        }
        if ($endDate !== '') {
            $where .= " AND `invoiceDate` <= ?";
            $params[] = substr($endDate, 0, 10) . ' 23:59:59.999';
        }

        $invoices = Database::fetchAll(
            "SELECT id, businessId, customerId, invoiceNumber, invoiceDate, dueDate, status, gstType,
                    isTaxInclusive, isGstInvoice, subtotal, discountTotal, taxTotal, cgstTotal, sgstTotal,
                    igstTotal, rounding, total, paidAmount, balanceDue, customerName, customerMobile,
                    customerGstin, businessName, notes, cancelledAt, createdAt, updatedAt
             FROM `Invoice` WHERE {$where} ORDER BY `invoiceDate` DESC, `createdAt` DESC LIMIT {$limit} OFFSET {$offset}",
            $params
        );
        foreach ($invoices as &$inv) {
            $inv = self::hydrateInvoiceRow($inv, false);
        }
        Helpers::jsonResponse(['success' => true, 'invoices' => $invoices]);
    }

    public static function nextNumber(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $seq = Database::fetch("SELECT * FROM `InvoiceSequence` WHERE `businessId` = ? LIMIT 1", [$bizId]);
        $fy = AuthController::currentFiscalYearCode();
        $prefix = $seq['prefix'] ?? 'INV';
        $next = ($seq && $seq['fiscalYear'] === $fy) ? ((int)$seq['currentNumber'] + 1) : 1;
        $invoiceNumber = sprintf('%s/%s/%04d', $prefix, $fy, $next);
        Helpers::jsonResponse(['success' => true, 'invoiceNumber' => $invoiceNumber, 'nextNumber' => $invoiceNumber]);
    }

    public static function store(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $biz = Database::fetch("SELECT * FROM `Business` WHERE `id` = ?", [$bizId]);
        $body = Helpers::getJsonBody();

        $customerId = trim((string)($body['customerId'] ?? ''));
        $itemsInput = $body['items'] ?? [];
        if ($customerId === '' || !is_array($itemsInput) || count($itemsInput) === 0) {
            Helpers::errorResponse('Customer and at least one line item are required.', 400);
        }

        $customer = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ? AND `businessId` = ?", [$customerId, $bizId]);
        if (!$customer) Helpers::errorResponse('Customer not found.', 404);

        $gstType = (string)($body['gstType'] ?? 'CGST_SGST');
        $isTaxInclusive = !empty($body['isTaxInclusive']);
        $isGstInvoice = array_key_exists('isGstInvoice', $body) ? (bool)$body['isGstInvoice'] : true;
        $invoiceDate = !empty($body['invoiceDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['invoiceDate'])) : Database::now();
        $dueDate = !empty($body['dueDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['dueDate'])) : $invoiceDate;

        $subtotal = 0.0;
        $discountTotal = 0.0;
        $taxTotal = 0.0;
        $cgstTotal = 0.0;
        $sgstTotal = 0.0;
        $igstTotal = 0.0;
        $computedItems = [];

        foreach ($itemsInput as $it) {
            $qty = max(0.0001, (float)($it['quantity'] ?? 1));
            $rate = max(0.0, (float)($it['rate'] ?? 0));
            $discRaw = max(0.0, (float)($it['discount'] ?? 0));
            $discType = (string)($it['discountType'] ?? 'AMOUNT');
            $taxRate = $isGstInvoice ? max(0.0, (float)($it['taxRate'] ?? 0)) : 0.0;

            $gross = $qty * $rate;
            $discAmt = $discType === 'PERCENT' ? ($gross * min(100, $discRaw) / 100.0) : min($gross, $discRaw);
            $afterDisc = max(0.0, $gross - $discAmt);

            if ($isTaxInclusive && $taxRate > 0) {
                $taxable = $afterDisc / (1 + $taxRate / 100.0);
                $lineTax = $afterDisc - $taxable;
            } else {
                $taxable = $afterDisc;
                $lineTax = $taxable * ($taxRate / 100.0);
            }

            $cgstRate = 0.0; $cgstAmt = 0.0;
            $sgstRate = 0.0; $sgstAmt = 0.0;
            $igstRate = 0.0; $igstAmt = 0.0;
            if ($gstType === 'CGST_SGST' && $taxRate > 0) {
                $cgstRate = $taxRate / 2.0; $sgstRate = $taxRate / 2.0;
                $cgstAmt = round($lineTax / 2.0, 2);
                $sgstAmt = round($lineTax - $cgstAmt, 2);
            } elseif ($gstType === 'IGST' && $taxRate > 0) {
                $igstRate = $taxRate;
                $igstAmt = round($lineTax, 2);
            }
            $lineTax = round($cgstAmt + $sgstAmt + $igstAmt, 2);
            $lineTotal = round($taxable + $lineTax, 2);

            $subtotal += $taxable;
            $discountTotal += $discAmt;
            $taxTotal += $lineTax;
            $cgstTotal += $cgstAmt;
            $sgstTotal += $sgstAmt;
            $igstTotal += $igstAmt;

            $computedItems[] = [
                'productId' => !empty($it['productId']) ? (string)$it['productId'] : null,
                'hsnCode' => $it['hsnCode'] ?? null,
                'description' => trim((string)($it['description'] ?? 'Item')),
                'quantity' => $qty,
                'unit' => trim((string)($it['unit'] ?? 'Pcs')) ?: 'Pcs',
                'rate' => $rate,
                'discount' => round($discAmt, 2),
                'discountType' => $discType,
                'taxRate' => $taxRate,
                'taxAmount' => $lineTax,
                'cgstRate' => $cgstRate,
                'cgstAmount' => $cgstAmt,
                'sgstRate' => $sgstRate,
                'sgstAmount' => $sgstAmt,
                'igstRate' => $igstRate,
                'igstAmount' => $igstAmt,
                'lineTotal' => $lineTotal,
            ];
        }

        $rawTotal = $subtotal + $taxTotal;
        $total = round($rawTotal);
        $rounding = round($total - $rawTotal, 2);
        $paidAmount = min($total, max(0.0, (float)($body['paidAmount'] ?? 0)));
        $balanceDue = round(max(0.0, $total - $paidAmount), 2);
        $status = ($body['status'] ?? '') === 'DRAFT'
            ? 'DRAFT'
            : ($balanceDue <= 0 ? 'PAID' : ($paidAmount > 0 ? 'PARTIAL' : 'UNPAID'));

        $now = Database::now();
        $fy = AuthController::currentFiscalYearCode();

        Database::beginTransaction();
        try {
            $seq = Database::fetch("SELECT * FROM `InvoiceSequence` WHERE `businessId` = ? FOR UPDATE", [$bizId]);
            if (!$seq) {
                $nextNum = 1;
                Database::insert('InvoiceSequence', [
                    'id' => Database::cuid(),
                    'businessId' => $bizId,
                    'prefix' => 'INV',
                    'fiscalYear' => $fy,
                    'currentNumber' => 1,
                    'updatedAt' => $now,
                ]);
                $prefix = 'INV';
            } else {
                $prefix = $seq['prefix'] ?: 'INV';
                $nextNum = ($seq['fiscalYear'] === $fy) ? ((int)$seq['currentNumber'] + 1) : 1;
                Database::updateById('InvoiceSequence', $seq['id'], [
                    'fiscalYear' => $fy,
                    'currentNumber' => $nextNum,
                    'updatedAt' => $now,
                ]);
            }

            $invoiceNumber = trim((string)($body['invoiceNumber'] ?? '')) ?: sprintf('%s/%s/%04d', $prefix, $fy, $nextNum);

            $invoiceId = Database::insert('Invoice', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'customerId' => $customerId,
                'invoiceNumber' => $invoiceNumber,
                'invoiceDate' => $invoiceDate,
                'dueDate' => $dueDate,
                'status' => $status,
                'gstType' => $gstType,
                'isTaxInclusive' => $isTaxInclusive ? 1 : 0,
                'isGstInvoice' => $isGstInvoice ? 1 : 0,
                'subtotal' => round($subtotal, 2),
                'discountTotal' => round($discountTotal, 2),
                'taxTotal' => round($taxTotal, 2),
                'cgstTotal' => round($cgstTotal, 2),
                'sgstTotal' => round($sgstTotal, 2),
                'igstTotal' => round($igstTotal, 2),
                'rounding' => $rounding,
                'total' => $total,
                'paidAmount' => $paidAmount,
                'balanceDue' => $balanceDue,
                'customerName' => $customer['name'],
                'customerMobile' => $customer['mobile'],
                'customerGstin' => $customer['gstin'],
                'customerBillingAddress' => $customer['billingAddress'],
                'businessName' => $biz['name'],
                'businessGstin' => $biz['gstin'],
                'businessAddress' => $biz['address'],
                'businessLogoUrl' => $biz['logoUrl'],
                'notes' => $body['notes'] ?? null,
                'termsAndConditions' => $body['termsAndConditions'] ?? $biz['invoiceTerms'] ?? null,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            foreach ($computedItems as $ci) {
                $ci['id'] = Database::cuid();
                $ci['invoiceId'] = $invoiceId;
                Database::insert('InvoiceItem', $ci);

                if (!empty($ci['productId']) && $status !== 'DRAFT') {
                    $prod = Database::fetch("SELECT * FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$ci['productId'], $bizId]);
                    if ($prod) {
                        $prev = (float)$prod['currentStock'];
                        $newStock = $prev - (float)$ci['quantity'];
                        Database::updateById('Product', $prod['id'], ['currentStock' => $newStock, 'updatedAt' => $now]);
                        Database::insert('StockMovement', [
                            'id' => Database::cuid(),
                            'businessId' => $bizId,
                            'productId' => $prod['id'],
                            'type' => 'SALE_DEDUCTION',
                            'quantity' => -$ci['quantity'],
                            'previousStock' => $prev,
                            'newStock' => $newStock,
                            'sourceDocumentType' => 'INVOICE',
                            'sourceDocumentId' => $invoiceId,
                            'reason' => "Invoice {$invoiceNumber}",
                            'actorName' => $session['user']['name'],
                            'createdAt' => $now,
                        ]);
                    }
                }
            }

            if ($paidAmount > 0) {
                Database::insert('Payment', [
                    'id' => Database::cuid(),
                    'businessId' => $bizId,
                    'invoiceId' => $invoiceId,
                    'customerId' => $customerId,
                    'amount' => $paidAmount,
                    'paymentDate' => $invoiceDate,
                    'paymentMethod' => $body['paymentMethod'] ?? 'CASH',
                    'referenceNumber' => $body['referenceNumber'] ?? null,
                    'notes' => 'Initial payment on invoice',
                    'createdAt' => $now,
                ]);
            }

            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Failed to create invoice: ' . $e->getMessage(), 500);
        }

        $created = self::loadFullInvoice($invoiceId, $bizId);
        Helpers::jsonResponse(['success' => true, 'invoice' => $created], 201);
    }

    public static function show(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $inv = self::loadFullInvoice($id, $bizId);
        if (!$inv) Helpers::errorResponse('Invoice not found.', 404);
        Helpers::jsonResponse(['success' => true, 'invoice' => $inv]);
    }

    public static function update(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $existing = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$existing) Helpers::errorResponse('Invoice not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['notes', 'termsAndConditions', 'status', 'dueDate'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Invoice', $id, $updates);
        Helpers::jsonResponse(['success' => true, 'invoice' => self::loadFullInvoice($id, $bizId)]);
    }

    public static function destroy(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $existing = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$existing) Helpers::errorResponse('Invoice not found.', 404);
        Database::execute("DELETE FROM `InvoiceItem` WHERE `invoiceId` = ?", [$id]);
        Database::execute("DELETE FROM `Payment` WHERE `invoiceId` = ?", [$id]);
        Database::execute("DELETE FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function recordPayment(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $inv = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$inv) Helpers::errorResponse('Invoice not found.', 404);
        if ($inv['status'] === 'CANCELLED') Helpers::errorResponse('Cannot pay a cancelled invoice.', 400);

        $body = Helpers::getJsonBody();
        $amount = (float)($body['amount'] ?? 0);
        if ($amount <= 0) Helpers::errorResponse('Payment amount must be greater than zero.', 400);

        $now = Database::now();
        $payDate = !empty($body['paymentDate']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['paymentDate'])) : $now;

        Database::beginTransaction();
        try {
            Database::insert('Payment', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'invoiceId' => $id,
                'customerId' => $inv['customerId'],
                'amount' => $amount,
                'paymentDate' => $payDate,
                'paymentMethod' => $body['paymentMethod'] ?? 'CASH',
                'referenceNumber' => $body['referenceNumber'] ?? null,
                'notes' => $body['notes'] ?? null,
                'createdAt' => $now,
            ]);

            $newPaid = round((float)$inv['paidAmount'] + $amount, 2);
            $newBalance = round(max(0.0, (float)$inv['total'] - $newPaid), 2);
            $newStatus = $newBalance <= 0 ? 'PAID' : 'PARTIAL';

            Database::updateById('Invoice', $id, [
                'paidAmount' => $newPaid,
                'balanceDue' => $newBalance,
                'status' => $newStatus,
                'updatedAt' => $now,
            ]);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Failed to record payment: ' . $e->getMessage(), 500);
        }

        Helpers::jsonResponse(['success' => true, 'invoice' => self::loadFullInvoice($id, $bizId)]);
    }

    public static function voidInvoice(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $inv = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$inv) Helpers::errorResponse('Invoice not found.', 404);
        if ($inv['status'] === 'CANCELLED') Helpers::errorResponse('Invoice already cancelled.', 400);

        $body = Helpers::getJsonBody();
        $now = Database::now();

        Database::beginTransaction();
        try {
            $items = Database::fetchAll("SELECT * FROM `InvoiceItem` WHERE `invoiceId` = ?", [$id]);
            foreach ($items as $it) {
                if (!empty($it['productId'])) {
                    $prod = Database::fetch("SELECT * FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$it['productId'], $bizId]);
                    if ($prod) {
                        $prev = (float)$prod['currentStock'];
                        $newStock = $prev + (float)$it['quantity'];
                        Database::updateById('Product', $prod['id'], ['currentStock' => $newStock, 'updatedAt' => $now]);
                        Database::insert('StockMovement', [
                            'id' => Database::cuid(),
                            'businessId' => $bizId,
                            'productId' => $prod['id'],
                            'type' => 'SALE_RETURN',
                            'quantity' => (float)$it['quantity'],
                            'previousStock' => $prev,
                            'newStock' => $newStock,
                            'sourceDocumentType' => 'INVOICE',
                            'sourceDocumentId' => $id,
                            'reason' => "Voided Invoice {$inv['invoiceNumber']}",
                            'actorName' => $session['user']['name'],
                            'createdAt' => $now,
                        ]);
                    }
                }
            }
            Database::updateById('Invoice', $id, [
                'status' => 'CANCELLED',
                'cancelledAt' => $now,
                'cancellationReason' => $body['reason'] ?? 'Cancelled by user',
                'cancelledBy' => $session['user']['name'],
                'updatedAt' => $now,
            ]);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Failed to void invoice: ' . $e->getMessage(), 500);
        }

        Helpers::jsonResponse(['success' => true, 'invoice' => self::loadFullInvoice($id, $bizId)]);
    }

    public static function publicShow(string $id): void
    {
        $inv = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? LIMIT 1", [$id]);
        if (!$inv) Helpers::errorResponse('Invoice not found.', 404);

        $s = (string)($_GET['s'] ?? '');
        $token = (string)($_GET['token'] ?? '');
        if ($s === '' && $token === '') {
            Helpers::errorResponse('Missing access token.', 401);
        }
        if ($s !== '' && !Helpers::verifyShareSig($s, 'INVOICE', $id, $inv['businessId'])) {
            Helpers::errorResponse('Invalid share signature.', 403);
        }

        $full = self::loadFullInvoice($id, $inv['businessId']);
        Helpers::jsonResponse(['success' => true, 'invoice' => $full]);
    }

    private static function loadFullInvoice(string $id, string $bizId): ?array
    {
        $inv = Database::fetch("SELECT * FROM `Invoice` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$inv) return null;
        $inv = self::hydrateInvoiceRow($inv, true);
        return $inv;
    }

    private static function hydrateInvoiceRow(array $inv, bool $withRelations): array
    {
        $inv = Helpers::castBooleans($inv, ['isTaxInclusive', 'isGstInvoice']);
        $inv = Helpers::castNumbers($inv, ['subtotal', 'discountTotal', 'taxTotal', 'cgstTotal', 'sgstTotal', 'igstTotal', 'rounding', 'total', 'paidAmount', 'balanceDue']);
        $inv = Helpers::formatDates($inv, ['invoiceDate', 'dueDate', 'cancelledAt', 'createdAt', 'updatedAt']);

        if ($withRelations) {
            $items = Database::fetchAll("SELECT * FROM `InvoiceItem` WHERE `invoiceId` = ?", [$inv['id']]);
            foreach ($items as &$it) {
                $it = Helpers::castNumbers($it, ['quantity', 'rate', 'discount', 'taxRate', 'taxAmount', 'cgstRate', 'cgstAmount', 'sgstRate', 'sgstAmount', 'igstRate', 'igstAmount', 'lineTotal']);
            }
            $payments = Database::fetchAll("SELECT * FROM `Payment` WHERE `invoiceId` = ? ORDER BY `paymentDate` DESC", [$inv['id']]);
            foreach ($payments as &$p) {
                $p = Helpers::castNumbers($p, ['amount']);
                $p = Helpers::formatDates($p, ['paymentDate', 'createdAt']);
            }
            $biz = Database::fetch("SELECT * FROM `Business` WHERE `id` = ?", [$inv['businessId']]);
            $cust = Database::fetch("SELECT * FROM `Customer` WHERE `id` = ?", [$inv['customerId']]);
            $inv['items'] = $items;
            $inv['payments'] = $payments;
            $inv['business'] = $biz;
            $inv['customer'] = $cust;
        } else {
            $inv['customer'] = [
                'id' => $inv['customerId'],
                'name' => $inv['customerName'],
                'mobile' => $inv['customerMobile'],
                'gstin' => $inv['customerGstin'] ?? null,
            ];
        }
        return $inv;
    }
}
