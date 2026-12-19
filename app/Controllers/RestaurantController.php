<?php
declare(strict_types=1);

class RestaurantController
{
    public static function getConfig(): void
    {
        $session = Auth::requireTenantAccess();
        $cfg = Database::fetch("SELECT * FROM `RestaurantConfig` WHERE businessId = ? LIMIT 1", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'config' => $cfg]);
    }

    public static function saveConfig(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $existing = Database::fetch("SELECT * FROM `RestaurantConfig` WHERE businessId = ? LIMIT 1", [$bizId]);
        $now = Database::now();
        if ($existing) {
            $updates = ['updatedAt' => $now];
            foreach (['serviceChargePercent', 'defaultGstPercent', 'kotAutoPrint', 'qrOrderingEnabled', 'kitchenDisplayEnabled'] as $f) {
                if (array_key_exists($f, $body)) $updates[$f] = $body[$f];
            }
            Database::updateById('RestaurantConfig', $existing['id'], $updates);
        } else {
            Database::insert('RestaurantConfig', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'serviceChargePercent' => (float)($body['serviceChargePercent'] ?? 0),
                'defaultGstPercent' => (float)($body['defaultGstPercent'] ?? 5),
                'kotAutoPrint' => !empty($body['kotAutoPrint']) ? 1 : 0,
                'qrOrderingEnabled' => array_key_exists('qrOrderingEnabled', $body) ? ($body['qrOrderingEnabled'] ? 1 : 0) : 1,
                'kitchenDisplayEnabled' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
        }
        self::getConfig();
    }

    public static function dashboard(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $tables = Database::fetchAll("SELECT * FROM `RestaurantTable` WHERE businessId = ?", [$bizId]);
        $orders = Database::fetchAll("SELECT * FROM `RestaurantOrder` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 50", [$bizId]);
        Helpers::jsonResponse(['success' => true, 'tables' => $tables, 'orders' => $orders]);
    }

    public static function listTables(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $floors = Database::fetchAll("SELECT * FROM `RestaurantFloor` WHERE businessId = ? ORDER BY sortOrder ASC", [$bizId]);
        $tables = Database::fetchAll("SELECT * FROM `RestaurantTable` WHERE businessId = ? ORDER BY tableNumber ASC", [$bizId]);
        Helpers::jsonResponse(['success' => true, 'floors' => $floors, 'tables' => $tables]);
    }

    public static function saveTable(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        if (($body['kind'] ?? '') === 'floor') {
            $id = Database::insert('RestaurantFloor', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'name' => $body['name'] ?? 'Main Floor',
                'sortOrder' => (int)($body['sortOrder'] ?? 0),
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Helpers::jsonResponse(['success' => true, 'floorId' => $id], 201);
        }
        $id = Database::insert('RestaurantTable', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'floorId' => $body['floorId'] ?? null,
            'tableNumber' => $body['tableNumber'] ?? ('T-' . rand(1, 99)),
            'capacity' => (int)($body['capacity'] ?? 4),
            'status' => $body['status'] ?? 'AVAILABLE',
            'qrToken' => bin2hex(random_bytes(8)),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'table' => Database::fetch("SELECT * FROM `RestaurantTable` WHERE id = ?", [$id])], 201);
    }

    public static function listMenu(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $cats = Database::fetchAll("SELECT * FROM `MenuCategory` WHERE businessId = ? AND isActive = 1 ORDER BY sortOrder ASC, name ASC", [$bizId]);
        $items = Database::fetchAll("SELECT * FROM `MenuItem` WHERE businessId = ? AND isActive = 1 ORDER BY sortOrder ASC, name ASC", [$bizId]);
        $stations = Database::fetchAll("SELECT * FROM `KitchenStation` WHERE businessId = ? AND isActive = 1 ORDER BY name ASC", [$bizId]);

        $catMap = [];
        foreach ($cats as &$c) {
            $c = Helpers::castBooleans($c, ['isActive']);
            $catMap[$c['id']] = $c;
        }
        foreach ($items as &$it) {
            $it = Helpers::castNumbers($it, ['sellingPrice', 'costPrice', 'taxRate', 'seasonalPrice']);
            $it = Helpers::castBooleans($it, ['isAvailable', 'isOutOfStock', 'isCombo', 'specialInstructionsAllowed', 'isActive']);
            $it = Helpers::decodeJsonFields($it, ['variants', 'addons', 'comboItems']);
            $it['category'] = !empty($it['categoryId']) ? ($catMap[$it['categoryId']] ?? null) : null;
        }
        Helpers::jsonResponse(['success' => true, 'categories' => $cats, 'items' => $items, 'stations' => $stations]);
    }

    public static function saveMenu(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();

        if (($body['action'] ?? '') === 'BULK_IMPORT' && is_array($body['rows'] ?? null)) {
            $imported = 0;
            foreach ($body['rows'] as $row) {
                $itemName = trim((string)($row['name'] ?? ''));
                if ($itemName === '') continue;
                $catId = null;
                $catName = trim((string)($row['category'] ?? ''));
                if ($catName !== '') {
                    $exCat = Database::fetch(
                        "SELECT id FROM `MenuCategory` WHERE businessId = ? AND LOWER(name) = LOWER(?) AND isActive = 1 LIMIT 1",
                        [$bizId, $catName]
                    );
                    if ($exCat) {
                        $catId = $exCat['id'];
                    } else {
                        $catId = Database::insert('MenuCategory', [
                            'id' => Database::cuid(),
                            'businessId' => $bizId,
                            'name' => $catName,
                            'sortOrder' => 0,
                            'isActive' => 1,
                            'createdAt' => $now,
                            'updatedAt' => $now,
                        ]);
                    }
                }
                $diet = strtoupper(trim((string)($row['dietaryType'] ?? 'VEG')));
                if (!in_array($diet, ['VEG', 'NON_VEG', 'EGG', 'VEGAN'], true)) $diet = 'VEG';
                Database::insert('MenuItem', [
                    'id' => Database::cuid(),
                    'businessId' => $bizId,
                    'categoryId' => $catId,
                    'name' => $itemName,
                    'shortCode' => !empty($row['shortCode']) ? trim((string)$row['shortCode']) : null,
                    'description' => !empty($row['description']) ? trim((string)$row['description']) : null,
                    'dietaryType' => $diet,
                    'sellingPrice' => max(0.0, (float)($row['sellingPrice'] ?? 0)),
                    'costPrice' => max(0.0, (float)($row['costPrice'] ?? 0)),
                    'taxRate' => max(0.0, (float)($row['taxRate'] ?? 5)),
                    'hsnCode' => $row['hsnCode'] ?? '996331',
                    'isAvailable' => 1,
                    'isOutOfStock' => 0,
                    'isCombo' => 0,
                    'specialInstructionsAllowed' => 1,
                    'sortOrder' => 0,
                    'isActive' => 1,
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ]);
                $imported++;
            }
            Helpers::jsonResponse(['success' => true, 'imported' => $imported]);
        }

        if (($body['kind'] ?? '') === 'category' || ($body['action'] ?? '') === 'CREATE_CATEGORY') {
            $id = Database::insert('MenuCategory', [
                'id' => Database::cuid(),
                'businessId' => $bizId,
                'name' => trim((string)($body['name'] ?? 'Category')),
                'sortOrder' => (int)($body['sortOrder'] ?? 0),
                'isActive' => 1,
                'createdAt' => $now,
                'updatedAt' => $now,
            ]);
            Helpers::jsonResponse(['success' => true, 'categoryId' => $id], 201);
        }

        $diet = strtoupper(trim((string)($body['dietaryType'] ?? 'VEG')));
        if (!in_array($diet, ['VEG', 'NON_VEG', 'EGG', 'VEGAN'], true)) $diet = 'VEG';

        if (!empty($body['id'])) {
            $updates = ['updatedAt' => $now];
            foreach (['name', 'shortCode', 'categoryId', 'kitchenStationId', 'description', 'hsnCode'] as $f) {
                if (array_key_exists($f, $body)) $updates[$f] = $body[$f] ?: null;
            }
            if (array_key_exists('dietaryType', $body)) $updates['dietaryType'] = $diet;
            foreach (['sellingPrice', 'costPrice', 'taxRate'] as $nf) {
                if (array_key_exists($nf, $body)) $updates[$nf] = (float)$body[$nf];
            }
            foreach (['isAvailable', 'isOutOfStock', 'isCombo', 'isActive'] as $bf) {
                if (array_key_exists($bf, $body)) $updates[$bf] = !empty($body[$bf]) ? 1 : 0;
            }
            foreach (['variants', 'addons', 'comboItems'] as $jf) {
                if (array_key_exists($jf, $body)) $updates[$jf] = $body[$jf];
            }
            Database::updateById('MenuItem', $body['id'], $updates);
            Helpers::jsonResponse(['success' => true, 'item' => Database::fetch("SELECT * FROM `MenuItem` WHERE id = ?", [$body['id']])]);
        }

        $id = Database::insert('MenuItem', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'categoryId' => $body['categoryId'] ?: null,
            'kitchenStationId' => $body['kitchenStationId'] ?: null,
            'name' => trim((string)($body['name'] ?? 'Dish')),
            'shortCode' => $body['shortCode'] ?? null,
            'description' => $body['description'] ?? null,
            'dietaryType' => $diet,
            'sellingPrice' => max(0.0, (float)($body['sellingPrice'] ?? $body['price'] ?? 0)),
            'costPrice' => max(0.0, (float)($body['costPrice'] ?? 0)),
            'taxRate' => max(0.0, (float)($body['taxRate'] ?? 5)),
            'hsnCode' => $body['hsnCode'] ?? '996331',
            'variants' => $body['variants'] ?? [],
            'addons' => $body['addons'] ?? [],
            'isAvailable' => 1,
            'isOutOfStock' => 0,
            'isCombo' => !empty($body['isCombo']) ? 1 : 0,
            'specialInstructionsAllowed' => 1,
            'sortOrder' => 0,
            'isActive' => 1,
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'item' => Database::fetch("SELECT * FROM `MenuItem` WHERE id = ?", [$id])], 201);
    }

    public static function deleteMenu(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $id = (string)($_GET['id'] ?? (Helpers::getJsonBody()['id'] ?? ''));
        if ($id === '') Helpers::errorResponse('Menu item id required.', 400);
        Database::execute("UPDATE `MenuItem` SET isActive = 0, updatedAt = ? WHERE id = ? AND businessId = ?", [Database::now(), $id, $bizId]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function listOrders(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `RestaurantOrder` WHERE businessId = ? ORDER BY createdAt DESC LIMIT 100", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'orders' => $rows]);
    }

    public static function createOrder(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('RestaurantOrder', [
            'id' => Database::cuid(),
            'businessId' => $bizId,
            'tableId' => $body['tableId'] ?? null,
            'orderNumber' => 'ORD-' . date('His'),
            'orderType' => $body['orderType'] ?? 'DINE_IN',
            'status' => 'PENDING',
            'subtotal' => (float)($body['subtotal'] ?? 0),
            'taxTotal' => (float)($body['taxTotal'] ?? 0),
            'total' => (float)($body['total'] ?? 0),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'order' => Database::fetch("SELECT * FROM `RestaurantOrder` WHERE id = ?", [$id])], 201);
    }

    public static function updateOrder(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $id = (string)($body['id'] ?? '');
        Database::updateById('RestaurantOrder', $id, ['status' => $body['status'] ?? 'COMPLETED', 'updatedAt' => Database::now()]);
        Helpers::jsonResponse(['success' => true]);
    }

    public static function kds(): void
    {
        $session = Auth::requireTenantAccess();
        $orders = Database::fetchAll(
            "SELECT * FROM `RestaurantOrder` WHERE businessId = ? AND status IN ('PENDING', 'PREPARING', 'READY') ORDER BY createdAt ASC",
            [$session['activeBusiness']['id']]
        );
        Helpers::jsonResponse(['success' => true, 'orders' => $orders]);
    }

    public static function kdsUpdate(): void { self::updateOrder(); }

    public static function listRawMaterials(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `RawMaterial` WHERE businessId = ? ORDER BY name ASC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'rawMaterials' => $rows]);
    }

    public static function saveRawMaterial(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('RawMaterial', [
            'id' => Database::cuid(),
            'businessId' => $session['activeBusiness']['id'],
            'name' => trim((string)($body['name'] ?? 'Ingredient')),
            'unit' => $body['unit'] ?? 'kg',
            'reorderLevel' => (float)($body['reorderLevel'] ?? 5),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'rawMaterial' => Database::fetch("SELECT * FROM `RawMaterial` WHERE id = ?", [$id])], 201);
    }

    public static function listReservations(): void
    {
        $session = Auth::requireTenantAccess();
        $rows = Database::fetchAll("SELECT * FROM `Reservation` WHERE businessId = ? ORDER BY reservedAt DESC", [$session['activeBusiness']['id']]);
        Helpers::jsonResponse(['success' => true, 'reservations' => $rows]);
    }

    public static function saveReservation(): void
    {
        $session = Auth::requireTenantAccess();
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('Reservation', [
            'id' => Database::cuid(),
            'businessId' => $session['activeBusiness']['id'],
            'customerName' => trim((string)($body['customerName'] ?? 'Guest')),
            'customerPhone' => $body['customerPhone'] ?? '',
            'partySize' => (int)($body['partySize'] ?? 2),
            'reservedAt' => !empty($body['reservedAt']) ? gmdate('Y-m-d H:i:s.000', strtotime((string)$body['reservedAt'])) : $now,
            'status' => 'CONFIRMED',
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'reservation' => Database::fetch("SELECT * FROM `Reservation` WHERE id = ?", [$id])], 201);
    }

    public static function reports(): void
    {
        $session = Auth::requireTenantAccess();
        $bizId = $session['activeBusiness']['id'];
        $agg = Database::fetch("SELECT COUNT(*) AS orderCount, COALESCE(SUM(total), 0) AS totalRevenue FROM `RestaurantOrder` WHERE businessId = ?", [$bizId]);
        Helpers::jsonResponse(['success' => true, 'summary' => $agg]);
    }

    public static function qrMenu(string $token): void
    {
        $table = Database::fetch("SELECT * FROM `RestaurantTable` WHERE qrToken = ? LIMIT 1", [$token]);
        if (!$table) Helpers::errorResponse('Invalid QR table token.', 404);
        $biz = Database::fetch("SELECT id, name, logoUrl FROM `Business` WHERE id = ?", [$table['businessId']]);
        $cats = Database::fetchAll("SELECT * FROM `MenuCategory` WHERE businessId = ? AND isActive = 1 ORDER BY sortOrder ASC", [$table['businessId']]);
        $items = Database::fetchAll("SELECT * FROM `MenuItem` WHERE businessId = ? AND isAvailable = 1 ORDER BY name ASC", [$table['businessId']]);
        Helpers::jsonResponse(['success' => true, 'table' => $table, 'business' => $biz, 'categories' => $cats, 'items' => $items]);
    }

    public static function qrOrder(string $token): void
    {
        $table = Database::fetch("SELECT * FROM `RestaurantTable` WHERE qrToken = ? LIMIT 1", [$token]);
        if (!$table) Helpers::errorResponse('Invalid QR table token.', 404);
        $body = Helpers::getJsonBody();
        $now = Database::now();
        $id = Database::insert('RestaurantOrder', [
            'id' => Database::cuid(),
            'businessId' => $table['businessId'],
            'tableId' => $table['id'],
            'orderNumber' => 'QR-' . date('His'),
            'orderType' => 'QR_ORDER',
            'status' => 'PENDING',
            'total' => (float)($body['total'] ?? 0),
            'createdAt' => $now,
            'updatedAt' => $now,
        ]);
        Helpers::jsonResponse(['success' => true, 'orderId' => $id], 201);
    }
}
