<?php
declare(strict_types=1);

class InventoryController
{
    public static function index(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $search = trim((string)($_GET['search'] ?? ''));
        $category = trim((string)($_GET['category'] ?? ''));

        $where = "`businessId` = ?";
        $params = [$bizId];
        if ($search !== '') {
            $where .= " AND (`name` LIKE ? OR `sku` LIKE ? OR `barcode` LIKE ? OR `hsnCode` LIKE ?)";
            $like = "%{$search}%";
            array_push($params, $like, $like, $like, $like);
        }
        if ($category !== '' && $category !== 'ALL') {
            $where .= " AND `category` = ?";
            $params[] = $category;
        }

        $products = Database::fetchAll("SELECT * FROM `Product` WHERE {$where} ORDER BY `createdAt` DESC", $params);
        foreach ($products as &$p) {
            $p = Helpers::castBooleans($p, ['isActive']);
            $p = Helpers::castNumbers($p, ['purchasePrice', 'sellingPrice', 'taxRate', 'currentStock', 'openingStock', 'lowStockAlert']);
            $p = Helpers::formatDates($p);
        }
        Helpers::jsonResponse(['success' => true, 'products' => $products]);
    }

    public static function store(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $name = trim((string)($body['name'] ?? ''));
        $sku = trim((string)($body['sku'] ?? 'SKU-' . strtoupper(bin2hex(random_bytes(3)))));
        if ($name === '') Helpers::errorResponse('Product name is required.', 400);

        $opening = (float)($body['openingStock'] ?? $body['currentStock'] ?? 0);
        $now = Database::now();

        Database::beginTransaction();
        try {
            $id = Database::insert('Product', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'name' => $name,
                'sku' => $sku,
                'barcode' => $body['barcode'] ?? null,
                'category' => trim((string)($body['category'] ?? 'General')) ?: 'General',
                'unit' => trim((string)($body['unit'] ?? 'Pcs')) ?: 'Pcs',
                'purchasePrice' => (float)($body['purchasePrice'] ?? 0),
                'sellingPrice' => (float)($body['sellingPrice'] ?? 0),
                'taxRate' => (float)($body['taxRate'] ?? 0),
                'hsnCode' => $body['hsnCode'] ?? null,
                'currentStock' => $opening,
                'openingStock' => $opening,
                'lowStockAlert' => (float)($body['lowStockAlert'] ?? 10),
                'description' => $body['description'] ?? null,
                'imageUrl' => $body['imageUrl'] ?? null,
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);

            if ($opening != 0.0) {
                Database::insert('StockMovement', [
                    'id' => Database::cuid(),
                    'businessId' => $bizId,
                    'productId' => $id,
                    'type' => 'OPENING_STOCK',
                    'quantity' => $opening,
                    'previousStock' => 0,
                    'newStock' => $opening,
                    'reason' => 'Initial opening stock',
                    'actorName' => $session['user']['name'],
                    'createdAt' => $now,
                ]);
            }
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Failed to create product: ' . $e->getMessage(), 400);
        }

        $product = Database::fetch("SELECT * FROM `Product` WHERE `id` = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'product' => Helpers::castBooleans($product, ['isActive'])], 201);
    }

    public static function show(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $p = Database::fetch("SELECT * FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$p) Helpers::errorResponse('Product not found.', 404);
        $p = Helpers::castBooleans($p, ['isActive']);
        $p = Helpers::castNumbers($p, ['purchasePrice', 'sellingPrice', 'taxRate', 'currentStock', 'openingStock', 'lowStockAlert']);
        $p = Helpers::formatDates($p);

        $movements = Database::fetchAll(
            "SELECT * FROM `StockMovement` WHERE `productId` = ? AND `businessId` = ? ORDER BY `createdAt` DESC LIMIT 100",
            [$id, $bizId]
        );
        foreach ($movements as &$m) {
            $m = Helpers::castNumbers($m, ['quantity', 'previousStock', 'newStock']);
            $m = Helpers::formatDates($m, ['createdAt']);
        }
        $p['stockMovements'] = $movements;
        Helpers::jsonResponse(['success' => true, 'product' => $p, 'movements' => $movements]);
    }

    public static function update(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $p = Database::fetch("SELECT * FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$p) Helpers::errorResponse('Product not found.', 404);
        $body = Helpers::getJsonBody();
        $updates = ['updatedAt' => Database::now()];
        foreach (['name', 'sku', 'barcode', 'category', 'unit', 'purchasePrice', 'sellingPrice', 'taxRate', 'hsnCode', 'lowStockAlert', 'description', 'imageUrl', 'isActive'] as $f) {
            if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
        }
        Database::updateById('Product', $id, $updates);
        $updated = Database::fetch("SELECT * FROM `Product` WHERE `id` = ?", [$id]);
        Helpers::jsonResponse(['success' => true, 'product' => Helpers::castBooleans($updated, ['isActive'])]);
    }

    public static function destroy(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        Database::execute("DELETE FROM `StockMovement` WHERE `productId` = ? AND `businessId` = ?", [$id, $bizId]);
        Database::execute("DELETE FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function adjust(string $id): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $p = Database::fetch("SELECT * FROM `Product` WHERE `id` = ? AND `businessId` = ?", [$id, $bizId]);
        if (!$p) Helpers::errorResponse('Product not found.', 404);

        $body = Helpers::getJsonBody();
        $delta = (float)($body['quantity'] ?? $body['adjustment'] ?? 0);
        if (isset($body['newStock'])) {
            $newStock = (float)$body['newStock'];
            $delta = $newStock - (float)$p['currentStock'];
        } else {
            $newStock = (float)$p['currentStock'] + $delta;
        }
        $now = Database::now();

        Database::beginTransaction();
        try {
            Database::updateById('Product', $id, ['currentStock' => $newStock, 'updatedAt' => $now]);
            Database::insert('StockMovement', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'productId' => $id,
                'type' => 'MANUAL_ADJUSTMENT',
                'quantity' => $delta,
                'previousStock' => (float)$p['currentStock'],
                'newStock' => $newStock,
                'sourceDocumentType' => 'MANUAL_ADJUSTMENT',
                'reason' => $body['reason'] ?? 'Manual stock adjustment',
                'actorName' => $session['user']['name'],
                'createdAt' => $now,
            ]);
            Database::commit();
        } catch (Throwable $e) {
            Database::rollBack();
            Helpers::errorResponse('Adjustment failed: ' . $e->getMessage(), 500);
        }
        Helpers::jsonResponse(['success' => true, 'currentStock' => $newStock]);
    }

    public static function importCsv(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $rows = $body['items'] ?? $body['rows'] ?? [];
        $count = 0;
        $now = Database::now();
        foreach ($rows as $r) {
            $name = trim((string)($r['name'] ?? ''));
            if ($name === '') continue;
            $sku = trim((string)($r['sku'] ?? 'SKU-' . strtoupper(bin2hex(random_bytes(3)))));
            $stock = (float)($r['currentStock'] ?? $r['openingStock'] ?? 0);
            Database::insert('Product', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'name' => $name,
                'sku' => $sku,
                'category' => $r['category'] ?? 'General',
                'unit' => $r['unit'] ?? 'Pcs',
                'purchasePrice' => (float)($r['purchasePrice'] ?? 0),
                'sellingPrice' => (float)($r['sellingPrice'] ?? 0),
                'taxRate' => (float)($r['taxRate'] ?? 0),
                'hsnCode' => $r['hsnCode'] ?? null,
                'currentStock' => $stock,
                'openingStock' => $stock,
                'lowStockAlert' => (float)($r['lowStockAlert'] ?? 10),
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            $count++;
        }
        Helpers::jsonResponse(['success' => true, 'imported' => $count]);
    }

    public static function uploadImage(): void
    {
        Auth::requireTenantAccess();
        if (empty($_FILES['file'])) Helpers::errorResponse('No image file uploaded.', 400);
        $file = $_FILES['file'];
        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION)) ?: 'png';
        $dir = dirname(__DIR__, 2) . '/uploads/products';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $name = 'prod_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        move_uploaded_file($file['tmp_name'], $dir . '/' . $name);
        Helpers::jsonResponse(['success' => true, 'imageUrl' => '/uploads/products/' . $name]);
    }
}
